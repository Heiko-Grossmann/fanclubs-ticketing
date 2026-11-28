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
