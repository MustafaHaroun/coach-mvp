<?php

namespace Database\Factories;

use App\Enums\CheckInStatus;
use App\Models\CheckIn;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CheckIn>
 */
class CheckInFactory extends Factory
{
    public function definition(): array
    {
        $due = now()->subDays(fake()->numberBetween(0, 6))->startOfDay()->setTime(8, 0);

        return [
            'client_id' => Client::factory(),
            'coach_id' => fn (array $attributes) => Client::withoutGlobalScopes()->find($attributes['client_id'])->coach_id,
            'due_date' => $due->toDateString(),
            'due_at' => $due,
            'status' => CheckInStatus::Pending,
        ];
    }

    public function submitted(float $weightKg = 80.0, int $adherence = 8): static
    {
        return $this->state(fn () => [
            'status' => CheckInStatus::Submitted,
            'weight_kg' => $weightKg,
            'adherence' => $adherence,
            'measurements' => ['waist_cm' => 85],
            'notes' => 'Good week overall.',
            'submitted_at' => now(),
        ]);
    }
}
