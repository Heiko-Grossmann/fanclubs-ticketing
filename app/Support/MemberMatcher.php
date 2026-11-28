<?php

namespace App\Support;

use App\Enums\MemberMatch;
use App\Models\MemberListEntry;
use Illuminate\Support\Str;

/**
 * Compares ticket holder names with the fanclub's member list.
 *
 * Exact: same normalized first and last name (case, umlauts, accents, hyphens and spaces ignored).
 * Similar: likely the same person, e.g. typo (up to 2 letters), short form ("Alex" / "Alexander")
 * or first and last name swapped. The admin decides; nothing is rejected automatically.
 */
final class MemberMatcher
{
    /** @var array<string, true> */
    private array $exact = [];

    /** @var list<array{first: string, last: string, name: string}> */
    private array $entries = [];

    /**
     * @param  iterable<MemberListEntry>  $entries
     */
    public function __construct(iterable $entries)
    {
        foreach ($entries as $entry) {
            $first = self::normalize($entry->first_name);
            $last = self::normalize($entry->last_name);
            $this->exact["{$first} {$last}"] = true;
            $this->entries[] = ['first' => $first, 'last' => $last, 'name' => $entry->fullName()];
        }
    }

    /** Matcher for the current fanclub's list. */
    public static function forCurrentFanclub(): self
    {
        return new self(MemberListEntry::query()->get(['first_name', 'last_name']));
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    /**
     * @return array{result: MemberMatch, suggestion: string|null}
     */
    public function match(string $firstName, string $lastName): array
    {
        $first = self::normalize($firstName);
        $last = self::normalize($lastName);

        if (isset($this->exact["{$first} {$last}"])) {
            return ['result' => MemberMatch::Exact, 'suggestion' => null];
        }

        foreach ($this->entries as $e) {
            $similar = ($e['last'] === $last && self::similarWord($e['first'], $first))
                || ($e['first'] === $first && self::similarWord($e['last'], $last, allowPrefix: false))
                || ($e['first'] === $last && $e['last'] === $first);

            if ($similar) {
                return ['result' => MemberMatch::Similar, 'suggestion' => $e['name']];
            }
        }

        return ['result' => MemberMatch::None, 'suggestion' => null];
    }

    /** Trimmed name with single spaces (stored form). */
    public static function clean(?string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $name));
    }

    /** Normalized "first last" used as lookup key. */
    public static function key(string $firstName, string $lastName): string
    {
        return self::normalize($firstName).' '.self::normalize($lastName);
    }

    /**
     * Lowercase ASCII letters only: "Müller-Lüdenscheidt" → "muellerluedenscheidt", "José" → "jose".
     */
    public static function normalize(string $name): string
    {
        $name = mb_strtolower(self::clean($name));
        $name = strtr($name, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return (string) preg_replace('/[^a-z]/', '', Str::ascii($name));
    }

    private static function similarWord(string $a, string $b, bool $allowPrefix = true): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }

        if ($allowPrefix && min(strlen($a), strlen($b)) >= 3 && (str_starts_with($a, $b) || str_starts_with($b, $a))) {
            return true;
        }

        return min(strlen($a), strlen($b)) >= 4 && levenshtein($a, $b) <= 2;
    }
}
