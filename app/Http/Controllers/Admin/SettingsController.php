<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Mail\BankAccountChangedMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit;
use App\Support\ColorSchemes;
use App\Support\Iban;
use App\Support\Money;
use App\Support\SupportAccess;
use App\Support\TripSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Fanclub settings maintained by its admins: defaults for new trips
 * (ticket categories and booking dates relative to the match day), bank, legal data and color scheme.
 */
class SettingsController extends Controller
{
    public function __construct(private readonly SupportAccess $support) {}

    public function edit(Fanclub $fanclub): View
    {
        $rules = $fanclub->defaultTripSchedule();
        $schedule = collect(TripSchedule::FIELDS)->mapWithKeys(fn (array $def, string $field) => [$field => [
            'mode' => isset($rules[$field]) ? TripSchedule::MODE_RELATIVE : TripSchedule::MODE_NONE,
            'at' => '',
            'days' => $rules[$field]['days'] ?? '',
            'time' => $rules[$field]['time'] ?? '',
        ]])->all();

        $bank = $fanclub->settings['bank'] ?? [];

        return view('admin.settings', [
            'categories' => $fanclub->defaultTripCategories(),
            'schedule' => $schedule,
            'bank' => [
                'holder' => (string) ($bank['holder'] ?? ''),
                'iban' => ($bank['iban'] ?? '') !== '' ? Iban::format($bank['iban']) : '',
                'bic' => (string) ($bank['bic'] ?? ''),
            ],
            'paymentDays' => $fanclub->paymentDaysBeforeMatch(),
            'anonymizeMonths' => $fanclub->anonymizeAfterMonths(),
            'surcharge' => Money::toInput($fanclub->nonMemberSurchargeCents()),
            'legal' => $fanclub->legalContact() ?? ['name' => '', 'address' => '', 'email' => '', 'privacy_contact' => ''],
            'colorScheme' => $fanclub->colorSchemeKey(),
            'bankLocked' => $this->support->current() !== null,
            'singleAdmin' => $this->activeAdmins()->count() < 2,
        ]);
    }

