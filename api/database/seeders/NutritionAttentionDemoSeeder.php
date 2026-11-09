<?php

namespace Database\Seeders;

use App\Enums\CheckInStatus;
use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\NutritionEntry;
use App\Models\Target;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Local demo data for Phase 3: nutrition logs and clients who need attention.
 * Only adds data, so it can be run on an existing local database:
 *
 *   docker compose exec api php artisan db:seed --class=NutritionAttentionDemoSeeder
 */
class NutritionAttentionDemoSeeder extends Seeder
{
    public function run(): void
    {
        $coach = Coach::where('email', 'demo@example.test')->first();
        if (! $coach) {
            return;
        }

        // Nutrition for every active client with a target: the last 13 days, a couple skipped.
        Client::withoutGlobalScopes()->where('coach_id', $coach->id)->where('status', ClientStatus::Active)
            ->whereHas('targets', fn ($q) => $q->withoutGlobalScopes())
            ->get()
            ->each(function (Client $client) use ($coach) {
                $target = Target::withoutGlobalScopes()->where('client_id', $client->id)->latest('approved_at')->first();
                foreach (range(0, 12) as $daysAgo) {
                    if (in_array($daysAgo, [3, 9], true)) {
                        continue; // not every day gets logged
                    }
                    $kcal = $target->calories + fake()->numberBetween(-250, 200);
                    NutritionEntry::withoutGlobalScopes()->updateOrCreate(
                        ['client_id' => $client->id, 'kind' => 'day', 'date' => now()->subDays($daysAgo)->toDateString()],
                        [
                            'coach_id' => $coach->id,
                            'calories' => $kcal,
                            'protein_g' => $target->protein_g + fake()->numberBetween(-20, 10),
                            'carbs_g' => (int) round($target->carbs_g * $kcal / $target->calories),
                            'fat_g' => $target->fat_g + fake()->numberBetween(-8, 8),
                        ],
                    );
                }
            });

        // Weight hasn't moved in 2 weeks, and the last check-in had low adherence.
        $this->clientWithWeights($coach, 'Nora Quinn', [78.4, 78.3, 78.3], adherence: [7, 6, 4]);

        // Last week's check-in was never answered.
        $missed = $this->clientWithWeights($coach, 'Omar Haddad', [92.0, 91.2], adherence: [8, 8], skipLatest: true);
        CheckIn::forceCreate([
            'coach_id' => $coach->id, 'client_id' => $missed->id,
            'due_date' => now()->subDays(4)->toDateString(), 'due_at' => now()->subDays(4)->setTime(8, 0),
            'status' => CheckInStatus::Pending,
        ]);
    }

    private function clientWithWeights(Coach $coach, string $name, array $weights, array $adherence, bool $skipLatest = false): Client
    {
        $client = Client::withoutGlobalScopes()->firstOrNew(['coach_id' => $coach->id, 'email' => Str::slug($name).'@example.test']);
        if ($client->exists) {
            return $client;
        }
        $client->forceFill([
            'name' => $name, 'goal' => ClientGoal::LoseFat, 'status' => ClientStatus::Active,
            'start_date' => now()->subWeeks(6), 'consented_at' => now()->subWeeks(6),
        ])->save();

        $count = count($weights);
        foreach ($weights as $i => $kg) {
            $weeksAgo = $count - $i + ($skipLatest ? 1 : 0);
            $due = now()->subWeeks($weeksAgo)->addDays(7)->subDays(1)->startOfDay()->setTime(8, 0);
            CheckIn::forceCreate([
                'coach_id' => $coach->id, 'client_id' => $client->id,
                'due_date' => $due->toDateString(), 'due_at' => $due,
                'status' => CheckInStatus::Submitted, 'weight_kg' => $kg, 'adherence' => $adherence[$i],
                'notes' => 'Busy week.', 'submitted_at' => $due->copy()->addHours(6),
            ]);
        }

        return $client;
    }
}
