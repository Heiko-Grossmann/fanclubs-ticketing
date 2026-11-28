<?php

namespace App\Enums;

/**
 * Whether tickets come with a bus seat. Only BusRequired is used for now;
 * the column exists so other modes can be added without a migration.
 */
enum BusMode: string
{
    case BusRequired = 'bus_required';
    case Optional = 'optional';
    case NoBus = 'no_bus';

    public function label(): string
    {
        return match ($this) {
            self::BusRequired => 'Tickets immer mit Busplatz',
            self::Optional => 'Busplatz optional',
            self::NoBus => 'Ohne Bus',
        };
    }
}