    public function update(Request $request, Fanclub $fanclub): RedirectResponse
    {
        $request->merge([
            'categories' => array_values(array_map(
                fn ($c) => is_array($c) ? [...$c, 'name' => trim((string) ($c['name'] ?? ''))] : $c,
                (array) $request->input('categories', []),
            )),
            'payment_days_before_match' => $request->input('payment_days_before_match', $fanclub->paymentDaysBeforeMatch()),
            'anonymize_after_months' => $request->input('anonymize_after_months', $fanclub->anonymizeAfterMonths()),
            'non_member_surcharge' => $request->input('non_member_surcharge', Money::toInput($fanclub->nonMemberSurchargeCents())),
            // Missing mode = no default for this date
            ...collect(TripSchedule::FIELDS)->keys()
                ->mapWithKeys(fn ($field) => ["{$field}_mode" => $request->input("{$field}_mode", TripSchedule::MODE_NONE)])
                ->all(),
        ]);

        // Times set before the 30-minute grid existed stay valid until they are changed.
        $storedTimes = array_map(fn (array $rule) => [$rule['time']], $fanclub->defaultTripSchedule());
        $scheduleRules = [];
        $scheduleAttributes = [];
        foreach (TripSchedule::FIELDS as $field => $def) {
            $scheduleRules["{$field}_mode"] = ['required', Rule::in([TripSchedule::MODE_NONE, TripSchedule::MODE_RELATIVE])];
            $scheduleRules["{$field}_days"] = ['nullable', "required_if:{$field}_mode,relative", 'integer', 'min:0', 'max:'.TripSchedule::MAX_DAYS];
            $scheduleRules["{$field}_time"] = ['nullable', "required_if:{$field}_mode,relative", 'date_format:H:i',
                fn ($attr, $value, $fail) => TripSchedule::isAllowedTime($field, (string) $value, $storedTimes[$field] ?? []) ? null : $fail(TripSchedule::gridMessage($field))];
            $scheduleAttributes["{$field}_mode"] = $def['label'];
            $scheduleAttributes["{$field}_days"] = 'Tage vor dem Spiel';
            $scheduleAttributes["{$field}_time"] = 'Uhrzeit';
        }

        $data = $request->validate([
            'categories' => ['required', 'array', 'min:1', 'max:'.config('trips.max_categories')],
            'categories.*' => ['array'],
            'categories.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'categories.*.quantity' => ['nullable', 'integer', 'min:0', 'max:'.config('trips.max_bus_seats')],
            'categories.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
            ...$scheduleRules,
            'bank_holder' => ['nullable', 'required_with:bank_iban', 'string', 'max:70'],
            'bank_iban' => ['nullable', 'required_with:bank_holder', 'string', 'max:42',
                fn ($attr, $value, $fail) => Iban::isValid($value) ? null : $fail('Die IBAN ist ungültig (Prüfziffer oder Länge).')],
            'bank_bic' => ['nullable', 'string', 'max:15',
                fn ($attr, $value, $fail) => Iban::isValidBic($value) ? null : $fail('Der BIC ist ungültig.')],
            'payment_days_before_match' => ['required', 'integer', 'min:0', 'max:60'],
            'anonymize_after_months' => ['required', 'integer', 'min:1', 'max:24'],
            'non_member_surcharge' => ['required', 'numeric', 'min:0', 'max:999.99', 'decimal:0,2'],
            'legal_name' => ['nullable', 'string', 'max:150'],
            'legal_address' => ['nullable', 'required_with:legal_name', 'string', 'max:300'],
            'legal_email' => ['nullable', 'required_with:legal_name', 'email', 'max:255'],
            'legal_privacy_contact' => ['nullable', 'string', 'max:300'],
            'color_scheme' => ['nullable', Rule::in(array_keys(ColorSchemes::all()))],
        ], [
            'categories.*.name.distinct' => 'Jede Kategorie braucht einen eigenen Namen.',
        ], [
            'bank_holder' => 'Kontoinhaber',
            'bank_iban' => 'IBAN',
            'bank_bic' => 'BIC',
            'payment_days_before_match' => 'Zahlungsfrist',
            'anonymize_after_months' => 'Anonymisierung nach Monaten',
            'non_member_surcharge' => 'Aufpreis für Nichtmitglieder',
            'legal_name' => 'Name des Verantwortlichen',
            'legal_address' => 'Anschrift',
            'legal_email' => 'E-Mail-Adresse',
            'legal_privacy_contact' => 'Datenschutz-Kontakt',
            'color_scheme' => 'Farbschema',
            'categories' => 'Kategorien',
            'categories.*.name' => 'Kategoriename',
            'categories.*.quantity' => 'Anzahl',
            'categories.*.price' => 'Ticketpreis',
            ...$scheduleAttributes,
        ]);

        $schedule = [];
        foreach (array_keys(TripSchedule::FIELDS) as $field) {
            if ($data["{$field}_mode"] === TripSchedule::MODE_RELATIVE) {
                $schedule[$field] = ['days' => (int) $data["{$field}_days"], 'time' => $data["{$field}_time"]];
            }
        }
        $this->checkScheduleOrder($schedule);

        $categories = array_map(fn (array $c) => [
            'name' => $c['name'],
            'quantity' => isset($c['quantity']) ? (int) $c['quantity'] : null,
            'price' => isset($c['price']) ? Money::toInput(Money::toCents($c['price'])) : null,
        ], $data['categories']);

        $bank = ! $request->exists('bank_iban')
            ? ($fanclub->settings['bank'] ?? null)
            : (($data['bank_iban'] ?? '') === '' ? null : [
                'holder' => trim($data['bank_holder']),
                'iban' => Iban::normalize($data['bank_iban']),
                'bic' => ($data['bank_bic'] ?? '') !== '' ? Iban::normalizeBic($data['bank_bic']) : null,
            ]);

        $legal = ! $request->exists('legal_name')
            ? ($fanclub->settings['legal'] ?? null)
            : (trim((string) ($data['legal_name'] ?? '')) === '' ? null : [
                'name' => trim($data['legal_name']),
                'address' => trim((string) $data['legal_address']),
                'email' => trim((string) $data['legal_email']),
                'privacy_contact' => trim((string) ($data['legal_privacy_contact'] ?? '')),
            ]);

        $before = [
            'default_trip_categories' => $fanclub->defaultTripCategories(),
            'default_trip_schedule' => $fanclub->defaultTripSchedule(),
            'bank' => $fanclub->settings['bank'] ?? null,
            'payment_days_before_match' => $fanclub->paymentDaysBeforeMatch(),
            'anonymize_after_months' => $fanclub->anonymizeAfterMonths(),
            'non_member_surcharge_cents' => $fanclub->nonMemberSurchargeCents(),
            'legal' => $fanclub->settings['legal'] ?? null,
        ];
        $after = [
            'default_trip_categories' => $categories,
            'default_trip_schedule' => $schedule,
            'bank' => $bank,
            'payment_days_before_match' => (int) $data['payment_days_before_match'],
            'anonymize_after_months' => (int) $data['anonymize_after_months'],
            'non_member_surcharge_cents' => Money::toCents($data['non_member_surcharge']),
            'legal' => $legal,
        ];

        $bankChanged = $before['bank'] !== $after['bank'];
        // The most valuable target: never changeable by platform staff, only by the fanclub's own admins.
        if ($bankChanged && $this->support->current() !== null) {
            throw ValidationException::withMessages([
                'bank_iban' => 'Die Bankverbindung kann in einer Support-Sitzung nicht geändert werden. Das macht ein Admin des Fanclubs selbst.',
            ]);
        }

        $oldScheme = $fanclub->colorSchemeKey();
        $scheme = $data['color_scheme'] ?? $oldScheme;

        $fanclub->update([
            'settings' => [...($fanclub->settings ?? []), ...$after],
            'branding' => [...($fanclub->branding ?? []), 'color_scheme' => $scheme],
        ]);

        $changes = collect($after)
            ->filter(fn ($value, $key) => $before[$key] !== $value)
            ->map(fn ($value, $key) => $key === 'bank'
                ? ['from' => $this->maskedBank($before[$key]), 'to' => $this->maskedBank($value)]
                : ['from' => $before[$key], 'to' => $value])
            ->all();
        if ($scheme !== $oldScheme) {
            $changes['color_scheme'] = ['from' => $oldScheme, 'to' => $scheme];
        }
        if ($changes !== []) {
            Audit::log('settings.updated', $fanclub, $changes);
        }

        $status = 'Einstellungen gespeichert. Kategorien und Termine gelten für neu angelegte Fahrten.';
        if ($bankChanged) {
            $recipients = $this->notifyBankChange($fanclub, $before['bank'], $after['bank'], $request->user());
            $status .= ' Die Änderung der Bankverbindung wurde an '.$recipients.' '.($recipients === 1 ? 'Adresse' : 'Adressen').' gemeldet.';
            if ($this->activeAdmins()->count() < 2) {
                $status .= ' Tipp: Trag einen zweiten Admin ein, damit solche Änderungen jemand mitbekommt.';
            }
        }

        return back()->with('status', $status);
    }

