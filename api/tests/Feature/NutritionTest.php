<?php

namespace Tests\Feature;

use App\Enums\LinkPurpose;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\NutritionEntry;
use App\Models\Target;
use App\Services\ClientLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Clients log calories and macros on their personal page; coaches see averages. 2026-11-11 is a Wednesday. */
class NutritionTest extends TestCase
{
    use RefreshDatabase;

    private Coach $coach;

    private Client $client;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 11)->setTime(12, 0));
        $this->coach = Coach::factory()->create(['timezone' => 'UTC']);
        $this->client = Client::factory()->for($this->coach)->create(['status' => 'active', 'goal' => 'lose_fat']);
        $url = app(ClientLinks::class)->home($this->client);
        $this->token = substr($url, strrpos($url, '/') + 1);
    }

    private function log(array $body)
    {
        return $this->postJson("/api/public/links/{$this->token}/nutrition", $body);
    }

    private function approveTarget(int $calories = 2000): void
    {
        Target::forceCreate([
            'coach_id' => $this->coach->id, 'client_id' => $this->client->id,
            'calories' => $calories, 'protein_g' => 150, 'carbs_g' => 200, 'fat_g' => 65,
            'source' => 'intake', 'note' => 'Private coach note', 'approved_at' => now()->subWeek(),
        ]);
    }

    public function test_the_page_shows_this_weeks_days_monday_to_sunday(): void
    {
        $this->getJson("/api/public/links/{$this->token}")
            ->assertOk()
            ->assertJsonPath('data.nutrition.week_start', '2026-11-09')
            ->assertJsonCount(7, 'data.nutrition.days')
            ->assertJsonPath('data.nutrition.days.2.date', '2026-11-11')
            ->assertJsonPath('data.nutrition.days.2.editable', true)
            ->assertJsonPath('data.nutrition.days.3.editable', false) // tomorrow
            ->assertJsonPath('data.nutrition.average', null);
    }

    public function test_client_logs_and_corrects_days_and_sees_the_average(): void
    {
        $this->log(['kind' => 'day', 'date' => '2026-11-09', 'calories' => 1800, 'protein_g' => 140])->assertCreated();
        $this->log(['kind' => 'day', 'date' => '2026-11-10', 'calories' => 2100, 'protein_g' => 160, 'fat_g' => 70])->assertCreated();
        // Correcting Monday replaces it.
        $this->log(['kind' => 'day', 'date' => '2026-11-09', 'calories' => 1900, 'protein_g' => 150])
            ->assertCreated()
            ->assertJsonPath('data.days_logged', 2)
            ->assertJsonPath('data.days.0.calories', 1900)
            ->assertJsonPath('data.average.calories', 2000)   // (1900 + 2100) / 2
            ->assertJsonPath('data.average.protein_g', 155)
            ->assertJsonPath('data.average.fat_g', 70)        // only the day that has it
            ->assertJsonPath('data.average.carbs_g', null);

        $this->assertSame(2, NutritionEntry::withoutGlobalScopes()->count());
    }

    public function test_a_weekly_average_is_used_for_the_week(): void
    {
        $this->log(['kind' => 'day', 'date' => '2026-11-09', 'calories' => 1500])->assertCreated();
        $this->log(['kind' => 'week', 'date' => '2026-11-11', 'calories' => 1950, 'protein_g' => 145])
            ->assertCreated()
            ->assertJsonPath('data.mode', 'week')
            ->assertJsonPath('data.weekly.calories', 1950)
            ->assertJsonPath('data.average.calories', 1950);

        $this->assertDatabaseHas('nutrition_entries', ['kind' => 'week', 'calories' => 1950]);
        $this->assertSame('2026-11-09', NutritionEntry::withoutGlobalScopes()->where('kind', 'week')->sole()->date->toDateString());

        // Removing the weekly average goes back to the days.
        $this->deleteJson("/api/public/links/{$this->token}/nutrition", ['kind' => 'week', 'date' => '2026-11-09'])
            ->assertOk()
            ->assertJsonPath('data.mode', 'day')
            ->assertJsonPath('data.average.calories', 1500);
    }

    public function test_only_the_last_14_days_can_be_logged_and_not_the_future(): void
    {
        $this->log(['kind' => 'day', 'date' => '2026-10-29', 'calories' => 2000])->assertCreated(); // 13 days ago
        $this->log(['kind' => 'day', 'date' => '2026-10-28', 'calories' => 2000])
            ->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->log(['kind' => 'day', 'date' => '2026-11-12', 'calories' => 2000])
            ->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_today_follows_the_clients_time_zone(): void
    {
        $this->client->update(['timezone' => 'Pacific/Auckland']); // already Thursday the 12th there
        $this->log(['kind' => 'day', 'date' => '2026-11-12', 'calories' => 2000])->assertCreated();
    }

    public function test_values_are_validated(): void
    {
        $this->log(['kind' => 'day', 'date' => '2026-11-10', 'calories' => 50, 'protein_g' => -5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['calories', 'protein_g'])
            ->assertJsonPath('errors.calories.0', 'Calories should be between 300 and 10,000.');
        $this->log(['kind' => 'month', 'date' => '2026-11-10', 'calories' => 2000])
            ->assertUnprocessable()->assertJsonValidationErrors('kind');
    }

    public function test_previous_weeks_can_be_opened(): void
    {
        $this->log(['kind' => 'day', 'date' => '2026-11-03', 'calories' => 2200])->assertCreated();

        $this->getJson("/api/public/links/{$this->token}/nutrition?week=2026-11-02")
            ->assertOk()
            ->assertJsonPath('data.week_start', '2026-11-02')
            ->assertJsonPath('data.days.1.calories', 2200);
    }

    public function test_only_personal_page_links_can_log(): void
    {
        $checkIn = CheckIn::factory()->for($this->client)->create();
        $url = app(ClientLinks::class)->create($this->client, LinkPurpose::CheckIn, now()->addWeek(), $checkIn);
        $old = substr($url, strrpos($url, '/') + 1);

        $this->postJson("/api/public/links/{$old}/nutrition", ['kind' => 'day', 'date' => '2026-11-10', 'calories' => 2000])
            ->assertNotFound();
    }

    public function test_my_plan_shows_the_goal_and_approved_targets_without_coach_notes(): void
    {
        $this->getJson("/api/public/links/{$this->token}")
            ->assertJsonPath('data.plan.goal', 'lose_fat')
            ->assertJsonPath('data.plan.target', null);

        $this->approveTarget(1900);

        $this->getJson("/api/public/links/{$this->token}")
            ->assertJsonPath('data.plan.target.calories', 1900)
            ->assertJsonPath('data.plan.target.protein_g', 150)
            ->assertJsonMissingPath('data.plan.target.note')
            ->assertDontSee('Private coach note');
    }

    public function test_coach_sees_recent_weeks_daily_values_and_the_target(): void
    {
        $this->approveTarget(2000);
        $this->log(['kind' => 'day', 'date' => '2026-11-09', 'calories' => 1800])->assertCreated();
        $this->log(['kind' => 'day', 'date' => '2026-11-03', 'calories' => 2200])->assertCreated();
        $this->log(['kind' => 'week', 'date' => '2026-10-26', 'calories' => 2050])->assertCreated();

        $this->actingAs($this->coach)->getJson("/api/clients/{$this->client->id}/nutrition")
            ->assertOk()
            ->assertJsonCount(4, 'data.weeks')
            ->assertJsonPath('data.weeks.0.week_start', '2026-11-09')
            ->assertJsonPath('data.weeks.0.average.calories', 1800)
            ->assertJsonPath('data.weeks.1.average.calories', 2200)
            ->assertJsonPath('data.weeks.2.mode', 'week')
            ->assertJsonPath('data.weeks.2.average.calories', 2050)
            ->assertJsonPath('data.weeks.3.average', null)
            ->assertJsonCount(2, 'data.daily')
            ->assertJsonPath('data.target.calories', 2000);
    }

    public function test_the_check_in_review_shows_the_7_days_up_to_the_check_in(): void
    {
        $checkIn = CheckIn::factory()->for($this->client)->submitted()->create(['due_date' => '2026-11-11', 'due_at' => now()]);
        foreach (['2026-11-04' => 3000, '2026-11-05' => 1800, '2026-11-10' => 2000, '2026-11-11' => 2200] as $date => $kcal) {
            $this->log(['kind' => 'day', 'date' => $date, 'calories' => $kcal])->assertCreated();
        }

        $this->actingAs($this->coach)->getJson("/api/check-ins/{$checkIn->id}")
            ->assertOk()
            ->assertJsonPath('nutrition.days_logged', 3)          // 5th to 11th; the 4th is outside
            ->assertJsonPath('nutrition.calories', 2000);         // (1800 + 2000 + 2200) / 3
    }
}
