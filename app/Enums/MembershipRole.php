<?php

namespace App\Enums;

enum MembershipRole: string
{
    case Member = 'member';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Member => 'Mitglied',
            self::Admin => 'Admin',
        };
    }
}
