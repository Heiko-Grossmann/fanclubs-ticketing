<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only log of admin actions.
 *
 * Not tenant-scoped via BelongsToFanclub because platform actions have no fanclub.
 * Always filter with forFanclub() when showing entries to a fanclub admin.
 */
#[Fillable(['fanclub_id', 'user_id', 'action', 'subject_type', 'subject_id', 'data'])]
class AuditLog extends Model
{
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

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeForFanclub(Builder $query, Fanclub $fanclub): void
    {
        $query->where('fanclub_id', $fanclub->getKey());
    }
}
