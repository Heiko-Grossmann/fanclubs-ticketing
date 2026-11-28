<?php

namespace App\Actions;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Mail\MembershipRequestedMail;
use App\Models\Membership;
use App\Models\User;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Mail;

/**
 * Creates a pending membership in the current fanclub and informs its admins.
 */
class RequestMembership
{
    public function __construct(private readonly CurrentFanclub $current) {}

    public function handle(User $user): Membership
    {
        $fanclub = $this->current->require();

        $existing = $user->memberships()->first();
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

        return $membership;
    }
}
