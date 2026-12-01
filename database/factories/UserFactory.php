<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'is_platform_admin' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function platformAdmin(): static
    {
        return $this->state(fn () => ['is_platform_admin' => true]);
    }

    public function platformSupport(): static
    {
        return $this->state(fn () => ['is_platform_support' => true]);
    }

    public function withTwoFactor(?string $secret = null): static
    {
        return $this->afterMaking(function (User $user) use ($secret): void {
            $user->forceFill([
                'two_factor_secret' => $secret ?? (new Google2FA)->generateSecretKey(32),
                'two_factor_confirmed_at' => now(),
            ]);
        });
    }
}
