<?php

namespace App\Models;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Passwordless account (login via email code). One account per email address.
 */
#[Fillable(['first_name', 'last_name', 'email', 'email_verified_at', 'is_platform_admin', 'is_platform_support', 'last_login_at'])]
#[Hidden(['remember_token', 'two_factor_secret', 'two_factor_last_timestep'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_platform_admin' => 'boolean',
            'is_platform_support' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_timestep' => 'integer',
            'last_login_at' => 'datetime',
        ];
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => self::normalizeEmail($value));
    }

    protected function fullName(): Attribute
    {
        return Attribute::make(get: fn () => trim($this->first_name.' '.$this->last_name));
    }

    /**
     * Memberships in the current fanclub only (tenant-scoped).
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function isFanclubAdminAnywhere(): bool
    {
        return Membership::acrossFanclubs()
            ->where('user_id', $this->getKey())
            ->where('role', MembershipRole::Admin)
            ->where('status', MembershipStatus::Active)
            ->exists();
    }

    /**
     * Platform staff: may open support sessions in any active fanclub.
     * Company accounts only; never fanclub members (see Membership::booted()).
     */
    public function canProvideSupport(): bool
    {
        return $this->is_platform_admin || $this->is_platform_support;
    }

    /** Membership in any fanclub (platform staff must have none). */
    public function hasAnyMembership(): bool
    {
        return Membership::acrossFanclubs()->where('user_id', $this->getKey())->exists();
    }

    public function requiresTwoFactor(): bool
    {
        return $this->canProvideSupport() || $this->isFanclubAdminAnywhere();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * No passwords in this application.
     */
    public function getAuthPassword(): string
    {
        return '';
    }
}
