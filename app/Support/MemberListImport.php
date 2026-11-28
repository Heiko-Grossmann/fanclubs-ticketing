<?php

namespace App\Support;

/**
 * Parses a member list (first and last name, optional e-mail) from CSV or pasted text.
 *
 * - Excel CSV in UTF-8 or Windows-1252 (German Excel default), separator ; or , or tab.
 * - Optional header row: columns "Vorname", "Nachname" and "E-Mail" are found by name (other columns ignored).
 * - Without header: "Vorname;Nachname;E-Mail"; a line without separator is "Vorname Nachname [E-Mail]".
 * - Invalid e-mail addresses are dropped (the name is kept) and counted.
 */
final class MemberListImport
{
    public const MAX_ROWS = 5000;

    /**
     * @return array{rows: list<array{first_name: string, last_name: string, email: string|null}>, skipped: int, invalid_emails: int}
     */
    public static function parse(string $content): array
    {
        $content = self::toUtf8($content);
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $lines = array_values(array_filter($lines, fn (string $l) => trim($l, " \t;,") !== ''));

        if ($lines === []) {
            return ['rows' => [], 'skipped' => 0, 'invalid_emails' => 0];
        }

        $delimiter = self::delimiter($lines[0]);
        $firstCol = 0;
        $lastCol = 1;
        $emailCol = 2;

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
            if (in_array($cell, ['e-mail', 'email', 'mail', 'e-mail-adresse', 'emailadresse', 'e-mail adresse'], true)) {
                $emailCol = $i;
                $hasHeader = $hasEmailHeader = true;
            }
        }
        if ($hasHeader && ! isset($hasEmailHeader)) {
            $emailCol = null; // header without e-mail column: other columns are ignored
        }
        if ($hasHeader) {
            array_shift($lines);
        }

        $rows = [];
        $skipped = 0;
        $invalidEmails = 0;

        foreach ($lines as $line) {
            $email = '';

            if ($delimiter === null) {
                // "Vorname Nachname [E-Mail]": last word is the last name
                $parts = preg_split('/\s+/u', MemberMatcher::clean($line)) ?: [];
                if (count($parts) > 2 && str_contains((string) end($parts), '@')) {
                    $email = (string) array_pop($parts);
                }
                $last = count($parts) > 1 ? array_pop($parts) : '';
                $first = implode(' ', $parts);
            } else {
                $cells = self::cells($line, $delimiter);
                $first = $cells[$firstCol] ?? '';
                $last = $cells[$lastCol] ?? '';
                $email = $emailCol !== null ? ($cells[$emailCol] ?? '') : '';
            }

            $first = MemberMatcher::clean($first);
            $last = MemberMatcher::clean($last);
            $email = mb_strtolower(trim($email));

            if ($first === '' || $last === '' || mb_strlen($first) > 100 || mb_strlen($last) > 100) {
                $skipped++;

                continue;
            }

            // A wrong address must not block the name: keep the person, drop the address.
            if ($email !== '' && (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
                $invalidEmails++;
                $email = '';
            }

            $rows[] = ['first_name' => $first, 'last_name' => $last, 'email' => $email === '' ? null : $email];
        }

        return ['rows' => $rows, 'skipped' => $skipped, 'invalid_emails' => $invalidEmails];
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
