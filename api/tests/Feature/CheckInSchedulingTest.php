<?php

namespace Tests\Feature;

use App\Enums\CheckInStatus;
use App\Mail\CheckInRequest;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\ClientLink;
use App\Models\Coach;
use App\Services\CheckInScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Weekly check-in requests and reminders. 2026-11-09 is a Monday (check_in_day 1).
 */
class CheckInSchedulingTest extends TestCase
{
    use RefreshDatabase;

    private CheckInScheduler $scheduler;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->scheduler = app(CheckInScheduler::class);
    }

    private function client(array $attributes = [], array $coach = []): Client
    {
        return Client::factory()
            ->for(Coach::factory()->create(['timezone' => 'Europe/London', ...$coach]))
            ->create(['status' => 'active', 'check_in_day' => 1, 'timezone' => null, ...$attributes]);
    }

    private function at(string $utc): CarbonImmutable
    {
        $now = CarbonImmutable::parse($utc, 'UTC');
        $this->travelTo($now);

        return $now;
    }

    private function requests(): int
    {
        return Mail::queued(CheckInRequest::class, fn ($m) => ! $m->isReminder)->count();
    }

    private function reminders(): int
    {
        return Mail::queued(CheckInRequest::class, fn ($m) => $m->isReminder)->count();
    }

    public function test_check_in_is_created_and_emailed_at_8am_local_on_the_check_in_day(): void
    {
        $client = $this->client();

        $this->scheduler->run($this->at('2026-11-09 07:59')); // London = UTC in November
        $this->assertSame(0, CheckIn::withoutGlobalScopes()->count());

        $this->scheduler->run($this->at('2026-11-09 08:00'));
        $checkIn = CheckIn::withoutGlobalScopes()->sole();
        $this->assertSame('2026-11-09', $checkIn->due_date->toDateString());
        $this->assertSame(CheckInStatus::Pending, $checkIn->status);
        $this->assertSame(1, $this->requests());
        Mail::assertQueued(CheckInRequest::class, fn ($m) => $m->hasTo($client->email));

        // The email links to the client's personal page, where the check-in is on the to-do list.
        $link = ClientLink::withoutGlobalScopes()->sole();
        $this->assertSame('home', $link->purpose->value);
        Mail::assertQueued(CheckInRequest::class, fn ($m) => str_contains($m->url, '/h/'));
    }

    public function test_running_again_does_not_create_or_send_twice(): void
    {
        $this->client();

        $this->scheduler->run($this->at('2026-11-09 08:00'));
        $this->scheduler->run($this->at('2026-11-09 08:15'));
        $this->scheduler->run($this->at('2026-11-09 23:45'));

        $this->assertSame(1, CheckIn::withoutGlobalScopes()->count());
        $this->assertSame(1, $this->requests());
    }

    public function test_other_days_do_nothing(): void
    {
        $this->client(['check_in_day' => 3]); // Wednesday

        $this->scheduler->run($this->at('2026-11-09 12:00'));

        $this->assertSame(0, CheckIn::withoutGlobalScopes()->count());
    }

    public function test_the_client_time_zone_decides_the_day_and_hour(): void
    {
        $this->client(['timezone' => 'Asia/Tokyo']); // UTC+9

        // Sunday 22:59 UTC = Monday 07:59 in Tokyo: too early.
        $this->scheduler->run($this->at('2026-11-08 22:59'));
        $this->assertSame(0, CheckIn::withoutGlobalScopes()->count());

        // Sunday 23:00 UTC = Monday 08:00 in Tokyo.
        $this->scheduler->run($this->at('2026-11-08 23:00'));
        $this->assertSame('2026-11-09', CheckIn::withoutGlobalScopes()->sole()->due_date->toDateString());
    }

    public function test_falls_back_to_the_coach_time_zone(): void
    {
        $this->client([], ['timezone' => 'America/New_York']); // UTC-5 in November

        $this->scheduler->run($this->at('2026-11-09 12:59'));
        $this->assertSame(0, CheckIn::withoutGlobalScopes()->count());

        $this->scheduler->run($this->at('2026-11-09 13:00'));
        $this->assertSame(1, CheckIn::withoutGlobalScopes()->count());
    }

    public function test_only_active_clients_with_a_check_in_day_get_check_ins(): void
    {
        $this->client(['status' => 'paused']);
        $this->client(['status' => 'onboarding']);
        $this->client(['check_in_day' => null]);
        $this->client()->archive();

        $this->scheduler->run($this->at('2026-11-09 09:00'));

        $this->assertSame(0, CheckIn::withoutGlobalScopes()->count());
        Mail::assertNothingQueued();
    }

    public function test_reminders_go_out_24_and_72_hours_after_the_request(): void
    {
        $this->client();
        $this->scheduler->run($this->at('2026-11-09 08:00'));

        $this->scheduler->run($this->at('2026-11-10 07:59'));
        $this->assertSame(0, $this->reminders());

        $this->scheduler->run($this->at('2026-11-10 08:00'));
        $this->assertSame(1, $this->reminders());

        $this->scheduler->run($this->at('2026-11-11 08:00')); // nothing new due
        $this->assertSame(1, $this->reminders());

        $this->scheduler->run($this->at('2026-11-12 08:00'));
        $this->assertSame(2, $this->reminders());

        $this->scheduler->run($this->at('2026-11-13 08:00'));
        $this->scheduler->run($this->at('2026-11-15 23:00'));
        $this->assertSame(2, $this->reminders());
    }

    public function test_each_reminder_has_a_fresh_working_link(): void
    {
        $this->client();
        $this->scheduler->run($this->at('2026-11-09 08:00'));
        $this->scheduler->run($this->at('2026-11-10 08:00'));

        $this->assertSame(2, ClientLink::withoutGlobalScopes()->whereNull('revoked_at')->count());
    }

    public function test_if_several_reminders_are_overdue_only_one_email_is_sent(): void
    {
        $this->client();
        $this->scheduler->run($this->at('2026-11-09 08:00'));

        // Scheduler was down for days: both the 24h and 72h reminders are overdue.
        $this->scheduler->run($this->at('2026-11-13 10:00'));
        $this->scheduler->run($this->at('2026-11-13 10:15'));

        $this->assertSame(1, $this->reminders());
    }

    public function test_coaches_can_change_the_reminder_times(): void
    {
        $this->client([], ['reminder_offsets_hours' => [12]]);
        $this->scheduler->run($this->at('2026-11-09 08:00'));

        $this->scheduler->run($this->at('2026-11-09 20:00'));
        $this->scheduler->run($this->at('2026-11-12 09:00'));

        $this->assertSame(1, $this->reminders());
    }

    public function test_coaches_can_turn_reminders_off(): void
    {
        $this->client([], ['reminder_offsets_hours' => []]);
        $this->scheduler->run($this->at('2026-11-09 08:00'));
        $this->scheduler->run($this->at('2026-11-14 09:00'));

        $this->assertSame(0, $this->reminders());
    }

    public function test_no_reminders_once_the_check_in_is_submitted(): void
    {
        $this->client();
        $this->scheduler->run($this->at('2026-11-09 08:00'));
        CheckIn::withoutGlobalScopes()->sole()->update(['status' => CheckInStatus::Submitted, 'submitted_at' => now()]);

        $this->scheduler->run($this->at('2026-11-10 09:00'));

        $this->assertSame(0, $this->reminders());
    }

    public function test_no_reminders_for_clients_paused_after_the_request(): void
    {
        $client = $this->client();
        $this->scheduler->run($this->at('2026-11-09 08:00'));
        $client->update(['status' => 'paused']);

        $this->scheduler->run($this->at('2026-11-10 09:00'));

        $this->assertSame(0, $this->reminders());
    }

    public function test_an_unanswered_check_in_becomes_missed_when_the_next_one_starts(): void
    {
        $this->client();
        $this->scheduler->run($this->at('2026-11-09 08:00'));
        $this->scheduler->run($this->at('2026-11-16 08:00'));

        $checkIns = CheckIn::withoutGlobalScopes()->orderBy('due_date')->get();
        $this->assertSame(CheckInStatus::Missed, $checkIns[0]->status);
        $this->assertSame(CheckInStatus::Pending, $checkIns[1]->status);

        // Last week's links no longer work.
        $this->assertSame(0, ClientLink::withoutGlobalScopes()
            ->where('check_in_id', $checkIns[0]->id)->whereNull('revoked_at')->count());
    }

    public function test_an_unanswered_check_in_becomes_missed_after_a_week_even_without_a_new_one(): void
    {
        $client = $this->client();
        $this->scheduler->run($this->at('2026-11-09 08:00'));
        $client->update(['check_in_day' => null]); // coach stopped weekly check-ins

        $this->scheduler->run($this->at('2026-11-16 08:00'));

        $this->assertSame(CheckInStatus::Missed, CheckIn::withoutGlobalScopes()->sole()->status);
    }
}
