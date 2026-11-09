<?php

namespace Tests\Feature;

use App\Enums\CheckInStatus;
use App\Mail\PlanUpdated;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\Suggestion;
use App\Models\Target;
use App\Services\SuggestionRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TargetsAndSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    private Coach $coach;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(now()->setDate(2026, 11, 11)->setTime(12, 0));
        $this->coach = Coach::factory()->create(['min_calories' => 1400, 'min_fat_g' => 45]);
        $this->client = Client::factory()->for($this->coach)->create(['status' => 'active', 'goal' => 'lose_fat']);
    }

    private function target(int $calories = 2000, int $daysAgo = 30, array $macros = []): Target
    {
        return Target::forceCreate([
            'coach_id' => $this->coach->id, 'client_id' => $this->client->id,
            'calories' => $calories, 'protein_g' => 150, 'carbs_g' => 200, 'fat_g' => 70, ...$macros,
            'source' => 'manual', 'approved_at' => now()->subDays($daysAgo),
        ]);
    }

    /** Check-ins two weeks apart with these weights (oldest first). */
    private function weighIns(array $weights, int $adherence = 8): CheckIn
    {
        $last = null;
        foreach (array_values($weights) as $i => $kg) {
            $date = now()->subWeeks(count($weights) - 1 - $i)->toDateString();
            $last = CheckIn::factory()->for($this->client)->create([
                'due_date' => $date, 'due_at' => "{$date} 08:00:00",
                'status' => CheckInStatus::Submitted, 'weight_kg' => $kg, 'adherence' => $adherence,
                'submitted_at' => "{$date} 18:00:00",
            ]);
        }

        return $last;
    }

    private function evaluate(): ?Suggestion
    {
        return app(SuggestionRules::class)->evaluate($this->client->fresh());
    }

    // --- Targets -------------------------------------------------------------

    public function test_coach_sets_targets_and_every_change_is_kept(): void
    {
        $this->target(2000);

        $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/targets", [
            'calories' => 1850, 'protein_g' => 150, 'carbs_g' => 170, 'fat_g' => 65, 'note' => 'Holiday over',
        ])->assertCreated()->assertJsonPath('data.source', 'manual');

        $this->actingAs($this->coach)->getJson("/api/clients/{$this->client->id}/targets")
            ->assertOk()
            ->assertJsonPath('data.current.calories', 1850)
            ->assertJsonCount(2, 'data.history')
            ->assertJsonPath('data.history.0.note', 'Holiday over')
            ->assertJsonPath('data.history.1.calories', 2000);

        Mail::assertQueued(PlanUpdated::class, fn ($m) => $m->hasTo($this->client->email) && str_contains($m->url, '/h/'));
    }

    public function test_coaches_can_set_any_numbers_by_hand_even_below_their_minimums(): void
    {
        $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/targets", [
            'calories' => 1100, 'protein_g' => 120, 'carbs_g' => 80, 'fat_g' => 30,
        ])->assertCreated()->assertJsonPath('data.calories', 1100);
    }

    // --- Rules -----------------------------------------------------------------

    public function test_no_suggestions_until_the_coach_sets_minimums(): void
    {
        $this->coach->update(['min_calories' => null]);
        $this->target();
        $this->weighIns([80.0, 80.0, 79.9]);

        $this->assertNull($this->evaluate());
    }

    public function test_fat_loss_stall_suggests_fewer_calories_from_carbs(): void
    {
        $this->target(2000);
        $this->weighIns([80.0, 80.0, 79.9]); // -0.1 kg in 2 weeks, adherence 8

        $s = $this->evaluate();

        $this->assertSame('fat_loss_stall', $s->rule);
        $this->assertSame(['calories' => 1850, 'protein_g' => 150, 'carbs_g' => 162, 'fat_g' => 70], $s->proposed);
        $this->assertSame(2000, $s->current['calories']);
        $this->assertFalse($s->hit_minimum);
        $this->assertEquals(-0.1, $s->reason['change_kg']);
    }

    public function test_no_cut_when_adherence_is_low(): void
    {
        $this->target();
        $this->weighIns([80.0, 80.0, 80.0], adherence: 5);

        $this->assertNull($this->evaluate());
    }

    public function test_losing_too_fast_suggests_more_calories(): void
    {
        $this->target(1800);
        $this->weighIns([80.0, 78.8, 77.6]); // 1.5% per week

        $s = $this->evaluate();

        $this->assertSame('fat_loss_fast', $s->rule);
        $this->assertSame(1900, $s->proposed['calories']);
        $this->assertSame(225, $s->proposed['carbs_g']); // +100 kcal = +25 g carbs
    }

    public function test_muscle_gain_rules(): void
    {
        $this->client->update(['goal' => 'build_muscle']);
        $this->target(2600);
        $this->weighIns([70.0, 70.0, 70.05]);
        $this->assertSame('gain_stall', $this->evaluate()->rule);

        CheckIn::withoutGlobalScopes()->delete();
        Suggestion::withoutGlobalScopes()->delete();
        $this->weighIns([70.0, 70.6, 71.2]); // ~0.86% per week
        $this->assertSame('gain_fast', $this->evaluate()->rule);
    }

    public function test_maintenance_clients_get_no_suggestions(): void
    {
        $this->client->update(['goal' => 'maintain']);
        $this->target();
        $this->weighIns([80.0, 82.0, 84.0]);

        $this->assertNull($this->evaluate());
    }

    public function test_suggestions_stop_at_the_minimum_calories(): void
    {
        $this->target(1480);
        $this->weighIns([80.0, 80.0, 80.0]);

        $s = $this->evaluate();

        $this->assertSame(1400, $s->proposed['calories']);
        $this->assertTrue($s->hit_minimum);
    }

    public function test_nothing_is_suggested_when_already_at_or_below_the_minimum(): void
    {
        $this->target(1350); // the coach set this by hand, below their minimum
        $this->weighIns([80.0, 80.0, 80.0]);

        $this->assertNull($this->evaluate());
    }

    public function test_fat_is_used_after_carbs_but_never_below_the_fat_minimum(): void
    {
        $this->coach->update(['min_calories' => 1000]);
        $this->target(1600, macros: ['carbs_g' => 10, 'fat_g' => 50]); // 40 kcal of carbs left
        $this->weighIns([80.0, 80.0, 80.0]);

        $s = $this->evaluate();

        $this->assertSame(0, $s->proposed['carbs_g']);
        $this->assertSame(45, $s->proposed['fat_g']);       // fat minimum
        $this->assertSame(150, $s->proposed['protein_g']);  // protein unchanged
        $this->assertTrue($s->hit_minimum);                  // couldn't take the full 150 kcal
        $this->assertSame(1515, $s->proposed['calories']);   // -40 carbs, -45 fat
    }

    public function test_no_suggestion_within_14_days_of_a_target_change(): void
    {
        $this->target(2000, daysAgo: 10);
        $this->weighIns([80.0, 80.0, 80.0]);

        $this->assertNull($this->evaluate());
    }

    public function test_needs_two_weeks_of_weigh_ins(): void
    {
        $this->target();
        $this->weighIns([80.0, 80.0]); // one week

        $this->assertNull($this->evaluate());
    }

    public function test_a_newer_suggestion_replaces_the_open_one(): void
    {
        $this->target();
        $this->weighIns([80.0, 80.0, 80.0]);
        $first = $this->evaluate();
        $second = $this->evaluate();

        $this->assertSame('superseded', $first->fresh()->status);
        $this->assertSame('pending', $second->fresh()->status);
    }

    public function test_coaches_can_switch_rules_off_and_change_amounts(): void
    {
        $this->coach->update(['suggestion_rules' => ['fat_loss_stall' => ['calories' => -200]]]);
        $this->target(2000);
        $this->weighIns([80.0, 80.0, 80.0]);
        $this->assertSame(1800, $this->evaluate()->proposed['calories']);

        Suggestion::withoutGlobalScopes()->delete();
        $this->coach->update(['suggestion_rules' => ['fat_loss_stall' => ['enabled' => false]]]);
        $this->assertNull($this->evaluate());
    }

    public function test_a_submitted_check_in_triggers_the_rules(): void
    {
        $this->target(2000);
        $this->weighIns([80.0, 80.0, 80.0]);
        // Replace this week's with an open check-in the client is about to fill in.
        CheckIn::withoutGlobalScopes()->whereDate('due_date', now()->toDateString())->delete();
        $checkIn = CheckIn::factory()->for($this->client)->create(['due_date' => now()->toDateString(), 'due_at' => now()]);
        $url = app(\App\Services\ClientLinks::class)->home($this->client);
        $token = substr($url, strrpos($url, '/') + 1);

        $this->postJson("/api/public/links/{$token}/check-in", ['weight_kg' => 79.95, 'adherence' => 8])->assertCreated();

        $s = Suggestion::withoutGlobalScopes()->sole();
        $this->assertSame($checkIn->id, $s->check_in_id);
    }

    // --- Approve / dismiss -------------------------------------------------------

    public function test_approving_a_suggestion_creates_the_new_target_and_tells_the_client(): void
    {
        $this->target(2000);
        $this->weighIns([80.0, 80.0, 80.0]);
        $s = $this->evaluate();

        $this->actingAs($this->coach)->postJson("/api/suggestions/{$s->id}/approve")
            ->assertCreated()
            ->assertJsonPath('data.calories', 1850)
            ->assertJsonPath('data.source', 'suggestion');

        $this->assertSame('approved', $s->fresh()->status);
        $this->assertSame($s->id, Target::withoutGlobalScopes()->latest('id')->first()->suggestion_id);
        Mail::assertQueued(PlanUpdated::class);
    }

    public function test_the_coach_can_change_the_numbers_when_approving(): void
    {
        $this->target(2000);
        $this->weighIns([80.0, 80.0, 80.0]);
        $s = $this->evaluate();

        $this->actingAs($this->coach)->postJson("/api/suggestions/{$s->id}/approve", [
            'calories' => 1900, 'protein_g' => 155, 'carbs_g' => 180, 'fat_g' => 68, 'note' => 'Smaller step',
        ])->assertCreated()->assertJsonPath('data.calories', 1900)->assertJsonPath('data.note', 'Smaller step');
    }

    public function test_dismissing_leaves_targets_alone(): void
    {
        $this->target(2000);
        $this->weighIns([80.0, 80.0, 80.0]);
        $s = $this->evaluate();

        $this->actingAs($this->coach)->postJson("/api/suggestions/{$s->id}/dismiss")->assertOk()->assertJsonPath('data.status', 'dismissed');
        $this->actingAs($this->coach)->postJson("/api/suggestions/{$s->id}/approve")->assertStatus(409);

        $this->assertSame(1, Target::withoutGlobalScopes()->count());
        Mail::assertNotQueued(PlanUpdated::class);
    }

    public function test_a_manual_change_replaces_an_open_suggestion(): void
    {
        $this->target(2000);
        $this->weighIns([80.0, 80.0, 80.0]);
        $s = $this->evaluate();

        $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/targets", [
            'calories' => 1900, 'protein_g' => 150, 'carbs_g' => 190, 'fat_g' => 65,
        ])->assertCreated();

        $this->assertSame('superseded', $s->fresh()->status);
    }

    public function test_open_suggestions_show_on_the_home_screen(): void
    {
        $this->target(2000);
        $this->weighIns([80.0, 80.0, 80.0]);
        $this->evaluate();

        $row = collect($this->actingAs($this->coach)->getJson('/api/attention')->json('data'))->firstWhere('client.id', $this->client->id);
        $flag = collect($row['flags'])->firstWhere('reason', 'target_suggestion');
        $this->assertSame(1850, $flag['detail']['to_calories']);
    }

    public function test_minimums_and_rules_are_saved_with_coaching_settings(): void
    {
        $settings = $this->actingAs($this->coach)->getJson('/api/settings/coaching')
            ->assertJsonPath('data.min_calories', 1400)
            ->assertJsonPath('data.suggestion_rules.fat_loss_stall.calories', -150)
            ->json('data');

        $settings['min_calories'] = 1300;
        $settings['suggestion_rules']['gain_stall']['enabled'] = false;
        $this->actingAs($this->coach)->putJson('/api/settings/coaching', $settings)
            ->assertOk()
            ->assertJsonPath('data.min_calories', 1300)
            ->assertJsonPath('data.suggestion_rules.gain_stall.enabled', false);
    }

    public function test_setting_minimums_checks_existing_clients_straight_away(): void
    {
        $this->coach->update(['min_calories' => null, 'min_fat_g' => null]);
        $this->target(2000);
        $this->weighIns([80.0, 80.0, 80.0]);
        $settings = $this->actingAs($this->coach)->getJson('/api/settings/coaching')->json('data');

        $this->actingAs($this->coach)->putJson('/api/settings/coaching', [...$settings, 'min_calories' => 1400, 'min_fat_g' => 45])
            ->assertOk();

        $this->assertSame('pending', Suggestion::withoutGlobalScopes()->sole()->status);
    }
}
