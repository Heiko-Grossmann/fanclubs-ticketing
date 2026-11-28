<?php

namespace App\Enums;

/**
 * Early booking entitlement per membership ("vorab_berechtigung").
 */
enum AdvanceAccess: string
{
    case None = 'none';
    case Board = 'board';
    case Vip = 'vip';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Keine',
            self::Board => 'Vorstand',
            self::Vip => 'VIP',
        };
    }
}
