<?php

namespace App\Enums;

enum MembershipRole: string
{
    case Member = 'member';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Member => 'Nutzer', // "Mitglied" is the fanclub membership flag (is_club_member)
            self::Admin => 'Admin',
        };
    }
}
