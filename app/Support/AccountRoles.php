<?php

namespace App\Support;

use App\Enums\AdvanceAccess;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;

/**
 * Plain German role texts for the account menu and the account page ("Admin", "Kassenwart", "Mitglied" ...).
 */
final class AccountRoles
{
    /** @return list<string> */
    public static function platform(User $user): array
    {
        return array_values(array_filter([
            $user->is_platform_admin ? 'Plattform-Admin' : null,
            $user->is_platform_support ? 'Support' : null,
        ]));
    }

    /** @return list<string> */
    public static function membership(Membership $membership): array
    {
        if ($membership->status !== MembershipStatus::Active) {
            return ['Zugang: '.$membership->status->label()];
        }

        return array_values(array_filter([
            $membership->role === MembershipRole::Admin ? 'Admin' : null,
            $membership->is_treasurer ? 'Kassenwart' : null,
            $membership->clubMemberLabel(),
            $membership->advance_access !== AdvanceAccess::None ? 'Vorabbuchung als '.$membership->advance_access->label() : null,
        ]));
    }

    /**
     * Roles in the current area: platform roles for platform staff, otherwise the membership in the
     * current fanclub (none outside a fanclub).
     *
     * @return list<string>
     */
    public static function forArea(User $user, ?Fanclub $fanclub): array
    {
        $platform = self::platform($user);
        if ($platform !== [] || $fanclub === null) {
            return $platform;
        }

        $membership = self::membershipIn($user, $fanclub);

        return $membership === null ? ['Kein Zugang zu diesem Fanclub'] : self::membership($membership);
    }

    public static function membershipIn(User $user, ?Fanclub $fanclub): ?Membership
    {
        if ($fanclub === null) {
            return null;
        }

        return Membership::acrossFanclubs()
            ->where('fanclub_id', $fanclub->getKey())
            ->where('user_id', $user->getKey())
            ->first();
    }
}
