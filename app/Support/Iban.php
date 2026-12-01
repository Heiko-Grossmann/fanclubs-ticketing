<?php

namespace App\Support;

/**
 * IBAN/BIC helpers (checksum per ISO 13616, mod 97).
 */
final class Iban
{
    public static function normalize(?string $iban): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $iban));
    }

    public static function isValid(?string $iban): bool
    {
        $iban = self::normalize($iban);

        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            return false;
        }
        if (str_starts_with($iban, 'DE') && strlen($iban) !== 22) {
            return false;
        }

        $rearranged = substr($iban, 4).substr($iban, 0, 4);
        $digits = '';
        foreach (str_split($rearranged) as $char) {
            $digits .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }

        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder === 1;
    }

    /** "DE89370400440532013000" → "DE89 3704 0044 0532 0130 00" */
    public static function format(?string $iban): string
    {
        return trim(chunk_split(self::normalize($iban), 4, ' '));
    }

    /** "DE89370400440532013000" → "DE89 •••• •••• •••• ••30 00" (country, check digits and last 4 visible) */
    public static function mask(?string $iban): string
    {
        $iban = self::normalize($iban);
        if (strlen($iban) <= 8) {
            return self::format($iban);
        }

        // mb_str_split: "•" is multibyte, chunk_split would cut it apart
        return implode(' ', mb_str_split(substr($iban, 0, 4).str_repeat('•', strlen($iban) - 8).substr($iban, -4), 4));
    }

    public static function normalizeBic(?string $bic): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', (string) $bic));
    }

    public static function isValidBic(?string $bic): bool
    {
        return preg_match('/^[A-Z]{4}[A-Z]{2}[A-Z0-9]{2}([A-Z0-9]{3})?$/', self::normalizeBic($bic)) === 1;
    }
}
