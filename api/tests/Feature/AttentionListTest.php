<?php

namespace Tests\Feature;

use App\Enums\CheckInStatus;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The coach's home screen: missed check-ins, stalled weight, low adherence. */
class AttentionListTest extends TestCase
{
    use RefreshDatabase;

    private Coach $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 11)->setTime(12, 0));
        $this->coach = Coach::factory()->create();
    }

    private function client(array $attributes = []): Client
    {
        return Client::factory()->for($this->coach)->create(['status' => 'active', 'goal' => 'lose_fat', ...$attributes]);
    }

    private function checkIn(Client $client, string $date, array $attributes = []): CheckIn
    {
        return CheckIn::factory()->for($client)->create([
            'due_date' => $date,
            'due_at' => "{$date} 08:00:00",
            ...$attributes,
        ]);
    }

    private function submitted(Client $client, string $date, float $kg, int $adherence = 8): CheckIn
    {
        return $this->checkIn($client, $date, [
            'status' => CheckInStatus::Submitted, 'weight_kg' => $kg, 'adherence' => $adherence,
            'submitted_at' => "{$date} 18:00:00",
        ]);
    }

    private function list()
    {
        return $this->actingAs($this->coach)->getJson('/api/attention')->assertOk();
    }

    private function reasons(string $name): array
    {
        $row = collect($this->list()->json('data'))->firstWhere('client.name', $name);

        return $row ? array_column($row['flags'], 'reason') : [];
    }

    public function test_a_check_in_unanswered_for_48_hours_is_flagged(): void
    {
        $client = $this->client(['name' => 'Ava']);
        $this->checkIn($client, '2026-11-10'); // pending, 28h old
        $this->assertSame([], $this->reasons('Ava'));

        $this->travel(21)->hours(); // 49h after it was sent
        $this->assertSame(['missed_check_in'], $this->reasons('Ava'));
        $this->list()->assertJsonPath('data.0.flags.0.can_resend', true);
    }

    public function test_a_check_in_that_was_missed_is_flagged(): void
    {
        $client = $this->client(['name' => 'Ben']);
        $this->checkIn($client, '2026-11-02', ['status' => CheckInStatus::Missed]);

        $this->assertSame(['missed_check_in'], $this->reasons('Ben'));
    }

    public function test_the_missed_threshold_is_configurable(): void
    {
        $this->coach->update(['attention_settings' => ['missed_check_in_hours' => 24]]);
        $client = $this->client(['name' => 'Cleo']);
        $this->checkIn($client, '2026-11-10'); // 28h old

        $this->assertSame(['missed_check_in'], $this->reasons('Cleo'));
    }

    public function test_weight_that_has_not_moved_for_two_weeks_is_flagged_for_fat_loss(): void
    {
        $stalled = $this->client(['name' => 'Dan']);
        $this->submitted($stalled, '2026-10-28', 80.0);
        $this->submitted($stalled, '2026-11-04', 79.9);
        $this->submitted($stalled, '2026-11-11', 79.8); // -0.2 kg in 2 weeks

        $moving = $this->client(['name' => 'Eve']);
        $this->submitted($moving, '2026-10-28', 80.0);
        $this->submitted($moving, '2026-11-11', 79.0);

        $this->assertSame(['weight_stalled'], $this->reasons('Dan'));
        $this->assertSame([], $this->reasons('Eve'));
        $row = collect($this->list()->json('data'))->firstWhere('client.name', 'Dan');
        $this->assertSame(80, (int) $row['flags'][0]['detail']['from_kg']);
    }

    public function test_weight_going_the_wrong_way_counts_as_stalled(): void
    {
        $gaining = $this->client(['name' => 'Finn', 'goal' => 'lose_fat']);
        $this->submitted($gaining, '2026-10-28', 80.0);
        $this->submitted($gaining, '2026-11-11', 81.0);

        $losing = $this->client(['name' => 'Gia', 'goal' => 'build_muscle']);
        $this->submitted($losing, '2026-10-28', 70.0);
        $this->submitted($losing, '2026-11-11', 69.5);

        $this->assertSame(['weight_stalled'], $this->reasons('Finn'));
        $this->assertSame(['weight_stalled'], $this->reasons('Gia'));
    }

    public function test_maintenance_clients_and_short_histories_are_not_flagged_for_weight(): void
    {
        $maintain = $this->client(['name' => 'Hal', 'goal' => 'maintain']);
        $this->submitted($maintain, '2026-10-28', 70.0);
        $this->submitted($maintain, '2026-11-11', 70.0);

        $newClient = $this->client(['name' => 'Ivy']);
        $this->submitted($newClient, '2026-11-04', 70.0);
        $this->submitted($newClient, '2026-11-11', 70.0); // only one week of data

        $this->assertSame([], $this->reasons('Hal'));
        $this->assertSame([], $this->reasons('Ivy'));
    }

    public function test_low_adherence_on_the_latest_check_in_is_flagged(): void
    {
        $low = $this->client(['name' => 'Jay', 'goal' => 'maintain']);
        $this->submitted($low, '2026-11-04', 70, adherence: 9);
        $this->submitted($low, '2026-11-11', 70, adherence: 5);

        $recovered = $this->client(['name' => 'Kim', 'goal' => 'maintain']);
        $this->submitted($recovered, '2026-11-04', 70, adherence: 3);
        $this->submitted($recovered, '2026-11-11', 70, adherence: 7);

        $this->assertSame(['low_adherence'], $this->reasons('Jay'));
        $this->assertSame([], $this->reasons('Kim'));
    }

    public function test_only_active_non_archived_clients_of_this_coach_are_listed(): void
    {
        foreach (['paused' => ['status' => 'paused'], 'onboarding' => ['status' => 'onboarding']] as $name => $attrs) {
            $c = $this->client(['name' => $name, ...$attrs]);
            $this->checkIn($c, '2026-11-02', ['status' => CheckInStatus::Missed]);
        }
        $archived = $this->client(['name' => 'archived']);
        $this->checkIn($archived, '2026-11-02', ['status' => CheckInStatus::Missed]);
        $archived->archive();

        $otherCoachClient = Client::factory()->create(['status' => 'active', 'name' => 'Not mine']);
        $this->checkIn($otherCoachClient, '2026-11-02', ['status' => CheckInStatus::Missed]);

        $this->list()->assertJsonCount(0, 'data')->assertDontSee('Not mine');
    }

    public function test_clients_with_more_flags_come_first(): void
    {
        $one = $this->client(['name' => 'One flag', 'goal' => 'maintain']);
        $this->submitted($one, '2026-11-11', 70, adherence: 4);

        $two = $this->client(['name' => 'Two flags']);
        $this->submitted($two, '2026-10-28', 80.0, adherence: 8);
        $this->submitted($two, '2026-11-11', 80.0, adherence: 4);

        $this->list()
            ->assertJsonPath('data.0.client.name', 'Two flags')
            ->assertJsonPath('data.1.client.name', 'One flag');
    }

    public function test_mark_as_handled_hides_a_flag_until_new_data_arrives(): void
    {
        $client = $this->client(['name' => 'Lu', 'goal' => 'maintain']);
        $this->submitted($client, '2026-11-04', 70, adherence: 4);

        $this->actingAs($this->coach)->postJson("/api/attention/{$client->id}/handled", ['reason' => 'low_adherence'])
            ->assertNoContent();
        $this->assertSame([], $this->reasons('Lu'));

        // A new low score next week brings it back.
        $this->travel(7)->days();
        $this->submitted($client, '2026-11-18', 70, adherence: 3);
        $this->assertSame(['low_adherence'], $this->reasons('Lu'));
    }

    public function test_thresholds_are_saved_with_coaching_settings(): void
    {
        $settings = $this->actingAs($this->coach)->getJson('/api/settings/coaching')
            ->assertJsonPath('data.attention.missed_check_in_hours', 48)
            ->assertJsonPath('data.attention.low_adherence_below', 6)
            ->json('data');

        $this->actingAs($this->coach)->putJson('/api/settings/coaching', [
            ...$settings,
            'attention' => ['missed_check_in_hours' => 72, 'weight_stall_kg' => 0.5, 'low_adherence_below' => 7],
        ])->assertOk()
            ->assertJsonPath('data.attention.missed_check_in_hours', 72)
            ->assertJsonPath('data.attention.weight_stall_kg', 0.5);
    }
}