    /**
     * Security notice to all active admins (including whoever changed it) and the fanclub's contact addresses,
     * so that a change through a stolen session does not go unnoticed. One mail per address.
     *
     * @param  array{holder: string, iban: string, bic: string|null}|null  $old
     * @param  array{holder: string, iban: string, bic: string|null}|null  $new
     */
    private function notifyBankChange(Fanclub $fanclub, ?array $old, ?array $new, User $changedBy): int
    {
        $describe = fn (?array $bank) => $bank === null ? null : "{$bank['holder']}, IBAN ".Iban::mask($bank['iban']);

        $recipients = $this->activeAdmins()->map(fn (Membership $m) => $m->user->email)
            ->push($fanclub->contact_email, $fanclub->legalContact()['email'] ?? null)
            ->filter()
            ->map(fn (string $email) => User::normalizeEmail($email))
            ->unique()
            ->values();

        foreach ($recipients as $email) {
            Mail::to($email)->queue(new BankAccountChangedMail(
                fanclubName: $fanclub->name,
                oldAccount: $describe($old),
                newAccount: $describe($new),
                changedBy: $changedBy->full_name,
                changedAt: now()->isoFormat('DD.MM.YYYY, HH:mm'),
                settingsUrl: route('fanclub.admin.settings.edit'),
            ));
        }

        return $recipients->count();
    }

    /**
     * The change log keeps bank accounts masked only (the holder may be a private person).
     *
     * @param  array{holder: string, iban: string, bic: string|null}|null  $bank
     */
    private function maskedBank(?array $bank): ?array
    {
        return $bank === null ? null : [...$bank, 'iban' => Iban::mask($bank['iban'])];
    }

    /**
     * @return Collection<int, Membership>
     */
    private function activeAdmins(): Collection
    {
        return Membership::query()
            ->where('role', MembershipRole::Admin)
            ->where('status', MembershipStatus::Active)
            ->with('user')
            ->get()
            ->filter(fn (Membership $m) => $m->user !== null)
            ->values();
    }

    /**
     * Relative defaults must keep the phase order (checked against an arbitrary match day).
     *
     * @param  array<string, array{days: int, time: string}>  $schedule
     */
    private function checkScheduleOrder(array $schedule): void
    {
        $at = fn (string $field) => isset($schedule[$field])
            ? TripSchedule::resolve('2030-06-15', $schedule[$field]['days'], $schedule[$field]['time'])
            : null;
        $fields = array_keys(TripSchedule::FIELDS);
        $previous = null;

        foreach ($fields as $field) {
            $current = $at($field);
            if ($current !== null && $previous !== null && ! $current->gt($previous[1])) {
                throw ValidationException::withMessages([
                    $field => TripSchedule::FIELDS[$field]['label'].' muss nach „'.TripSchedule::FIELDS[$previous[0]]['label'].'“ liegen.',
                ]);
            }
            if ($current !== null) {
                $previous = [$field, $current];
            }
        }
    }
}
