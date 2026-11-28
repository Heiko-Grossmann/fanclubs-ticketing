<?php

namespace App\Models;

use App\Tenancy\BelongsToFanclub;
use Database\Factories\TripCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ticket category of a trip (e.g. Stehplatz) with quota and ticket price (without bus).
 */
#[Fillable(['fanclub_id', 'trip_id', 'name', 'quantity', 'price_cents', 'position'])]
class TripCategory extends Model
{
    use BelongsToFanclub;

    /** @use HasFactory<TripCategoryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'price_cents' => 'integer',
            'position' => 'integer',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /**
     * Price per ticket including the bus seat.
     */
    public function totalPriceCents(Trip $trip): int
    {
        return $this->price_cents + $trip->bus_price_cents;
    }
}
