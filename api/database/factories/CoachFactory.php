<?php

namespace Database\Factories;

use App\Models\Coach;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Coach>
 */
class CoachFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= 'password',
            'business_name' => fake()->company().' Nutrition',
            'timezone' => 'UTC',
            'unit_system' => 'metric',
            'remember_token' => Str::random(10),
            // A long trial, so tests of other features (some travel weeks ahead) never hit
            // read-only mode. Billing tests set their own dates.
            'trial_ends_at' => now()->addYear(),
        ];
    }
}
