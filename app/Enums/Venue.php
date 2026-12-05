<?php

namespace App\Enums;

/** Order of the cases is the order in the trip form; Home is the default (fanclubs mostly travel to home games). */
enum Venue: string
{
    case Home = 'home';
    case Away = 'away';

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
