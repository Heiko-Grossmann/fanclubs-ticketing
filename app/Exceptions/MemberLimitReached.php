<?php

namespace App\Exceptions;

use RuntimeException;

/** A new access to a fanclub would exceed the size of its tariff (fanclubs.member_limit). */
class MemberLimitReached extends RuntimeException
{
    public function userMessage(string $fanclubName): string
    {
        return "{$fanclubName} hat derzeit keine freien Zugänge auf der Plattform. Bitte wende dich an den Vorstand des Fanclubs.";
    }
}
