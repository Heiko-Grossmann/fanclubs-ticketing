<?php

namespace App\Support;

/**
 * Client option file for mariadb/mariadb-dump (used by deploy/deploy.sh for the dump before
 * migrating), so credentials never appear on the command line. Values are quoted and escaped
 * as MariaDB option files expect, so any password works.
 */
class MariaDbOptionFile
{
    /**
     * @param  array{host?: string|null, port?: string|int|null, username?: string|null, password?: string|null}  $connection
     */
    public static function render(array $connection): string
    {
        $lines = ['[client]'];

        foreach (['host' => 'host', 'port' => 'port', 'user' => 'username', 'password' => 'password'] as $option => $key) {
            $value = $connection[$key] ?? null;
            if ($value !== null && $value !== '') {
                $lines[] = $option.'='.self::quote((string) $value);
            }
        }

        return implode("\n", $lines)."\n";
    }

    public static function quote(string $value): string
    {
        return '"'.strtr($value, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']).'"';
    }
}
