<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The four booking dates of a trip. Each can be set as an absolute date/time ("date"),
 * as "X days before the match at HH:MM" ("relative"), or – where optional – not at all ("none").
 *
 * Relative rules are stored in trips.schedule; the resolved date/time is stored in the
 * date columns, so phase logic only ever reads absolute values. Saving a trip with a new
 * match date recomputes all relative dates (postponed matches).
 */
final class TripSchedule
{
    public const MODE_DATE = 'date';

    public const MODE_RELATIVE = 'relative';

    public const MODE_NONE = 'none';

    public const MAX_DAYS = 365;

    /** Booking dates are set in this grid, so booking starts can be spread over windows (LaunchSlots). */
    public const GRID_MINUTES = 30;

    /** Extra time for the booking end: "end of the day" without having to enter 00:00 of the next day. */
    public const END_OF_DAY = '23:59';

    /**
     * Column => label and meaning of "none" (null = required).
     *
     * @var array<string, array{label: string, none: string|null}>
     */
    public const FIELDS = [
        'advance_booking_from' => ['label' => 'Vorabbuchung ab (Vorstand/VIP)', 'none' => 'Keine Vorabbuchung'],
        'booking_from' => ['label' => 'Buchungsstart für alle Mitglieder', 'none' => null],
        'members_only_until' => ['label' => 'Freigabe für Nichtmitglieder ab', 'none' => 'Nur manuell durch den Admin'],
        'booking_until' => ['label' => 'Buchungsschluss', 'none' => null],
    ];

    public static function isOptional(string $field): bool
    {
        return self::FIELDS[$field]['none'] !== null;
    }

    /**
     * @return list<string>
     */
    public static function modes(string $field): array
    {
        return self::isOptional($field)
            ? [self::MODE_NONE, self::MODE_DATE, self::MODE_RELATIVE]
            : [self::MODE_DATE, self::MODE_RELATIVE];
    }

    /**
     * Selectable times ("HH:MM") of a booking date, plus stored times off the grid (set before the grid existed).
     *
     * @param  array<int, string>  $stored
     * @return list<string>
     */
    public static function times(?string $field = null, array $stored = []): array
    {
        $times = array_map(
            fn (int $minutes) => sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60),
            range(0, 24 * 60 - self::GRID_MINUTES, self::GRID_MINUTES),
        );

        if ($field === 'booking_until') {
            $times[] = self::END_OF_DAY;
        }

        return collect([...$times, ...$stored])->unique()->sort()->values()->all();
    }

    /**
     * @param  array<int, string>  $stored  times that stay valid although they are off the grid
     */
    public static function isAllowedTime(string $field, string $time, array $stored = []): bool
    {
        return in_array($time, self::times($field, $stored), true);
    }

    public static function gridMessage(string $field): string
    {
        return 'Bitte wähle eine Uhrzeit im 30-Minuten-Takt (z. B. 18:00 oder 18:30)'
            .($field === 'booking_until' ? ' oder '.self::END_OF_DAY.' Uhr.' : '.');
    }

    /**
     * "X days before the match day at HH:MM". Null if the input is incomplete or invalid.
     */
    public static function resolve(mixed $matchDate, mixed $daysBefore, mixed $time): ?CarbonImmutable
    {
        if (! is_string($matchDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $matchDate)
            || ! is_numeric($daysBefore) || (int) $daysBefore < 0 || (int) $daysBefore > self::MAX_DAYS
            || ! is_string($time) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $matchDate);

        return $date === false ? null : $date->subDays((int) $daysBefore)->setTimeFromTimeString($time);
    }

    public static function describe(int $daysBefore, string $time): string
    {
        $days = match ($daysBefore) {
            0 => 'Am Spieltag',
            1 => '1 Tag vor dem Spiel',
            default => "{$daysBefore} Tage vor dem Spiel",
        };

        return "{$days} um {$time} Uhr";
    }
}
