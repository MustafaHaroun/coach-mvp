<?php

namespace Tests\Feature;

use App\Enums\CheckInStatus;
use App\Mail\CoachMessage;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\Report;
use App\Models\ScheduledMessage;
use App\Services\ClientLinks;
use App\Services\ReportBuilder;
use App\Services\ScheduledMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportsAndMessagesTest extends TestCase
{
    use RefreshDatabase;

    private Coach $coach;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake();
        Storage::disk()->buildTemporaryUrlsUsing(fn ($path, $exp, $opts = []) => "https://signed.test/{$path}");
        $this->travelTo(now()->setDate(2026, 11, 11)->setTime(12, 0));
        $this->coach = Coach::factory()->create(['business_name' => 'Peak Nutrition']);
        $this->client = Client::factory()->for($this->coach)->create([
            'name' => 'Rae Morgan', 'status' => 'active', 'notes' => 'PRIVATE: struggles with binge eating',
            'start_date' => now()->subWeeks(6),
        ]);
        foreach ([[3, 70.0, 'Strong start!'], [2, 69.5, null], [1, 69.1, 'Keep it up, Rae.']] as [$weeksAgo, $kg, $reply]) {
            $date = now()->subWeeks($weeksAgo)->toDateString();
            CheckIn::factory()->for($this->client)->create([
                'due_date' => $date, 'due_at' => "{$date} 08:00:00", 'status' => CheckInStatus::Reviewed,
                'weight_kg' => $kg, 'adherence' => 8, 'submitted_at' => "{$date} 18:00:00",
                'coach_reply' => $reply, 'notes' => 'Client note',
            ]);
        }
    }

    // --- Reports ----------------------------------------------------------------

    public function test_coach_creates_a_report_that_is_built_as_a_private_pdf(): void
    {
        $id = $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/reports", [
            'period' => '4w', 'summary' => 'Lovely consistency this month.',
        ])->assertAccepted()->json('data.id');

        // Queue runs synchronously in tests.
        $report = Report::withoutGlobalScopes()->find($id);
        $this->assertSame('ready', $report->status);
        $this->assertStringStartsWith("coaches/{$this->coach->id}/clients/{$this->client->id}/reports/", $report->path);
        $this->assertStringStartsWith('%PDF', Storage::get($report->path));
        $this->assertSame('2026-10-15', $report->period_from->toDateString());

        $this->actingAs($this->coach)->getJson("/api/reports/{$id}/download")
            ->assertOk()->assertJsonPath('data.url', fn ($url) => str_starts_with($url, 'https://signed.test/coaches/'));
    }

    public function test_the_report_contains_progress_and_replies_but_never_private_notes(): void
    {
        $report = Report::forceCreate([
            'coach_id' => $this->coach->id, 'client_id' => $this->client->id,
            'period_from' => now()->subWeeks(4)->toDateString(), 'period_to' => now()->toDateString(),
            'summary' => 'Great month',
        ]);

        $html = app(ReportBuilder::class)->html($report);

        $this->assertStringContainsString('Rae Morgan', $html);
        $this->assertStringContainsString('Peak Nutrition', $html);
        $this->assertStringContainsString('70 kg', $html);
        $this->assertStringContainsString('69.1 kg', $html);
        $this->assertStringContainsString('3 of 3', $html);
        $this->assertStringContainsString('Keep it up, Rae.', $html);
        $this->assertStringContainsString('Great month', $html);
        $this->assertStringNotContainsString('binge', $html);       // private coach notes
        $this->assertStringNotContainsString('Client note', $html); // check-in notes stay in the app
    }

    public function test_custom_periods_are_validated(): void
    {
        $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/reports", [
            'period' => 'custom', 'from' => '2026-11-10', 'to' => '2026-11-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_clients_see_a_report_only_after_the_coach_shares_it(): void
    {
        $id = $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/reports", ['period' => '4w'])->json('data.id');
        $url = app(ClientLinks::class)->home($this->client);
        $token = substr($url, strrpos($url, '/') + 1);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/public/links/{$token}")->assertJsonPath('data.plan.report', null);
        $this->getJson("/api/public/links/{$token}/report")->assertNotFound();

        $this->actingAs($this->coach)->postJson("/api/reports/{$id}/share")->assertOk();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->getJson("/api/public/links/{$token}")->assertJsonPath('data.plan.report.period_to', '2026-11-11');
        $this->getJson("/api/public/links/{$token}/report")->assertOk()->assertJsonPath('data.url', fn ($u) => str_contains($u, '/reports/'));
    }

    public function test_deleting_a_report_or_the_client_removes_the_pdf(): void
    {
        $id = $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/reports", ['period' => '4w'])->json('data.id');
        $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/reports", ['period' => '12w']);
        $this->assertCount(2, Storage::allFiles());

        $this->actingAs($this->coach)->deleteJson("/api/reports/{$id}")->assertNoContent();
        $this->assertCount(1, Storage::allFiles());

        $this->actingAs($this->coach)->deleteJson("/api/clients/{$this->client->id}")->assertNoContent();
        $this->assertCount(0, Storage::allFiles());
    }

    // --- Templates and scheduled messages -----------------------------------------

    public function test_coach_saves_templates(): void
    {
        $id = $this->actingAs($this->coach)->postJson('/api/message-templates', [
            'name' => 'Great week', 'body' => 'Brilliant week, {first_name}!',
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->coach)->putJson("/api/message-templates/{$id}", ['name' => 'Great week', 'body' => 'Changed'])->assertOk();
        $this->actingAs($this->coach)->getJson('/api/message-templates')->assertJsonPath('data.0.body', 'Changed');
        $this->actingAs($this->coach)->deleteJson("/api/message-templates/{$id}")->assertNoContent();
    }

    public function test_a_scheduled_message_is_sent_once_at_its_time_with_names_filled_in(): void
    {
        $other = Client::factory()->for($this->coach)->create(['name' => 'Sam Lee', 'status' => 'active']);

        $this->actingAs($this->coach)->postJson('/api/scheduled-messages', [
            'subject' => 'Weekend tip',
            'body' => 'Hi {first_name}, remember to log your weekend meals. – {coach_name}',
            'send_at' => now()->addHour()->toIso8601String(),
            'client_ids' => [$this->client->id, $other->id],
        ])->assertCreated()->assertJsonPath('data.status', 'scheduled')->assertJsonCount(2, 'data.recipients');

        $sender = app(ScheduledMessages::class);
        $this->assertSame(0, $sender->sendDue()); // not yet

        $this->travel(61)->minutes();
        $this->assertSame(2, $sender->sendDue());
        $this->assertSame(0, $sender->sendDue()); // never twice

        Mail::assertQueued(CoachMessage::class, 2);
        Mail::assertQueued(CoachMessage::class, fn ($m) => $m->hasTo($this->client->email)
            && $m->body === 'Hi Rae, remember to log your weekend meals. – Peak Nutrition'
            && str_contains($m->url, '/h/'));
        $this->assertSame('sent', ScheduledMessage::withoutGlobalScopes()->sole()->status);
    }

    public function test_cancelled_messages_are_not_sent(): void
    {
        $id = $this->actingAs($this->coach)->postJson('/api/scheduled-messages', [
            'subject' => 'Hi', 'body' => 'Hello', 'send_at' => now()->addHour()->toIso8601String(), 'client_ids' => [$this->client->id],
        ])->json('data.id');

        $this->actingAs($this->coach)->postJson("/api/scheduled-messages/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->travel(2)->hours();
        $this->assertSame(0, app(ScheduledMessages::class)->sendDue());
        Mail::assertNothingQueued();
    }

    public function test_messages_can_only_go_to_the_coachs_own_active_clients(): void
    {
        $someoneElses = Client::factory()->create();
        $archived = Client::factory()->for($this->coach)->archived()->create();

        $this->actingAs($this->coach)->postJson('/api/scheduled-messages', [
            'subject' => 'Hi', 'body' => 'Hello', 'send_at' => now()->addHour()->toIso8601String(),
            'client_ids' => [$someoneElses->id, $archived->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['client_ids.0', 'client_ids.1']);
    }

    public function test_messages_must_be_scheduled_in_the_future(): void
    {
        $this->actingAs($this->coach)->postJson('/api/scheduled-messages', [
            'subject' => 'Hi', 'body' => 'Hello', 'send_at' => now()->subDay()->toIso8601String(), 'client_ids' => [$this->client->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('send_at');
    }
}
