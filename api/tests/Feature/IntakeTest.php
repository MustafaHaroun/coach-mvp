<?php

namespace Tests\Feature;

use App\Enums\ActivityLevel;
use App\Enums\ClientGoal;
use App\Enums\LinkPurpose;
use App\Enums\Sex;
use App\Models\Client;
use App\Models\IntakeResponse;
use App\Services\ClientLinks;
use App\Services\NutritionFormula;
use App\Support\Consent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IntakeTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 8));
        $this->client = Client::factory()->create(['status' => 'onboarding', 'goal' => 'maintain']);
        $url = app(ClientLinks::class)->create($this->client, LinkPurpose::Intake, now()->addDays(14));
        $this->token = substr($url, strrpos($url, '/') + 1);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'birth_date' => '1996-01-01', // 30 years old
            'sex' => 'male',
            'height_cm' => 180,
            'weight_kg' => 80,
            'activity_level' => 'moderate',
            'goal' => 'lose_fat',
            'measurements' => ['waist_cm' => 88],
            'answers' => [
                'goal_details' => 'Lose 6 kg before summer',
                'medical_conditions' => 'Asthma',
                'meals_per_day' => 3,
            ],
            'consent' => true,
            'consent_version' => Consent::VERSION,
        ], $overrides);
    }

    public function test_the_formula_matches_a_hand_calculation(): void
    {
        $result = (new NutritionFormula)->suggest(
            NutritionFormula::DEFAULTS, Sex::Male, 30, 180, 80, ActivityLevel::Moderate, ClientGoal::LoseFat,
        );

        // BMR = 800 + 1125 - 150 + 5 = 1780; x1.55 = 2759; -20% = 2207.2 -> 2210
        $this->assertSame(1780, $result['bmr']);
        $this->assertSame(2759, $result['maintenance']);
        $this->assertSame(2210, $result['calories']);
        $this->assertSame(160, $result['protein_g']);           // 2.0 g x 80 kg
        $this->assertSame(61, $result['fat_g']);                // 25% of 2210 / 9
        $this->assertSame(255, $result['carbs_g']);             // (2210 - 640 - 549) / 4
    }

    public function test_coach_formula_settings_override_the_defaults(): void
    {
        $this->client->coach->update(['formula_settings' => ['protein_g_per_kg' => 2.5]]);

        $settings = NutritionFormula::settingsFor($this->client->coach->fresh());

        $this->assertSame(2.5, $settings['protein_g_per_kg']);
        $this->assertSame(25, $settings['fat_percent']); // untouched default
    }

    public function test_the_other_sex_option_uses_the_average_equation(): void
    {
        $female = (new NutritionFormula)->suggest(NutritionFormula::DEFAULTS, Sex::Female, 30, 170, 70, ActivityLevel::Sedentary, ClientGoal::Maintain);
        $male = (new NutritionFormula)->suggest(NutritionFormula::DEFAULTS, Sex::Male, 30, 170, 70, ActivityLevel::Sedentary, ClientGoal::Maintain);
        $other = (new NutritionFormula)->suggest(NutritionFormula::DEFAULTS, Sex::Other, 30, 170, 70, ActivityLevel::Sedentary, ClientGoal::Maintain);

        $this->assertSame((int) round(($female['bmr'] + $male['bmr']) / 2), $other['bmr']);
    }

    public function test_client_can_submit_the_intake(): void
    {
        $this->postJson("/api/public/links/{$this->token}/intake", $this->payload())
            ->assertCreated()
            ->assertJsonMissingPath('suggestion')
            ->assertJsonMissingPath('data');

        $client = $this->client->fresh();
        $this->assertSame(Sex::Male, $client->sex);
        $this->assertSame(ClientGoal::LoseFat, $client->goal);
        $this->assertEquals(180.0, $client->height_cm);
        $this->assertNotNull($client->consented_at);
        $this->assertSame('onboarding', $client->status->value); // not active until the coach approves

        $intake = IntakeResponse::withoutGlobalScopes()->sole();
        $this->assertSame($client->coach_id, $intake->coach_id);
        $this->assertSame(2210, $intake->suggestion['calories']);
        $this->assertSame('Asthma', $intake->answers['medical_conditions']);
        $this->assertSame(Consent::VERSION, $intake->consent_version);

        // Health answers are encrypted at rest.
        $raw = DB::table('intake_responses')->value('answers');
        $this->assertStringNotContainsString('Asthma', $raw);
    }

    public function test_the_intake_link_stops_working_after_submitting(): void
    {
        $this->postJson("/api/public/links/{$this->token}/intake", $this->payload())->assertCreated();

        $this->getJson("/api/public/links/{$this->token}")->assertNotFound();
        $this->postJson("/api/public/links/{$this->token}/intake", $this->payload())->assertNotFound();
    }

    public function test_consent_is_required_and_must_match_the_current_text(): void
    {
        $this->postJson("/api/public/links/{$this->token}/intake", $this->payload(['consent' => false]))
            ->assertUnprocessable()->assertJsonValidationErrors('consent');

        $this->postJson("/api/public/links/{$this->token}/intake", $this->payload(['consent_version' => 'old']))
            ->assertUnprocessable()->assertJsonValidationErrors('consent_version');

        $this->assertSame(0, IntakeResponse::withoutGlobalScopes()->count());
    }

    public function test_the_link_page_shows_the_consent_text(): void
    {
        $this->getJson("/api/public/links/{$this->token}")
            ->assertOk()
            ->assertJsonPath('data.intake.consent.version', Consent::VERSION)
            ->assertJsonCount(count(Consent::paragraphs($this->client->coach)), 'data.intake.consent.paragraphs');
    }

    public function test_implausible_values_are_rejected(): void
    {
        $this->postJson("/api/public/links/{$this->token}/intake", $this->payload([
            'height_cm' => 20,
            'weight_kg' => 900,
            'birth_date' => now()->subYears(5)->toDateString(),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['height_cm', 'weight_kg', 'birth_date']);
    }

    public function test_coach_reviews_and_approves_the_suggestion_with_changes(): void
    {
        $this->postJson("/api/public/links/{$this->token}/intake", $this->payload())->assertCreated();
        $intake = IntakeResponse::withoutGlobalScopes()->sole();

        $this->actingAs($this->client->coach)
            ->getJson("/api/clients/{$this->client->id}/intake")
            ->assertOk()
            ->assertJsonPath('data.intake.suggestion.calories', 2210)
            ->assertJsonPath('data.intake.answers.goal_details', 'Lose 6 kg before summer')
            ->assertJsonPath('data.current_target', null);

        $this->actingAs($this->client->coach)
            ->postJson("/api/clients/{$this->client->id}/intake/{$intake->id}/approve", [
                'calories' => 2300, 'protein_g' => 170, 'carbs_g' => 260, 'fat_g' => 65, 'note' => 'Bumped a bit',
            ])
            ->assertCreated()
            ->assertJsonPath('data.calories', 2300)
            ->assertJsonPath('data.source', 'intake');

        $this->assertSame('active', $this->client->fresh()->status->value);
        $this->actingAs($this->client->coach)
            ->getJson("/api/clients/{$this->client->id}/intake")
            ->assertJsonPath('data.current_target.calories', 2300);

        // Approving twice is refused.
        $this->actingAs($this->client->coach)
            ->postJson("/api/clients/{$this->client->id}/intake/{$intake->id}/approve", [
                'calories' => 1, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1,
            ])->assertStatus(409);
    }

    public function test_coach_can_update_coaching_settings(): void
    {
        $settings = NutritionFormula::DEFAULTS;
        $settings['protein_g_per_kg'] = 2.2;

        $this->actingAs($this->client->coach)->putJson('/api/settings/coaching', [
            'reminder_offsets_hours' => [72, 24, 48],
            'formula' => $settings,
        ])->assertOk()
            ->assertJsonPath('data.reminder_offsets_hours', [24, 48, 72])
            ->assertJsonPath('data.formula.protein_g_per_kg', 2.2);

        $this->actingAs($this->client->coach)->putJson('/api/settings/coaching', [
            'reminder_offsets_hours' => [0, 500],
            'formula' => ['protein_g_per_kg' => 99],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'reminder_offsets_hours.0', 'reminder_offsets_hours.1', 'formula.protein_g_per_kg', 'formula.activity_factors',
        ]);
    }
}
