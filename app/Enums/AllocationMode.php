<?php

namespace App\Enums;

/**
 * How tickets of a trip are allocated ("Vergabemodus"). Together with trips.waitlist_enabled this
 * gives the three modes shown to admins: fixed quota, fixed quota with waitlist, no quota.
 */
enum AllocationMode: string
{
    /** First come, first served within the quota, optionally with waitlist ("Festes Kontingent"). */
    case Quota = 'quota';

    /** Members send requests without limit, the admin allocates or declines ("Ohne Kontingent"). */
    case Request = 'request';

    public const OPTION_QUOTA = 'quota';

    public const OPTION_QUOTA_WAITLIST = 'quota_waitlist';

    public const OPTION_REQUEST = 'request';

    /**
     * Modes as offered in the trip form: option key → [label, explanation].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function options(): array
    {
        return [
            self::OPTION_QUOTA => ['Festes Kontingent', 'Wer zuerst bestellt, bekommt die Tickets. Ist eine Kategorie ausgebucht, ist dort keine Bestellung mehr möglich.'],
            self::OPTION_QUOTA_WAITLIST => ['Festes Kontingent mit Warteliste', 'Wer zuerst bestellt, bekommt die Tickets. Danach kommen Bestellungen auf die Warteliste und rücken nach, wenn Tickets frei werden.'],
            self::OPTION_REQUEST => ['Ohne Kontingent', 'Manuelle Vergabe, z. B. nach Reihenfolge beim Bestelleingang. Mitglieder stellen Ticketanfragen, der Vorstand teilt zu oder sagt ab.'],
        ];
    }

    /**
     * Form option key → stored attributes.
     *
     * @return array{allocation_mode: string, waitlist_enabled: bool}|null
     */
    public static function fromOption(string $option): ?array
    {
        return match ($option) {
            self::OPTION_QUOTA => ['allocation_mode' => self::Quota->value, 'waitlist_enabled' => false],
            self::OPTION_QUOTA_WAITLIST => ['allocation_mode' => self::Quota->value, 'waitlist_enabled' => true],
            self::OPTION_REQUEST => ['allocation_mode' => self::Request->value, 'waitlist_enabled' => false],
            default => null,
        };
    }

    public static function optionFor(self $mode, bool $waitlist): string
    {
        return match (true) {
            $mode === self::Request => self::OPTION_REQUEST,
            $waitlist => self::OPTION_QUOTA_WAITLIST,
            default => self::OPTION_QUOTA,
        };
    }

    public static function labelFor(self $mode, bool $waitlist): string
    {
        return self::options()[self::optionFor($mode, $waitlist)][0];
    }

    /** One line for members in the trip header. */
    public static function memberHintFor(self $mode, bool $waitlist): string
    {
        return match (self::optionFor($mode, $waitlist)) {
            self::OPTION_QUOTA => 'Festes Kontingent: wer zuerst bestellt',
            self::OPTION_QUOTA_WAITLIST => 'Festes Kontingent mit Warteliste',
            default => 'Ohne Kontingent: Vergabe durch den Vorstand',
        };
    }
}
