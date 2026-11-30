<?php

namespace App\Support;

/**
 * Predefined fanclub color schemes (config/branding.php). Fanclubs store only the key,
 * so every rendered color combination is a checked one.
 */
class ColorSchemes
{
    /**
     * @return array<string, array{label: string, primary: string, accent: string, on_accent: string, accent_ink: string}>
     */
    public static function all(): array
    {
        return config('branding.schemes');
    }

    public static function defaultKey(): string
    {
        return config('branding.default');
    }

    public static function exists(?string $key): bool
    {
        return $key !== null && array_key_exists($key, self::all());
    }

    /**
     * @return array{label: string, primary: string, accent: string, on_accent: string, accent_ink: string}
     */
    public static function get(?string $key): array
    {
        return self::all()[self::exists($key) ? $key : self::defaultKey()];
    }

    /** CSS custom properties for the layout. */
    public static function cssVariables(?string $key): string
    {
        $scheme = self::get($key);

        return "--brand-primary: {$scheme['primary']}; --brand-accent: {$scheme['accent']}; "
            ."--brand-on-accent: {$scheme['on_accent']}; --brand-accent-ink: {$scheme['accent_ink']};";
    }

    /** WCAG 2 contrast ratio of two hex colors. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
