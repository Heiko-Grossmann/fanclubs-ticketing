<?php

namespace App\Models;

use App\Enums\FanclubPlan;
use App\Enums\FanclubStatus;
use App\Support\Audit;
use App\Support\ColorSchemes;
use App\Support\Iban;
use App\Support\TripSchedule;
use Carbon\CarbonImmutable;
use Database\Factories\FanclubFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;

/**
 * Tenant. Reached via path: /{slug}, /{slug}/admin.
 */
#[Fillable([
    'name', 'slug', 'status',
    'contact_first_name', 'contact_last_name', 'contact_email', 'request_message',
    'branding', 'settings', 'plan', 'member_limit', 'contract_ends_at', 'approved_at',
])]
class Fanclub extends Model
{
    /** @use HasFactory<FanclubFactory> */
    use HasFactory;

    use Prunable;

    /** Unanswered access requests (contact data, reserved slug) are deleted after this many days. */
    public const REQUEST_RETENTION_DAYS = 90;

    /** Path segments that can never be a fanclub slug. */
    public const RESERVED_SLUGS = [
        'plattform', 'admin', 'api', 'anmelden', 'abmelden', 'registrieren', 'fanclub-anfragen',
        'zwei-faktor', 'impressum', 'datenschutz', 'agb', 'hilfe', 'kontakt', 'login', 'logout',
        'up', 'build', 'storage', 'fonts', 'livewire', 'vendor', 'robots', 'favicon', 'neu', 'konto', 'support',
    ];

    /** Payment must arrive before the tickets are assigned on the club's website. */
    public const DEFAULT_PAYMENT_DAYS_BEFORE_MATCH = 3;

    public const DEFAULT_ANONYMIZE_AFTER_MONTHS = 3;

    /** Usual extra charge on the bus trip for non-members, default for new trips. */
    public const DEFAULT_NON_MEMBER_SURCHARGE_CENTS = 500;

