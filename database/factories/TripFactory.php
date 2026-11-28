<?php

namespace Database\Factories;

use App\Enums\AllocationMode;
use App\Enums\TripStatus;
use App\Enums\Venue;
use App\Models\Fanclub;
use App\Models\Trip;
use App\Models\TripCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Published away trip three weeks ahead, booking not yet open.
 * fanclub_id is explicit, so creating works without a fanclub context.
 *
 * @extends Factory<Trip>
 */
class TripFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $today = today();

        return [
            'fanclub_id' => Fanclub::factory(),
            'opponent' => 'SV '.fake()->city(),
            'venue' => Venue::Away,
            'match_date' => $today->copy()->addDays(21),
            'kickoff_time' => '15:30',
            'meeting_point' => 'Busbahnhof, Abfahrt 08:45 Uhr',
            'status' => TripStatus::Published,
            'allocation_mode' => AllocationMode::Quota,
            'bus_seats' => 64,
            'bus_price_cents' => 2500,
            'advance_booking_from' => $today->copy()->addDays(5)->setTime(18, 0),
            'advance_limit' => 1,
            'booking_from' => $today->copy()->addDays(7)->setTime(19, 0),
            'members_only_until' => $today->copy()->addDays(11)->setTime(19, 0),
            'booking_until' => $today->copy()->addDays(17)->setTime(23, 59),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => TripStatus::Draft]);
    }

    /**
     * Member phase is running (advance phase is over).
     */
    public function inMemberPhase(): static
    {
        return $this->state(fn () => [
            'advance_booking_from' => now()->subDays(3),
            'booking_from' => now()->subDay(),
            'members_only_until' => now()->addDays(3),
        ]);
    }

    /**
     * Ticket categories with explicit fanclub_id (works without fanclub context).
     *
     * @param  list<array{0: string, 1: int, 2: int}>  $categories  [name, quantity, price_cents]
     */
    public function withCategories(array $categories = [['Stehplatz', 30, 1800], ['Sitzplatz', 20, 4200], ['Sitzplatz ermäßigt', 10, 1400]]): static
    {
        return $this->afterCreating(function (Trip $trip) use ($categories): void {
            foreach ($categories as $position => [$name, $quantity, $price]) {
                TripCategory::factory()->create([
                    'fanclub_id' => $trip->fanclub_id,
                    'trip_id' => $trip->id,
                    'name' => $name,
                    'quantity' => $quantity,
                    'price_cents' => $price,
                    'position' => $position,
                ]);
            }
        });
    }
}
