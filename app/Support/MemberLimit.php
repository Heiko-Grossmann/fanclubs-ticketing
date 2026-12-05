<?php

namespace App\Support;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Exceptions\MemberLimitReached;
use App\Mail\MemberLimitMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Maximum number of accesses of a fanclub (size of the tariff, fanclubs.member_limit; null = no limit).
 * Counted: active and pending memberships, members, non-members and admins alike. Blocked and rejected ones are free.
 * Enforced for new self-service accesses (registration, access request, activation via the member list);
 * existing accesses and admins added by the platform are never affected.
 * At 90 % and 100 % the fanclub admins and the platform admins get a mail (once per threshold).
 */
final class MemberLimit
{
    public const WARN_PERCENT = 90;

    public static function used(Fanclub $fanclub): int
    {
        return Membership::acrossFanclubs()
            ->where('fanclub_id', $fanclub->getKey())
            ->whereIn('status', [MembershipStatus::Active, MembershipStatus::Pending])
            ->count();
    }

    public static function isFull(Fanclub $fanclub): bool
    {
        return $fanclub->member_limit !== null && self::used($fanclub) >= $fanclub->member_limit;
    }

    /** @throws MemberLimitReached */
    public static function ensureRoom(Fanclub $fanclub): void
    {
        if (self::isFull($fanclub)) {
            // No mail here: callers roll back their transaction. The 100 % mail went out when the last access was taken.
            Log::warning('Member limit reached, new access refused', ['fanclub' => $fanclub->slug, 'limit' => $fanclub->member_limit]);

            throw new MemberLimitReached;
        }
    }

    /**
     * Sends the 90 % / 100 % mail once per threshold; resets when usage drops below 90 % again.
     */
    public static function notify(Fanclub $fanclub): void
    {
        if ($fanclub->member_limit === null || $fanclub->member_limit === 0) {
            return;
        }

        $used = self::used($fanclub);
        $percent = (int) floor($used * 100 / $fanclub->member_limit);
        $level = $percent >= 100 ? 100 : ($percent >= self::WARN_PERCENT ? self::WARN_PERCENT : null);
        $settings = $fanclub->settings ?? [];
        $notified = $settings['member_limit_notified'] ?? null;

        if ($level === $notified || ($level !== null && $notified !== null && $level < $notified)) {
            return;
        }

        $settings['member_limit_notified'] = $level;
        $fanclub->forceFill(['settings' => $settings])->saveQuietly();

        if ($level === null) {
            return;
        }

        $recipients = Membership::acrossFanclubs()
            ->where('fanclub_id', $fanclub->getKey())
            ->where('role', MembershipRole::Admin)
            ->where('status', MembershipStatus::Active)
            ->with('user:id,email')->get()->pluck('user.email')
            ->merge(User::query()->where('is_platform_admin', true)->pluck('email'))
            ->filter()->unique();

        foreach ($recipients as $email) {
            Mail::to($email)->queue(new MemberLimitMail(
                fanclubName: $fanclub->name,
                used: $used,
                limit: $fanclub->member_limit,
                full: $level === 100,
                tariff: (string) $fanclub->tariffLabel(),
            ));
        }
    }
}
