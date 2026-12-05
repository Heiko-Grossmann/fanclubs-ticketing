<?php

namespace App\Actions;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Exceptions\MemberLimitReached;
use App\Mail\MembershipRequestedMail;
use App\Models\Membership;
use App\Models\User;
use App\Support\MemberLimit;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;

/**
 * Access to the current fanclub for a user: addresses on the member list are activated
 * right away as fanclub members; all others get a pending membership and the admins are informed.
 */
class RequestMembership
{
    public function __construct(
        private readonly CurrentFanclub $current,
        private readonly ActivateListedMembers $listed,
    ) {}

    /**
     * Returns null for platform staff: their company accounts never become fanclub members.
     *
     * @throws MemberLimitReached when a new access would exceed the fanclub's tariff
     */
    public function handle(User $user): ?Membership
    {
        $fanclub = $this->current->require();

        if ($user->canProvideSupport()) {
            return null;
        }

        // A new access needs room in the fanclub's tariff; existing ones are never affected.
        $existing = $user->memberships()->first();
        if ($existing === null) {
            MemberLimit::ensureRoom($fanclub);
        }

        if (($membership = $this->listed->forUser($user)) !== null) {
            if ($existing === null) {
                MemberLimit::notify($fanclub);
            }

            return $membership;
        }

        if ($existing !== null) {
            return $existing;
        }

        $membership = Membership::create([
            'user_id' => $user->getKey(),
            'status' => MembershipStatus::Pending,
        ]);

        $adminEmails = Membership::query()
            ->where('role', MembershipRole::Admin)
            ->where('status', MembershipStatus::Active)
            ->with('user:id,email')
            ->get()
            ->pluck('user.email')
            ->filter();

        foreach ($adminEmails as $email) {
            Mail::to($email)->queue(new MembershipRequestedMail(
                fanclubName: $fanclub->name,
                memberName: $user->full_name,
                adminUrl: route('fanclub.admin.members.index', ['fanclub' => $fanclub->slug, 'status' => 'pending']),
            ));
        }

        MemberLimit::notify($fanclub);

        return $membership;
    }
}
