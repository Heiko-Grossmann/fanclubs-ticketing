<?php

namespace App\Support;

use App\Enums\FanclubStatus;
use App\Enums\MembershipStatus;
use App\Enums\TripStatus;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Trip;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Platform-wide capacity per 30-minute window for the booking start of the members (trips.booking_from), so that
 * not too many fanclubs start at the same moment (docs/performance.md). Other booking dates have no capacity.
 *
 * Counted are the active club members of all active fanclubs with a published trip starting in the window, each
 * fanclub once. A window without other fanclubs is always available, so a fanclub larger than the capacity can start.
 * Reads across fanclubs on purpose, but only ever reveals whether a window is full, never who uses it.
 */
final class LaunchSlots
{
    private const LOCK = 'launch-slots';

    /** Maximum number of members per window; null = no limit. */
    public static function capacity(): ?int
    {
        $capacity = (int) config('platform.launch_slot_capacity');

        return $capacity > 0 ? $capacity : null;
    }

    public static function windowStart(CarbonInterface $at): CarbonImmutable
    {
        $at = CarbonImmutable::instance($at)->startOfMinute();

        return $at->subMinutes($at->minute % TripSchedule::GRID_MINUTES);
    }

    /**
     * Windows of a day ("HH:MM") that are full for this fanclub. The window the given trip already holds is never full.
     *
     * @return list<string>
     */
    public static function fullTimes(Fanclub $fanclub, CarbonInterface $day, ?Trip $trip = null): array
    {
        $capacity = self::capacity();

        if ($capacity === null) {
            return [];
        }

        $from = CarbonImmutable::instance($day)->startOfDay();
        $starts = Trip::acrossFanclubs()
            ->where('status', TripStatus::Published)
            ->where('fanclub_id', '!=', $fanclub->getKey())
            ->where('booking_from', '>=', $from)
            ->where('booking_from', '<', $from->addDay())
            ->whereHas('fanclub', fn ($query) => $query->where('status', FanclubStatus::Active))
            ->get(['fanclub_id', 'booking_from']);

        if ($starts->isEmpty()) {
            return [];
        }

        $members = Membership::acrossFanclubs()
            ->whereIn('fanclub_id', [...$starts->pluck('fanclub_id')->unique(), $fanclub->getKey()])
            ->where('status', MembershipStatus::Active)
            ->where('is_club_member', true)
            ->selectRaw('fanclub_id, count(*) as total')
            ->groupBy('fanclub_id')
            ->pluck('total', 'fanclub_id');
        $own = (int) ($members[$fanclub->getKey()] ?? 0);
        $held = $trip !== null && self::holdsWindow($trip) ? self::windowStart($trip->booking_from) : null;

        return $starts
            ->groupBy(fn (Trip $t) => self::windowStart($t->booking_from)->format('H:i'))
            ->filter(function ($trips) use ($members, $own, $capacity): bool {
                $others = $trips->pluck('fanclub_id')->unique()->sum(fn (int $id) => (int) ($members[$id] ?? 0));

                return $others > 0 && $others + $own > $capacity;
            })
            ->keys()
            ->reject(fn (string $time) => $held !== null && $held->isSameDay($from) && $held->format('H:i') === $time)
            ->sort()->values()->all();
    }

    /**
     * Saves a trip after checking its window. The platform-wide lock is taken before the transaction of the save and
     * released after its commit, so two fanclubs can never both get the last room of a window.
     *
     * @template TReturn
     *
     * @param  array<string, mixed>  $attributes  validated trip attributes (TripRequest::tripAttributes())
     * @param  callable(): TReturn  $save
     * @return TReturn
     *
     * @throws ValidationException
     */
    public static function reserve(Fanclub $fanclub, ?Trip $trip, array $attributes, callable $save): mixed
    {
        if (! self::needsCheck($trip, $attributes)) {
            return $save();
        }

        try {
            return Cache::lock(self::LOCK, 30)->block(5, function () use ($fanclub, $attributes, $save) {
                $message = self::fullMessage($fanclub, $attributes['booking_from']);

                return $message === null ? $save() : throw ValidationException::withMessages(['booking_from' => $message]);
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['booking_from' => 'Gerade werden andere Fahrten gespeichert. Bitte speichere in ein paar Sekunden noch einmal.']);
        }
    }

    /**
     * Published trip whose booking start only moves along with a new match date ("X days before the match").
     * Such a trip is always saved; the admin gets a warning if the new window is full.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function movesWithMatch(?Trip $trip, array $attributes): bool
    {
        $rule = $trip?->schedule['booking_from'] ?? null;

        return $rule !== null
            && $trip->status === TripStatus::Published
            && $attributes['match_date'] !== $trip->match_date->toDateString()
            && ($attributes['schedule']['booking_from'] ?? null) == $rule;
    }

    /** Text for a full window with free alternatives, null if there is room. */
    public static function fullMessage(Fanclub $fanclub, CarbonInterface $at): ?string
    {
        $window = self::windowStart($at);
        $full = self::fullTimes($fanclub, $window);

        if (! in_array($window->format('H:i'), $full, true)) {
            return null;
        }

        $free = self::alternatives($window, $full);

        return 'Am '.$window->isoFormat('dd DD.MM.').' um '.$window->format('H:i').' Uhr starten schon zu viele andere Buchungen.'
            .($free === [] ? ' Bitte wähle einen anderen Tag.' : ' Frei ist zum Beispiel '.implode(', ', $free).' Uhr.');
    }

    /**
     * Up to three free windows of the same day closest to the wanted one, between 8:00 and 22:00.
     *
     * @param  list<string>  $full
     * @return list<string>
     */
    private static function alternatives(CarbonImmutable $window, array $full): array
    {
        return collect(TripSchedule::times())
            ->reject(fn (string $time) => in_array($time, $full, true) || $time < '08:00' || $time > '22:00')
            ->filter(fn (string $time) => $window->setTimeFromTimeString($time)->isFuture())
            ->sortBy(fn (string $time) => abs($window->diffInMinutes($window->setTimeFromTimeString($time))))
            ->take(3)->sort()->values()->all();
    }

    /** @param  array<string, mixed>  $attributes */
    private static function needsCheck(?Trip $trip, array $attributes): bool
    {
        $at = $attributes['booking_from'];

        return self::capacity() !== null
            && $attributes['status'] === TripStatus::Published->value
            && $at->isFuture()
            && ! ($trip !== null && self::holdsWindow($trip) && self::windowStart($trip->booking_from)->equalTo(self::windowStart($at)))
            && ! self::movesWithMatch($trip, $attributes);
    }

    /** Only published trips take up room; drafts are checked when they get published. */
    private static function holdsWindow(Trip $trip): bool
    {
        return $trip->exists && $trip->status === TripStatus::Published;
    }
}
