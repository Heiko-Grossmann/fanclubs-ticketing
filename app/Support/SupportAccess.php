<?php

namespace App\Support;

use App\Enums\AdvanceAccess;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\SupportSession;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;

/**
 * Support sessions: platform admins and support users open a fanclub's admin area
 * for a stated reason and a limited time. Every admin action during the session is
 * marked in the audit log (Audit::log reads current()).
 */
final class SupportAccess
{
    public const SESSION_KEY = 'support_session_id';

    private ?SupportSession $current = null;

    public static function minutes(): int
    {
        return (int) config('platform.support_session_minutes', 120);
    }

    /** Support session of the current request (set by EnsureFanclubAdmin). */
    public function current(): ?SupportSession
    {
        return $this->current;
    }

    public function setCurrent(?SupportSession $session): void
    {
        $this->current = $session;
    }

    /**
     * Stand-in for the member view during a support session: an active regular member
     * without advance access. Never saved (Membership::booted() rejects staff accounts).
     */
    public static function previewMembership(User $user, Fanclub $fanclub): Membership
    {
        $membership = new Membership([
            'role' => MembershipRole::Member,
            'status' => MembershipStatus::Active,
            'advance_access' => AdvanceAccess::None,
            'is_club_member' => true,
        ]);
        $membership->user_id = $user->getKey();
        $membership->fanclub_id = $fanclub->getKey();

        return $membership;
    }

    public function start(User $user, Fanclub $fanclub, string $reason, Session $session): SupportSession
    {
        $support = DB::transaction(function () use ($user, $fanclub, $reason): SupportSession {
            $this->endAllFor($user);

            return SupportSession::create([
                'fanclub_id' => $fanclub->getKey(),
                'user_id' => $user->getKey(),
                'reason' => $reason,
                'started_at' => now(),
                'expires_at' => now()->addMinutes(self::minutes()),
            ]);
        });

        $this->setCurrent($support);
        Audit::log('support.session_started', $support, ['reason' => $reason], $fanclub);
        $session->put(self::SESSION_KEY, $support->getKey());

        return $support;
    }

    /**
     * Active support session of this user for this fanclub, taken from the HTTP session.
     */
    public function resolve(User $user, Fanclub $fanclub, Session $session): ?SupportSession
    {
        $id = $session->get(self::SESSION_KEY);

        if ($id === null || ! $user->canProvideSupport()) {
            return null;
        }

        return SupportSession::query()
            ->active()
            ->whereKey($id)
            ->where('user_id', $user->getKey())
            ->where('fanclub_id', $fanclub->getKey())
            ->first();
    }

    /**
     * End the session stored in the HTTP session (button or logout).
     */
    public function endFromSession(Session $session): ?SupportSession
    {
        $id = $session->pull(self::SESSION_KEY);
        $support = $id !== null ? SupportSession::query()->active()->find($id) : null;

        if ($support !== null) {
            $this->end($support);
        }

        return $support;
    }

    public function end(SupportSession $support): void
    {
        $support->update(['ended_at' => now()]);

        $previous = $this->current;
        $this->setCurrent($support);
        Audit::log('support.session_ended', $support, [], $support->fanclub);
        $this->setCurrent($previous);
    }

    /** End all open sessions of a user (new session started, support role revoked). */
    public function endAllFor(User $user): void
    {
        SupportSession::query()->active()->where('user_id', $user->getKey())->with('fanclub')->get()
            ->each(fn (SupportSession $s) => $this->end($s));
    }
}
