<?php

namespace App\Support;

/**
 * Amounts are stored as integer cents (EUR).
 */
final class Money
{
    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.').' €';
    }

    /**
     * Value for <input type="number" step="0.01">, e.g. 4250 → "42.50".
     */
    public static function toInput(?int $cents): ?string
    {
        return $cents === null ? null : number_format($cents / 100, 2, '.', '');
    }

    /**
     * Validated numeric input ("42.5", "42,50") → cents.
     */
    public static function toCents(string|int|float $value): int
    {
        return (int) round((float) str_replace(',', '.', (string) $value) * 100);
    }
}
