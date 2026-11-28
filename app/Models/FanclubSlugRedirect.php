<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Former slug of a fanclub. Platform-level data (no tenant scope): only used to resolve old links.
 */
#[Fillable(['fanclub_id', 'slug'])]
class FanclubSlugRedirect extends Model
{
    public function fanclub(): BelongsTo
    {
        return $this->belongsTo(Fanclub::class);
    }
}
