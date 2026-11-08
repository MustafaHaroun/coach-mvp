<?php

namespace Database\Factories;

use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Models\Client;
use App\Models\Coach;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'coach_id' => Coach::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->optional()->phoneNumber(),
            'goal' => fake()->randomElement(ClientGoal::cases()),
            'start_date' => fake()->dateTimeBetween('-6 months', 'now'),
            'status' => ClientStatus::Active,
            'notes' => fake()->optional()->sentence(),
        ];
    }

    public function archived(): static
    {
        return $this->state(fn () => ['archived_at' => now()->subDays(3)]);
    }
}
