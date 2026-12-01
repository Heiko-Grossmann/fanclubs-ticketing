<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only log of admin actions.
 *
 * Not tenant-scoped via BelongsToFanclub because platform actions have no fanclub.
 * Always filter with forFanclub() when showing entries to a fanclub admin.
 */
#[Fillable(['fanclub_id', 'user_id', 'support_session_id', 'action', 'subject_type', 'subject_id', 'data'])]
class AuditLog extends Model
{
    use MassPrunable;

    /** Entries are kept one year; personal details are removed earlier (app:apply-retention). */
    public const RETENTION_DAYS = 365;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function supportSession(): BelongsTo
    {
        return $this->belongsTo(SupportSession::class);
    }

    /** Done by platform staff during a support session. */
    public function isSupport(): bool
    {
        return $this->support_session_id !== null;
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<=', now()->subDays(self::RETENTION_DAYS));
    }

    public function scopeForFanclub(Builder $query, Fanclub $fanclub): void
    {
        $query->where('fanclub_id', $fanclub->getKey());
    }
}