    protected $attributes = [
        'status' => 'requested',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FanclubStatus::class,
            'branding' => 'array',
            'settings' => 'array',
            'contract_ends_at' => 'date',
            'approved_at' => 'datetime',
            'member_limit' => 'integer',
        ];
    }

    /**
     * Tariff of a newly activated fanclub: demo for 30 days with the smallest size.
     *
     * @return array{plan: string, member_limit: int, contract_ends_at: string}
     */
    public static function demoTariff(): array
    {
        return [
            'plan' => FanclubPlan::Demo->value,
            'member_limit' => (int) min(config('platform.plan_sizes')),
            'contract_ends_at' => today()->addDays(FanclubPlan::DEMO_DAYS)->toDateString(),
        ];
    }

    public function planType(): ?FanclubPlan
    {
        return FanclubPlan::tryFrom((string) $this->plan);
    }

    /** E.g. "Basis · 500 Zugänge"; null without plan and size. */
    public function tariffLabel(): ?string
    {
        $parts = array_filter([
            $this->planType()?->label(),
            $this->member_limit !== null ? number_format($this->member_limit, 0, ',', '.').' Zugänge' : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Access requests nobody answered (model:prune, daily). Active or suspended fanclubs are never affected.
     */
    public function prunable(): Builder
    {
        return static::query()
            ->where('status', FanclubStatus::Requested)
            ->where('created_at', '<=', now()->subDays(self::REQUEST_RETENTION_DAYS));
    }

    protected function pruning(): void
    {
        Audit::log('fanclub.request_expired', null, ['name' => $this->name, 'slug' => $this->slug]);
    }

    /** When an open request will be deleted automatically. */
    public function requestExpiresAt(): ?CarbonImmutable
    {
        return $this->status === FanclubStatus::Requested && $this->created_at
            ? CarbonImmutable::parse($this->created_at)->addDays(self::REQUEST_RETENTION_DAYS)
            : null;
    }

    /**
     * Tenant-scoped relation: only usable inside this fanclub's context.
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Tenant-scoped relation: only usable inside this fanclub's context.
     */
    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    /**
     * Default ticket categories for new trips: fanclub setting or config default.
     *
     * @return list<array{name: string, quantity: int|null, price: string|null}>
     */
    public function defaultTripCategories(): array
    {
        $categories = $this->settings['default_trip_categories'] ?? null;

        if (! is_array($categories) || $categories === []) {
            $categories = config('trips.default_categories');
        }

        return array_values(array_map(fn (array $c) => [
            'name' => (string) ($c['name'] ?? ''),
            'quantity' => isset($c['quantity']) ? (int) $c['quantity'] : null,
            'price' => isset($c['price']) ? (string) $c['price'] : null,
        ], $categories));
    }

    /**
     * Default booking date rules for new trips ("X days before the match at HH:MM").
     *
     * @return array<string, array{days: int, time: string}>
     */
    public function defaultTripSchedule(): array
    {
        $rules = $this->settings['default_trip_schedule'] ?? [];

        return collect(TripSchedule::FIELDS)
            ->keys()
            ->filter(fn (string $field) => is_array($rules[$field] ?? null) && isset($rules[$field]['days'], $rules[$field]['time']))
            ->mapWithKeys(fn (string $field) => [$field => ['days' => (int) $rules[$field]['days'], 'time' => (string) $rules[$field]['time']]])
            ->all();
    }

    /**
     * Form state for the booking dates of a new trip, prefilled from the defaults.
     *
     * @return array<string, array{mode: string, at: string, days: int|string, time: string}>
     */
    public function defaultTripScheduleFormState(): array
    {
        $rules = $this->defaultTripSchedule();

        return collect(TripSchedule::FIELDS)->mapWithKeys(fn (array $def, string $field) => [$field => [
            'mode' => isset($rules[$field]) ? TripSchedule::MODE_RELATIVE
                : (TripSchedule::isOptional($field) ? TripSchedule::MODE_NONE : TripSchedule::MODE_DATE),
            'at' => '',
            'days' => $rules[$field]['days'] ?? '',
            'time' => $rules[$field]['time'] ?? '',
        ]])->all();
    }

    /**
     * Fanclub bank account for payment requests (money never goes through the platform).
     *
     * @return array{holder: string, iban: string, bic: string|null}|null
     */
    public function bankAccount(): ?array
    {
        $bank = $this->settings['bank'] ?? null;

        if (! is_array($bank) || ($bank['holder'] ?? '') === '' || ! Iban::isValid($bank['iban'] ?? null)) {
            return null;
        }

        return [
            'holder' => (string) $bank['holder'],
            'iban' => Iban::normalize($bank['iban']),
            'bic' => ($bank['bic'] ?? '') !== '' ? Iban::normalizeBic($bank['bic']) : null,
        ];
    }

    /**
     * The fanclub as data controller (shown on its privacy page). Null until the admins fill it in.
     *
     * @return array{name: string, address: string, email: string, privacy_contact: string}|null
     */
    public function legalContact(): ?array
    {
        $legal = $this->settings['legal'] ?? null;

        if (! is_array($legal) || ($legal['name'] ?? '') === '') {
            return null;
        }

        return [
            'name' => (string) $legal['name'],
            'address' => (string) ($legal['address'] ?? ''),
            'email' => (string) ($legal['email'] ?? ''),
            'privacy_contact' => (string) ($legal['privacy_contact'] ?? ''),
        ];
    }

    /** Deletion concept: ticket data is anonymized this many months after the match. */
    public function anonymizeAfterMonths(): int
    {
        $months = $this->settings['anonymize_after_months'] ?? null;

        return is_numeric($months) ? max(1, min(24, (int) $months)) : self::DEFAULT_ANONYMIZE_AFTER_MONTHS;
    }

    /** Default surcharge for non-members on new trips (changeable per trip). */
    public function nonMemberSurchargeCents(): int
    {
        $cents = $this->settings['non_member_surcharge_cents'] ?? null;

        return is_numeric($cents) ? max(0, (int) $cents) : self::DEFAULT_NON_MEMBER_SURCHARGE_CENTS;
    }

    /** Payment deadline default: this many days before the match day. */
    public function paymentDaysBeforeMatch(): int
    {
        $days = $this->settings['payment_days_before_match'] ?? null;

        return is_numeric($days) ? max(0, (int) $days) : self::DEFAULT_PAYMENT_DAYS_BEFORE_MATCH;
    }

    /** Suggested due date for a payment request: X days before the match, but not in the past. */
    public function suggestedPaymentDueDate(Trip $trip): CarbonImmutable
    {
        $due = $trip->match_date->toImmutable()->startOfDay()->subDays($this->paymentDaysBeforeMatch());

        return $due->lt(today()) ? CarbonImmutable::today() : $due;
    }

    public function isActive(): bool
    {
        return $this->status === FanclubStatus::Active;
    }

    /** Key of the chosen color scheme (config/branding.php); unknown keys fall back to the default. */
    public function colorSchemeKey(): string
    {
        $key = $this->branding['color_scheme'] ?? null;

        return is_string($key) && ColorSchemes::exists($key) ? $key : ColorSchemes::defaultKey();
    }

    /**
     * @return array{label: string, primary: string, accent: string, on_accent: string, accent_ink: string}
     */
    public function colorScheme(): array
    {
        return ColorSchemes::get($this->colorSchemeKey());
    }

    /**
     * @return array<int, mixed>
     */
    public static function slugRules(?self $ignore = null): array
    {
        return [
            'required', 'string', 'min:3', 'max:40',
            'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            Rule::notIn(self::RESERVED_SLUGS),
            Rule::unique('fanclubs', 'slug')->ignore($ignore),
            // Old addresses stay reserved for their fanclub (redirects keep working).
            Rule::unique('fanclub_slug_redirects', 'slug')
                ->where(fn ($q) => $ignore ? $q->where('fanclub_id', '!=', $ignore->id) : $q),
        ];
    }

    public function slugRedirects(): HasMany
    {
        return $this->hasMany(FanclubSlugRedirect::class);
    }
}
