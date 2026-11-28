<?php

namespace Database\Factories;

use App\Models\Trip;
use App\Models\TripCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Prefer TripFactory::withCategories(). When used directly, pass trip_id and fanclub_id.
 *
 * @extends Factory<TripCategory>
 */
class TripCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'trip_id' => Trip::factory(),
            'fanclub_id' => fn (array $attributes) => Trip::acrossFanclubs()->findOrFail($attributes['trip_id'])->fanclub_id,
            'name' => 'Kategorie '.Str::random(8),
            'quantity' => 20,
            'price_cents' => 2000,
            'position' => 0,
        ];
    }
}
