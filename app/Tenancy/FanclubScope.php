<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restricts every query on a tenant model to the current fanclub.
 * Without a fanclub context the query fails instead of returning all rows.
 */
class FanclubScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $fanclubId = app(CurrentFanclub::class)->id();

        if ($fanclubId === null) {
            throw new MissingFanclubContext(sprintf(
                'Query on %s without fanclub context. Use runAs() or acrossFanclubs() explicitly.',
                $model::class,
            ));
        }

        $builder->where($model->qualifyColumn('fanclub_id'), $fanclubId);
    }
}
