<?php

namespace App\Enums;

/**
 * Admin review of an order (member check). Only valid orders get a payment request (step 5).
 */
enum OrderReviewStatus: string
{
    case Pending = 'pending';
    case Valid = 'valid';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Prüfung durch den Vorstand läuft',
            self::Valid => 'Vom Vorstand geprüft',
        };
    }
}
