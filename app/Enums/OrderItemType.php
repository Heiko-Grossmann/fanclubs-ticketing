<?php

namespace App\Enums;

enum OrderItemType: string
{
    /** Ticket of a category, always including a bus seat. */
    case Ticket = 'ticket';

    /** Bus seat without ticket ("Nur Bus"). */
    case BusOnly = 'bus_only';

    public function label(): string
    {
        return match ($this) {
            self::Ticket => 'Ticket',
            self::BusOnly => 'Busplatz ohne Ticket',
        };
    }
}
