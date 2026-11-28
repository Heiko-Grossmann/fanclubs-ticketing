<?php

namespace App\Enums;

/**
 * Publication state of a trip. The booking phase is derived from the dates (see BookingPhase).
 */
enum TripStatus: string
{
    case Draft = 'draft';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Entwurf',
            self::Published => 'Veröffentlicht',
        };
    }
}
