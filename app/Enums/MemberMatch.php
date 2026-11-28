<?php

namespace App\Enums;

/**
 * Result of comparing a ticket holder's name with the fanclub's member list.
 */
enum MemberMatch: string
{
    case Exact = 'exact';
    case Similar = 'similar';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Exact => 'Treffer',
            self::Similar => 'Ähnlich',
            self::None => 'Kein Treffer',
        };
    }

    public function chipClass(): string
    {
        return match ($this) {
            self::Exact => 'bg-green-50 text-green-800',
            self::Similar => 'bg-amber-50 text-amber-900',
            self::None => 'bg-red-50 text-red-800',
        };
    }

    /** Worst result first: none < similar < exact. */
    public function rank(): int
    {
        return match ($this) {
            self::None => 0,
            self::Similar => 1,
            self::Exact => 2,
        };
    }
}
