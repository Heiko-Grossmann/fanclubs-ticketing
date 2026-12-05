<?php

namespace App\Enums;

/**
 * Plan of a fanclub (stored in fanclubs.plan). Together with the size (fanclubs.member_limit) it makes the tariff.
 */
enum FanclubPlan: string
{
    case Demo = 'demo';
    case Basic = 'basic';
    case Premium = 'premium';
    case Free = 'free';

    /** Length of the demo; the end is stored as contract_ends_at. */
    public const DEMO_DAYS = 30;

    public function label(): string
    {
        return match ($this) {
            self::Demo => 'Demo (30 Tage)',
            self::Basic => 'Basis',
            self::Premium => 'Premium',
            self::Free => 'kostenfrei',
        };
    }

    /** Premium needs the banking connection (docs/offene-punkte.md, "Später: Banking"). */
    public function isAvailable(): bool
    {
        return $this !== self::Premium;
    }
}
