<?php

namespace App\Enums;

enum MembershipStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Rejected = 'rejected';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Wartet auf Freigabe',
            self::Active => 'Aktiv',
            self::Rejected => 'Abgelehnt',
            self::Blocked => 'Gesperrt',
        };
    }
}
