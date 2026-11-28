<?php

namespace App\Support;

/**
 * Parses a member list (first and last name) from CSV or pasted text.
 *
 * - Excel CSV in UTF-8 or Windows-1252 (German Excel default), separator ; or , or tab.
 * - Optional header row: columns "Vorname" and "Nachname" are found by name (other columns ignored).
 * - Without header: "Vorname;Nachname"; a line without separator is "Vorname Nachname".
 */
final class MemberListImport
{
    public const MAX_ROWS = 5000;

    /**
     * @return array{rows: list<array{first_name: string, last_name: string}>, skipped: int}
     */
    public static function parse(string $content): array
    {
        $content = self::toUtf8($content);
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $lines = array_values(array_filter($lines, fn (string $l) => trim($l, " \t;,") !== ''));

        if ($lines === []) {
            return ['rows' => [], 'skipped' => 0];
        }

        $delimiter = self::delimiter($lines[0]);
        $firstCol = 0;
        $lastCol = 1;

        $header = array_map(fn ($c) => mb_strtolower(trim((string) $c)), self::cells($lines[0], $delimiter));
        $hasHeader = false;
        foreach ($header as $i => $cell) {
            if (in_array($cell, ['vorname', 'first name', 'firstname'], true)) {
                $firstCol = $i;
                $hasHeader = true;
            }
            if (in_array($cell, ['nachname', 'name', 'last name', 'lastname', 'familienname'], true)) {
                $lastCol = $i;
                $hasHeader = true;
            }
        }
        if ($hasHeader) {
            array_shift($lines);
        }

        $rows = [];
        $skipped = 0;

        foreach ($lines as $line) {
            if ($delimiter === null) {
                // "Vorname Nachname": last word is the last name
                $parts = preg_split('/\s+/u', MemberMatcher::clean($line)) ?: [];
                $last = count($parts) > 1 ? array_pop($parts) : '';
                $first = implode(' ', $parts);
            } else {
                $cells = self::cells($line, $delimiter);
                $first = $cells[$firstCol] ?? '';
                $last = $cells[$lastCol] ?? '';
            }

            $first = MemberMatcher::clean($first);
            $last = MemberMatcher::clean($last);

            if ($first === '' || $last === '' || mb_strlen($first) > 100 || mb_strlen($last) > 100) {
                $skipped++;

                continue;
            }

            $rows[] = ['first_name' => $first, 'last_name' => $last];
        }

        return ['rows' => $rows, 'skipped' => $skipped];
    }

    private static function toUtf8(string $content): string
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);

        return mb_check_encoding($content, 'UTF-8') ? $content : mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    private static function delimiter(string $line): ?string
    {
        foreach ([';', "\t", ','] as $delimiter) {
            if (str_contains($line, $delimiter)) {
                return $delimiter;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function cells(string $line, ?string $delimiter): array
    {
        if ($delimiter === null) {
            return [$line];
        }

        return array_map(fn ($c) => (string) $c, str_getcsv($line, $delimiter, '"', ''));
    }
}
