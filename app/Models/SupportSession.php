<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Time-limited access of a platform admin or support user to one fanclub's admin area.
 *
 * Platform-level record (not tenant-scoped via BelongsToFanclub, like AuditLog):
 * always filter by fanclub_id when showing sessions to a fanclub admin.
 */
#[Fillable(['fanclub_id', 'user_id', 'reason', 'started_at', 'expires_at', 'ended_at'])]
class SupportSession extends Model
{
    use MassPrunable;

    /** Kept as long as the audit log. */
    public const RETENTION_DAYS = AuditLog::RETENTION_DAYS;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fanclub(): BelongsTo
    {
        return $this->belongsTo(Fanclub::class);
    }

    public function isActive(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }

    /** End time for display: when it was ended, or when it expires/expired. */
    public function endsAt(): \DateTimeInterface
    {
        return $this->ended_at ?? $this->expires_at;
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('ended_at')->where('expires_at', '>', now());
    }

    public function prunable(): Builder
    {
        return static::where('started_at', '<=', now()->subDays(self::RETENTION_DAYS));
    }
}
