<?php

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Mail\MembershipApprovedMail;
use App\Models\MemberListEntry;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;

/**
 * E-mail addresses on the fanclub's member list need no approval:
 * such accounts become active fanclub members (is_club_member).
 *
 * Blocked and rejected memberships are left alone; that was a decision of an admin.
 */
class ActivateListedMembers
{
    public function __construct(private readonly CurrentFanclub $current) {}

    public function isListed(string $email): bool
    {
        return MemberListEntry::query()->where('email', User::normalizeEmail($email))->exists();
    }

    /**
     * On login or membership request: creates or upgrades the membership of a listed user.
     * Returns null if the address is not on the list.
     */
    public function forUser(User $user): ?Membership
    {
        if (! $this->isListed($user->email)) {
            return null;
        }

        $membership = $user->memberships()->first()
            ?? new Membership(['user_id' => $user->getKey(), 'status' => MembershipStatus::Pending]);

        $this->activate($membership, notify: false);

        return $membership;
    }

    /**
     * After an import: activates existing accounts of the given addresses in this fanclub.
     * Accounts that do not exist yet are activated on their first login.
     *
     * @param  list<string>  $emails
     * @return int number of changed memberships
     */
    public function forEmails(array $emails): int
    {
        if ($emails === []) {
            return 0;
        }

        $changed = 0;

        Membership::query()
            ->whereHas('user', fn ($q) => $q->whereIn('email', array_map(User::normalizeEmail(...), $emails)))
            ->whereIn('status', [MembershipStatus::Pending, MembershipStatus::Active])
            ->where(fn ($q) => $q->where('status', MembershipStatus::Pending)->orWhere('is_club_member', false))
            ->with('user')
            ->get()
            ->each(function (Membership $membership) use (&$changed): void {
                $this->activate($membership, notify: true);
                $changed++;
            });

        return $changed;
    }

    private function activate(Membership $membership, bool $notify): void
    {
        $wasPending = ! $membership->exists || $membership->status === MembershipStatus::Pending;

        if (! in_array($membership->status, [MembershipStatus::Pending, MembershipStatus::Active], true)) {
            return;
        }
        if (! $wasPending && $membership->is_club_member) {
            return;
        }

        $membership->is_club_member = true;
        if ($wasPending) {
            $membership->status = MembershipStatus::Active;
            $membership->approved_at = now();
            $membership->approved_by = auth()->id();
            $membership->rejected_at = null;
        }
        $membership->save();

        Audit::log($wasPending ? 'membership.approved' : 'membership.updated', $membership, [
            'source' => 'member_list',
            'is_club_member' => ['from' => false, 'to' => true],
        ]);

        if ($wasPending && $notify) {
            $fanclub = $this->current->require();
            Mail::to($membership->user->email)->queue(new MembershipApprovedMail(
                fanclubName: $fanclub->name,
                loginUrl: route('fanclub.login', ['fanclub' => $fanclub->slug]),
            ));
        }
    }
}
