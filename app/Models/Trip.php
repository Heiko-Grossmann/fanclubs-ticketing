<?php

namespace App\Models;

use App\Enums\AdvanceAccess;
use App\Enums\AllocationMode;
use App\Enums\BookingPhase;
use App\Enums\BusMode;
use App\Enums\TripStatus;
use App\Enums\Venue;
use App\Support\TripSchedule;
use App\Tenancy\BelongsToFanclub;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\TripFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A match day trip ("Fahrt") with ticket categories, bus seats and booking dates.
 *
 * Phases: advance booking (board/VIP) → member phase → open for non-members → closed.
 * The phase is always derived from the dates; it is never stored.
 */
#[Fillable([
    'fanclub_id', 'opponent', 'venue', 'match_date', 'kickoff_time', 'meeting_point',
    'status', 'allocation_mode', 'waitlist_enabled',
    'bus_mode', 'bus_seats', 'bus_price_cents', 'non_member_surcharge_cents',
    'advance_booking_from', 'advance_limit', 'booking_from', 'members_only_until',
    'opened_for_non_members_at', 'booking_until', 'schedule', 'anonymized_at',
])]
class Trip extends Model
{
    use BelongsToFanclub;

    /** @use HasFactory<TripFactory> */
    use HasFactory;

    protected $attributes = [
        'venue' => 'away',
        'status' => 'draft',
        'allocation_mode' => 'quota',
        'bus_mode' => 'bus_required',
        'waitlist_enabled' => false,
        'advance_limit' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'venue' => Venue::class,
            'status' => TripStatus::class,
            'allocation_mode' => AllocationMode::class,
            'bus_mode' => BusMode::class,
            'waitlist_enabled' => 'boolean',
            'match_date' => 'immutable_date',
            'advance_booking_from' => 'immutable_datetime',
            'booking_from' => 'immutable_datetime',
            'members_only_until' => 'immutable_datetime',
            'opened_for_non_members_at' => 'immutable_datetime',
            'anonymized_at' => 'immutable_datetime',
            'booking_until' => 'immutable_datetime',
            'schedule' => 'array',
            'bus_seats' => 'integer',
            'bus_price_cents' => 'integer',
            'non_member_surcharge_cents' => 'integer',
            'advance_limit' => 'integer',
        ];
    }

    public function categories(): HasMany
    {
        return $this->hasMany(TripCategory::class)->orderBy('position')->orderBy('id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Published trips are shown to members up to and including the match day.
     */
    public function scopeVisibleToMembers(Builder $query): void
    {
        $query->where('status', TripStatus::Published)
            ->whereDate('match_date', '>=', today());
    }

    public function isVisibleToMembers(): bool
    {
        return $this->status === TripStatus::Published && ! $this->match_date->isBefore(today());
    }

    public function phase(?CarbonInterface $at = null): BookingPhase
    {
        $at ??= now();

        if ($this->status === TripStatus::Draft) {
            return BookingPhase::Draft;
        }

        if ($at->gte($this->booking_until)) {
            return BookingPhase::Closed;
        }

        if ($at->lt($this->booking_from)) {
            return $this->advance_booking_from !== null && $at->gte($this->advance_booking_from)
                ? BookingPhase::Advance
                : BookingPhase::Announced;
        }

        $nonMembersFrom = $this->nonMembersFrom();

        return $nonMembersFrom !== null && $at->gte($nonMembersFrom)
            ? BookingPhase::Open
            : BookingPhase::Members;
    }

    /**
     * Start of the non-member phase: manual release or the configured date, whichever is first.
     */
    public function nonMembersFrom(): ?CarbonImmutable
    {
        $dates = array_filter([$this->opened_for_non_members_at, $this->members_only_until]);

        return $dates === [] ? null : min($dates);
    }

    /** Extra charge for a non-member ticket holder or bus passenger (0 = none). */
    public function surchargeFor(bool $isMember): int
    {
        return $isMember ? 0 : $this->non_member_surcharge_cents;
    }

    public function hasAdvanceBooking(): bool
    {
        return $this->advance_booking_from !== null;
    }

    /**
     * When the given member may book for the first time (advance access counts only
     * if the trip has an advance phase). Null if that moment has passed or, for
     * non-members, is not known yet (release by the admin).
     */
    public function bookingOpensFor(AdvanceAccess $access, ?CarbonInterface $at = null, bool $isClubMember = true): ?CarbonImmutable
    {
        $at ??= now();
        $opens = match (true) {
            ! $isClubMember => $this->nonMembersFrom(),
            $access !== AdvanceAccess::None && $this->hasAdvanceBooking() => $this->advance_booking_from,
            default => $this->booking_from,
        };

        return $opens !== null && $at->lt($opens) ? $opens : null;
    }

    /**
     * Form state per booking date: mode (date/relative/none), absolute value and relative rule.
     *
     * @return array<string, array{mode: string, at: string, days: int|string, time: string}>
     */
    public function scheduleFormState(): array
    {
        $state = [];

        foreach (array_keys(TripSchedule::FIELDS) as $field) {
            $rule = $this->schedule[$field] ?? null;
            $value = $this->{$field};

            $state[$field] = [
                'mode' => is_array($rule) ? TripSchedule::MODE_RELATIVE
                    : ($value === null && TripSchedule::isOptional($field) ? TripSchedule::MODE_NONE : TripSchedule::MODE_DATE),
                'at' => $value?->format('Y-m-d\TH:i') ?? '',
                'days' => is_array($rule) ? (int) $rule['days'] : '',
                'time' => is_array($rule) ? (string) $rule['time'] : '',
            ];
        }

        return $state;
    }

    /** Short title for mails: "FC Hafenstadt, 08.12.2026". */
    /** Allocation mode as shown to admins: "Festes Kontingent", "… mit Warteliste" or "Ohne Kontingent". */
    public function allocationLabel(): string
    {
        return AllocationMode::labelFor($this->allocation_mode, $this->waitlist_enabled);
    }

    public function allocationMemberHint(): string
    {
        return AllocationMode::memberHintFor($this->allocation_mode, $this->waitlist_enabled);
    }

    public function isRequestMode(): bool
    {
        return $this->allocation_mode === AllocationMode::Request;
    }

    public function title(): string
    {
        return $this->opponent.', '.$this->match_date->isoFormat('DD.MM.YYYY');
    }

    public function kickoffLabel(): ?string
    {
        return $this->kickoff_time === null ? null : substr((string) $this->kickoff_time, 0, 5);
    }

    /**
     * Latest sensible booking end: kickoff, or end of the match day if the kickoff is open.
     */
    public function latestBookingEnd(): CarbonImmutable
    {
        $kickoff = $this->kickoffLabel();

        return $kickoff === null
            ? $this->match_date->endOfDay()
            : $this->match_date->setTimeFromTimeString($kickoff);
    }

    public function ticketQuota(): int
    {
        return (int) $this->categories->sum('quantity');
    }

    /**
     * Bus seats not covered by the ticket quota; bookable as "bus only".
     */
    public function busOnlySeats(): int
    {
        return max(0, $this->bus_seats - $this->ticketQuota());
    }
}
