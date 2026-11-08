<?php

namespace Tests\Feature;

use App\Enums\CheckInStatus;
use App\Mail\CheckInRequest;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Services\CheckInScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * "Send check-in now" from the coach app, and how it fits with the weekly
 * schedule. 2026-11-09 is a Monday, 2026-11-11 a Wednesday (check_in_day 3).
 */
class SendCheckInNowTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->client = Client::factory()
            ->for(Coach::factory()->create(['timezone' => 'Europe/London']))
            ->create(['status' => 'active', 'check_in_day' => 3, 'timezone' => null]);
    }

    private function at(string $utc): CarbonImmutable
    {
        $now = CarbonImmutable::parse($utc, 'UTC');
        $this->travelTo($now);

        return $now;
    }

    private function sendNow()
    {
        return $this->actingAs($this->client->coach)->postJson("/api/clients/{$this->client->id}/check-ins");
    }

    public function test_coach_can_send_a_check_in_before_the_schedule(): void
    {
        $this->at('2026-11-09 15:30'); // Monday; scheduled day is Wednesday

        $this->sendNow()
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.due_date', '2026-11-09')
            ->assertJsonPath('schedule.can_send_now', false); // one is now waiting

        Mail::assertQueued(CheckInRequest::class, fn ($m) => $m->hasTo($this->client->email) && ! $m->isReminder);
        $this->assertTrue(CheckIn::withoutGlobalScopes()->sole()->due_at->eq(now()));
    }

    public function test_reminders_count_from_when_it_was_sent(): void
    {
        $this->at('2026-11-09 15:30');
        $this->sendNow()->assertCreated();
        $scheduler = app(CheckInScheduler::class);

        $scheduler->run($this->at('2026-11-10 15:29'));
        Mail::assertQueued(CheckInRequest::class, fn ($m) => $m->isReminder === false);
        $this->assertSame(0, Mail::queued(CheckInRequest::class, fn ($m) => $m->isReminder)->count());

        $scheduler->run($this->at('2026-11-10 15:30'));
        $this->assertSame(1, Mail::queued(CheckInRequest::class, fn ($m) => $m->isReminder)->count());
    }

    public function test_the_weekly_schedule_still_runs_afterwards(): void
    {
        $this->at('2026-11-09 15:30');
        $this->sendNow()->assertCreated();

        // Wednesday's scheduled check-in still goes out; the unanswered manual one becomes missed.
        app(CheckInScheduler::class)->run($this->at('2026-11-11 08:00'));

        $checkIns = CheckIn::withoutGlobalScopes()->orderBy('due_date')->get();
        $this->assertCount(2, $checkIns);
        $this->assertSame(CheckInStatus::Missed, $checkIns[0]->status);
        $this->assertSame('2026-11-11', $checkIns[1]->due_date->toDateString());
    }

    public function test_sending_early_on_the_scheduled_day_replaces_that_days_email(): void
    {
        $this->at('2026-11-11 06:00'); // Wednesday, before the 08:00 send
        $this->sendNow()->assertCreated();

        app(CheckInScheduler::class)->run($this->at('2026-11-11 08:00'));
        app(CheckInScheduler::class)->run($this->at('2026-11-11 12:00'));

        $this->assertSame(1, CheckIn::withoutGlobalScopes()->count());
        $this->assertSame(1, Mail::queued(CheckInRequest::class, fn ($m) => ! $m->isReminder)->count());
    }

    public function test_refused_while_a_check_in_is_waiting(): void
    {
        $this->at('2026-11-09 15:30');
        $this->sendNow()->assertCreated();

        $this->at('2026-11-10 10:00');
        $this->sendNow()
            ->assertStatus(409)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'already waiting'));

        $this->assertSame(1, CheckIn::withoutGlobalScopes()->count());
    }

    public function test_refused_twice_on_the_same_day(): void
    {
        $this->at('2026-11-09 15:30');
        $this->sendNow()->assertCreated();
        CheckIn::withoutGlobalScopes()->sole()->update(['status' => CheckInStatus::Submitted, 'submitted_at' => now()]);

        $this->sendNow()
            ->assertStatus(409)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'already has a check-in today'));
    }

    public function test_refused_for_clients_who_are_not_active_or_are_archived(): void
    {
        $this->at('2026-11-09 15:30');

        $this->client->update(['status' => 'onboarding']);
        $this->sendNow()->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, 'Only active clients'));

        $this->client->update(['status' => 'active']);
        $this->client->archive();
        $this->sendNow()->assertStatus(409);

        Mail::assertNothingQueued();
    }

    public function test_works_without_a_weekly_check_in_day(): void
    {
        $this->client->update(['check_in_day' => null]);
        $this->at('2026-11-09 15:30');

        $this->sendNow()->assertCreated()->assertJsonPath('schedule.next_at', null);
    }

    public function test_the_schedule_tells_the_coach_when_the_next_one_goes_out(): void
    {
        $this->at('2026-11-09 15:30'); // Monday

        $this->actingAs($this->client->coach)->getJson("/api/clients/{$this->client->id}/check-ins")
            ->assertOk()
            ->assertJsonPath('schedule.check_in_day', 3)
            ->assertJsonPath('schedule.timezone', 'Europe/London')
            ->assertJsonPath('schedule.next_at', '2026-11-11T08:00:00+00:00')
            ->assertJsonPath('schedule.next_is_today', false)
            ->assertJsonPath('schedule.can_send_now', true)
            ->assertJsonPath('schedule.cannot_send_reason', null);
    }

    public function test_next_scheduled_moves_to_next_week_once_todays_exists(): void
    {
        $this->at('2026-11-11 06:00'); // Wednesday, before 08:00

        $this->actingAs($this->client->coach)->getJson("/api/clients/{$this->client->id}/check-ins")
            ->assertJsonPath('schedule.next_at', '2026-11-11T08:00:00+00:00')
            ->assertJsonPath('schedule.next_is_today', true);

        $this->sendNow()->assertCreated()
            ->assertJsonPath('schedule.next_at', '2026-11-18T08:00:00+00:00');
    }

    public function test_the_schedule_is_shown_in_the_client_time_zone(): void
    {
        $this->client->update(['timezone' => 'America/New_York']);
        $this->at('2026-11-09 15:30');

        $this->actingAs($this->client->coach)->getJson("/api/clients/{$this->client->id}/check-ins")
            ->assertJsonPath('schedule.next_at', '2026-11-11T08:00:00-05:00');
    }
}
