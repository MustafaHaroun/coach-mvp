<?php

namespace Database\Seeders;

use App\Enums\CheckInStatus;
use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\MessageTemplate;
use App\Models\Target;
use App\Services\SuggestionRules;
use Illuminate\Database\Seeder;

/**
 * Local demo data for Phase 4: a client whose weight has stalled (so a rule
 * suggests a change once minimums are set) and a few saved messages.
 * Only adds data:
 *
 *   docker compose exec api php artisan db:seed --class=TargetsDemoSeeder
 */
class TargetsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $coach = Coach::where('email', 'demo@example.test')->first();
        if (! $coach) {
            return;
        }

        $client = Client::withoutGlobalScopes()->firstOrNew(['coach_id' => $coach->id, 'email' => 'priya-shah@example.test']);
        if (! $client->exists) {
            $client->forceFill([
                'name' => 'Priya Shah', 'goal' => ClientGoal::LoseFat, 'status' => ClientStatus::Active,
                'start_date' => now()->subWeeks(8), 'consented_at' => now()->subWeeks(8),
            ])->save();

            Target::forceCreate([
                'coach_id' => $coach->id, 'client_id' => $client->id,
                'calories' => 1800, 'protein_g' => 130, 'carbs_g' => 190, 'fat_g' => 58,
                'source' => 'intake', 'approved_at' => now()->subWeeks(6),
            ]);

            foreach ([[2, 65.0], [1, 64.9], [0, 64.9]] as [$weeksAgo, $kg]) {
                $due = now()->subDay()->subWeeks($weeksAgo)->startOfDay()->setTime(8, 0);
                CheckIn::forceCreate([
                    'coach_id' => $coach->id, 'client_id' => $client->id,
                    'due_date' => $due->toDateString(), 'due_at' => $due,
                    'status' => CheckInStatus::Reviewed, 'weight_kg' => $kg, 'adherence' => 8,
                    'submitted_at' => $due->copy()->addHours(5), 'reviewed_at' => $due->copy()->addDay(),
                ]);
            }
        }

        foreach ([
            'Great week' => "Brilliant week, {first_name}! You hit your targets and the trend is heading the right way. Same plan next week.",
            'Tough week' => "Thanks for being honest, {first_name}. One tough week doesn't undo your progress. Let's pick one small thing to focus on this week.",
            'Log your weekend' => "Hi {first_name}, quick reminder to log your weekend meals on your page. It helps me spot what's working. – {coach_name}",
        ] as $name => $body) {
            MessageTemplate::withoutGlobalScopes()->firstOrCreate(['coach_id' => $coach->id, 'name' => $name], ['body' => $body]);
        }

        // Suggestions only appear once the coach has set minimums.
        app(SuggestionRules::class)->evaluate($client->fresh());
    }
}
