<?php

namespace Database\Seeders;

use App\Enums\ActivityLevel;
use App\Enums\CheckInStatus;
use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Enums\Sex;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\IntakeResponse;
use App\Models\Photo;
use App\Models\Target;
use App\Services\NutritionFormula;
use App\Services\PhotoStorage;
use App\Support\Consent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Local demo data. Never run in production.
 *
 * Demo login: demo@example.test / password
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $coach = Coach::factory()->create([
            'name' => 'Demo Coach',
            'email' => 'demo@example.test',
            'business_name' => 'Demo Nutrition Coaching',
            'timezone' => 'Europe/London',
        ]);

        Client::factory(14)->for($coach)->create(['check_in_day' => fake()->numberBetween(0, 6)]);
        Client::factory(1)->for($coach)->create(['status' => ClientStatus::Paused]);
        Client::factory(3)->for($coach)->archived()->create();

        // Six weeks of history for three clients; the latest check-in waits in the inbox.
        $this->clientWithHistory($coach, 'Maya Patel', 72.0, -0.5, withPhotos: true);
        $this->clientWithHistory($coach, 'Tom Becker', 91.0, -0.8, withPhotos: false);
        $this->clientWithHistory($coach, 'Lena Okafor', 64.0, 0.0, withPhotos: false);

        // A new client who filled in the intake form; the coach still has to approve the targets.
        $this->clientWaitingForApproval($coach);

        // Nutrition logs and clients who need attention (Phase 3).
        $this->call(NutritionAttentionDemoSeeder::class);

        // A stalled client and saved messages (Phase 4).
        $this->call(TargetsDemoSeeder::class);

        // A second coach, so data isolation can be checked by hand too.
        $other = Coach::factory()->create([
            'name' => 'Other Coach',
            'email' => 'other@example.test',
        ]);
        Client::factory(5)->for($other)->create();
    }

    private function clientWithHistory(Coach $coach, string $name, float $startKg, float $weeklyChange, bool $withPhotos): void
    {
        $client = Client::factory()->for($coach)->create([
            'name' => $name,
            'email' => Str::slug($name).'@example.test',
            'goal' => $weeklyChange < 0 ? ClientGoal::LoseFat : ClientGoal::Maintain,
            'status' => ClientStatus::Active,
            'check_in_day' => now()->subDay()->dayOfWeek,
            'sex' => Sex::Female,
            'birth_date' => '1992-04-12',
            'height_cm' => 168,
            'activity_level' => ActivityLevel::Moderate,
            'consented_at' => now()->subWeeks(7),
            'start_date' => now()->subWeeks(7),
        ]);

        Target::forceCreate([
            'coach_id' => $coach->id, 'client_id' => $client->id,
            'calories' => 1900, 'protein_g' => 140, 'carbs_g' => 200, 'fat_g' => 60,
            'source' => 'intake', 'approved_at' => now()->subWeeks(7),
        ]);

        for ($week = 6; $week >= 0; $week--) {
            // The latest check-in was due yesterday, so all timestamps are in the past.
            $due = now()->subDay()->subWeeks($week)->startOfDay()->setTime(8, 0);
            $isLatest = $week === 0;
            // A plateau in the middle makes the chart more interesting.
            $kg = $startKg + $weeklyChange * (6 - $week) + ($week === 3 ? 0.4 : 0) + fake()->randomFloat(1, -0.2, 0.2);

            $checkIn = CheckIn::forceCreate([
                'coach_id' => $coach->id,
                'client_id' => $client->id,
                'due_date' => $due->toDateString(),
                'due_at' => $due,
                'status' => $isLatest ? CheckInStatus::Submitted : CheckInStatus::Reviewed,
                'weight_kg' => round($kg, 1),
                'measurements' => ['waist_cm' => round(80 + $weeklyChange * (6 - $week), 1)],
                'adherence' => fake()->numberBetween(6, 9),
                'notes' => $isLatest ? 'Hit protein every day. Struggled a bit at the weekend.' : 'Solid week.',
                'submitted_at' => $due->copy()->addHours(5),
                'reviewed_at' => $isLatest ? null : $due->copy()->addDay(),
                'coach_reply' => $isLatest ? null : 'Nice work, keep it up.',
            ]);

            if ($withPhotos && in_array($week, [6, 3, 0], true)) {
                foreach (['front', 'side', 'back'] as $i => $pose) {
                    $this->demoPhoto($checkIn, $pose, $week, $i);
                }
            }
        }
    }

    private function clientWaitingForApproval(Coach $coach): void
    {
        $client = Client::factory()->for($coach)->create([
            'name' => 'Sam Rivera',
            'email' => 'sam.rivera@example.test',
            'status' => ClientStatus::Onboarding,
            'goal' => ClientGoal::BuildMuscle,
            'sex' => Sex::Male,
            'birth_date' => '1998-09-30',
            'height_cm' => 178,
            'activity_level' => ActivityLevel::Active,
            'consented_at' => now()->subHours(3),
        ]);

        $suggestion = (new NutritionFormula)->suggest(
            NutritionFormula::settingsFor($coach), Sex::Male, 28, 178, 74, ActivityLevel::Active, ClientGoal::BuildMuscle,
        );

        IntakeResponse::forceCreate([
            'coach_id' => $coach->id,
            'client_id' => $client->id,
            'answers' => [
                'goal_details' => 'Put on 5 kg of muscle this year.',
                'target_weight_kg' => 79,
                'injuries' => 'Old shoulder injury, fine now.',
                'diet_style' => 'No restrictions',
                'allergies' => 'Peanuts',
                'meals_per_day' => 4,
            ],
            'weight_kg' => 74,
            'measurements' => ['waist_cm' => 80, 'chest_cm' => 98],
            'suggestion' => $suggestion,
            'consent_version' => Consent::VERSION,
            'consented_at' => now()->subHours(3),
            'created_at' => now()->subHours(3),
        ]);
    }

    /** A simple placeholder "photo": a figure outline on a tinted background. */
    private function demoPhoto(CheckIn $checkIn, string $pose, int $week, int $poseIndex): void
    {
        $w = 600;
        $h = 800;
        $image = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($image, 225 - $week * 6, 232 - $poseIndex * 10, 240);
        $fg = imagecolorallocate($image, 70, 90, 110);
        imagefill($image, 0, 0, $bg);

        $bodyWidth = 150 + $week * 8; // slimmer in later photos
        imagefilledellipse($image, $w / 2, 170, 110, 130, $fg);
        imagefilledrectangle($image, (int) ($w / 2 - $bodyWidth / 2), 250, (int) ($w / 2 + $bodyWidth / 2), 560, $fg);
        imagefilledrectangle($image, (int) ($w / 2 - 60), 560, (int) ($w / 2 - 15), 760, $fg);
        imagefilledrectangle($image, (int) ($w / 2 + 15), 560, (int) ($w / 2 + 60), 760, $fg);
        imagestring($image, 5, 20, 20, strtoupper($pose).'  '.$checkIn->due_date->format('j M'), $fg);

        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = (string) ob_get_clean();

        $path = PhotoStorage::clientDirectory($checkIn->coach_id, $checkIn->client_id).'/photos/'.Str::uuid().'.jpg';
        Storage::put($path, $jpeg);

        Photo::forceCreate([
            'coach_id' => $checkIn->coach_id,
            'client_id' => $checkIn->client_id,
            'check_in_id' => $checkIn->id,
            'pose' => $pose,
            'path' => $path,
            'size_bytes' => strlen($jpeg),
            'width' => $w,
            'height' => $h,
        ]);
    }
}
