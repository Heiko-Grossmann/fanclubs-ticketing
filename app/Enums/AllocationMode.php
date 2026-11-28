<?php

namespace App\Enums;

/**
 * How tickets of a trip are allocated ("Vergabemodus").
 */
enum AllocationMode: string
{
    /** First come, first served within the quota ("kontingent"). */
    case Quota = 'quota';

    /** Members submit requests without limit, the admin allocates ("wunsch"). */
    case Request = 'request';

    public function label(): string
    {
        return match ($this) {
            self::Quota => 'Festes Kontingent (wer zuerst bucht)',
            self::Request => 'Wunschbuchung (Admin teilt zu)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Quota => 'Kontingent',
            self::Request => 'Wunsch',
        };
    }

    public function memberHint(): string
    {
        return match ($this) {
            self::Quota => 'Festes Kontingent: wer zuerst bucht',
            self::Request => 'Wunschbuchung: Zuteilung durch den Vorstand',
        };
    }
}
