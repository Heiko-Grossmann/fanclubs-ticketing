<?php

namespace App\Models;

use App\Enums\AdvanceAccess;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Tenancy\BelongsToFanclub;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A user's access to one fanclub: role, approval status and early booking entitlement.
 */
#[Fillable(['fanclub_id', 'user_id', 'role', 'is_treasurer', 'status', 'advance_access', 'is_club_member', 'approved_at', 'approved_by', 'rejected_at'])]
class Membership extends Model
{
    use BelongsToFanclub;

    /** @use HasFactory<MembershipFactory> */
    use HasFactory;

    use Prunable;

    /** Rejected registrations are deleted after this many days. */
    public const REJECTED_RETENTION_DAYS = 30;

    protected $attributes = [
        'role' => 'member',
        'status' => 'pending',
        'advance_access' => 'none',
        'is_club_member' => false,
        'is_treasurer' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MembershipRole::class,
            'status' => MembershipStatus::class,
            'advance_access' => AdvanceAccess::class,
            'is_club_member' => 'boolean',
            'is_treasurer' => 'boolean',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /**
     * Platform staff (admins, support) use company accounts that are never fanclub members;
     * a private address is used for membership. Safety net behind the friendly checks.
     */
    protected static function booted(): void
    {
        static::creating(function (Membership $membership): void {
            if (User::query()->whereKey($membership->user_id)->where(fn ($q) => $q->where('is_platform_admin', true)->orWhere('is_platform_support', true))->exists()) {
                throw new LogicException('Platform staff accounts cannot have fanclub memberships.');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    public function isActiveAdmin(): bool
    {
        return $this->isActive() && $this->role === MembershipRole::Admin;
    }

    /** Treasurers record incoming payments; admins need the flag as well, it is never implied. */
    public function isActiveTreasurer(): bool
    {
        return $this->isActive() && $this->is_treasurer;
    }

    /** Whether this member may book in the advance phase (board or VIP, fanclub members only). */
    public function hasAdvanceAccess(): bool
    {
        return $this->is_club_member && $this->advance_access !== AdvanceAccess::None;
    }

    /** Label for the fanclub membership flag ("Mitglied" / "Nichtmitglied"). */
    public function clubMemberLabel(): string
    {
        return $this->is_club_member ? 'Mitglied' : 'Nichtmitglied';
    }

    /**
     * Rejected registrations older than the retention period (runs without fanclub context).
     */
    public function prunable(): Builder
    {
        return static::acrossFanclubs()
            ->where('status', MembershipStatus::Rejected)
            ->where('rejected_at', '<=', now()->subDays(self::REJECTED_RETENTION_DAYS));
    }

    /**
     * Remove the account too if it has no other purpose (data minimization).
     */
    protected function pruning(): void
    {
        $user = $this->user;

        if ($user === null || $user->canProvideSupport()) {
            return;
        }

        $hasOtherMemberships = static::acrossFanclubs()
            ->where('user_id', $user->getKey())
            ->whereKeyNot($this->getKey())
            ->exists();

        if (! $hasOtherMemberships) {
            $user->delete();
        }
    }
}
