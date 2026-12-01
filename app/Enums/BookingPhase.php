<?php

namespace App\Enums;

use App\Models\Membership;

/**
 * Booking phase of a trip at a given time, derived from its dates (Trip::phase()).
 */
enum BookingPhase: string
{
    case Draft = 'draft';
    case Announced = 'announced';
    case Advance = 'advance';
    case Members = 'members';
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Entwurf',
            self::Announced => 'Angekündigt',
            self::Advance => 'Vorabbuchung',
            self::Members => 'Mitgliederphase',
            self::Open => 'Offen für Nichtmitglieder',
            self::Closed => 'Buchung geschlossen',
        };
    }

    /**
     * Phases in which any booking is possible (subject to the per-phase rules).
     */
    public function acceptsBookings(): bool
    {
        return in_array($this, [self::Advance, self::Members, self::Open], true);
    }

    /**
     * Phase as shown to a member: members without advance access don't learn that an advance phase exists;
     * for them the trip stays "announced" until the members phase starts.
     */
    public function shownTo(Membership $membership): self
    {
        return $this === self::Advance && ! $membership->hasAdvanceAccess() ? self::Announced : $this;
    }
}
