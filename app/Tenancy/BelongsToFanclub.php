<?php

namespace App\Tenancy;

use App\Models\Fanclub;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant isolation for models with a fanclub_id column.
 *
 * - Reads are always filtered to the current fanclub (FanclubScope).
 * - New rows get the current fanclub_id; writing into another fanclub fails.
 * - fanclub_id cannot be changed after creation.
 * - Cross-tenant reads must be explicit via acrossFanclubs().
 *
 * @mixin Model
 */
trait BelongsToFanclub
{
    public static function bootBelongsToFanclub(): void
    {
        static::addGlobalScope(new FanclubScope);

        static::creating(function (Model $model): void {
            $currentId = app(CurrentFanclub::class)->id();

            if ($model->getAttribute('fanclub_id') === null) {
                if ($currentId === null) {
                    throw new MissingFanclubContext('Cannot create '.$model::class.' without fanclub context or explicit fanclub_id.');
                }

                $model->setAttribute('fanclub_id', $currentId);

                return;
            }

            if ($currentId !== null && (int) $model->getAttribute('fanclub_id') !== $currentId) {
                throw new MissingFanclubContext('Cannot create '.$model::class.' for another fanclub.');
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('fanclub_id')) {
                throw new MissingFanclubContext('fanclub_id of '.$model::class.' must not change.');
            }
        });
    }

    /**
     * Query without tenant restriction. Only for platform administration,
     * console jobs and cross-fanclub checks of the logged-in user.
     */
    public static function acrossFanclubs(): Builder
    {
        return static::withoutGlobalScope(FanclubScope::class);
    }

    public function fanclub(): BelongsTo
    {
        return $this->belongsTo(Fanclub::class);
    }
}
