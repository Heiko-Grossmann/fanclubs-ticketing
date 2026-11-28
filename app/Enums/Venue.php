<?php

namespace App\Enums;

enum Venue: string
{
    case Away = 'away';
    case Home = 'home';

    public function label(): string
    {
        return match ($this) {
            self::Away => 'Auswärts',
            self::Home => 'Heim',
        };
    }

    public function tripLabel(): string
    {
        return match ($this) {
            self::Away => 'Auswärtsfahrt',
            self::Home => 'Heimspiel',
        };
    }
}
