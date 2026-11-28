<?php

namespace Database\Factories;

use App\Enums\FanclubStatus;
use App\Models\Fanclub;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Fanclub>
 */
class FanclubFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Fanclub '.fake()->unique()->city();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(10, 99999),
            'status' => FanclubStatus::Active,
            'approved_at' => now(),
        ];
    }

    public function requested(): static
    {
        return $this->state(fn () => [
            'status' => FanclubStatus::Requested,
            'approved_at' => null,
            'contact_first_name' => fake()->firstName(),
            'contact_last_name' => fake()->lastName(),
            'contact_email' => fake()->unique()->safeEmail(),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => FanclubStatus::Suspended]);
    }
}
