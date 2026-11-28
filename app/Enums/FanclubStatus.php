<?php

namespace App\Enums;

enum FanclubStatus: string
{
    case Requested = 'requested';
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Angefragt',
            self::Active => 'Aktiv',
            self::Suspended => 'Gesperrt',
        };
    }
}
