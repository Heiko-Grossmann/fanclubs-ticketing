<?php

namespace Database\Factories;

use App\Enums\AdvanceAccess;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Always pass a fanclub (for()) or rely on the default factory; fanclub_id is explicit,
 * so creating works without a fanclub context.
 *
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fanclub_id' => Fanclub::factory(),
            'user_id' => User::factory(),
            'role' => MembershipRole::Member,
            'status' => MembershipStatus::Active,
            'advance_access' => AdvanceAccess::None,
            'is_club_member' => true,
            'approved_at' => now(),
        ];
    }

    /** Approved account of a non-member (books only after the release for non-members). */
    public function nonMember(): static
    {
        return $this->state(fn () => ['is_club_member' => false]);
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => MembershipStatus::Pending, 'approved_at' => null, 'is_club_member' => false]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['status' => MembershipStatus::Rejected, 'approved_at' => null, 'rejected_at' => now()]);
    }

    public function blocked(): static
    {
        return $this->state(fn () => ['status' => MembershipStatus::Blocked]);
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => MembershipRole::Admin]);
    }

    public function treasurer(): static
    {
        return $this->state(fn () => ['is_treasurer' => true]);
    }
}
