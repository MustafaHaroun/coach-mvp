<?php

namespace Tests\Feature;

use App\Enums\CheckInStatus;
use App\Enums\LinkPurpose;
use App\Mail\ClientPageLink;
use App\Mail\DeviceCode;
use App\Mail\IntakeInvitation;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\ClientLink;
use App\Models\Coach;
use App\Services\CheckInScheduler;
use App\Services\ClientLinks;
use App\Support\Consent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The client's personal page: one link, a to-do list, and the optional device code. */
class ClientHomeTest extends TestCase
{
    use RefreshDatabase;

    private Coach $coach;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->coach = Coach::factory()->create(['timezone' => 'UTC']);
        $this->client = Client::factory()->for($this->coach)->create(['status' => 'active', 'check_in_day' => 3]);
    }

    private function homeToken(?Client $client = null): string
    {
        $url = app(ClientLinks::class)->home($client ?? $this->client);

        return substr($url, strrpos($url, '/') + 1);
    }

    private function page(string $token, array $headers = [])
    {
        return $this->withHeaders($headers)->getJson("/api/public/links/{$token}");
    }

    private function asAnonymous(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function intakePayload(): array
    {
        return [
            'birth_date' => '1990-01-01', 'sex' => 'female', 'height_cm' => 165, 'weight_kg' => 65,
            'activity_level' => 'light', 'goal' => 'maintain', 'answers' => [],
            'consent' => true, 'consent_version' => Consent::VERSION,
        ];
    }

    public function test_every_link_opens_the_same_page_and_old_ones_keep_working(): void
    {
        $first = $this->homeToken();
        $second = $this->homeToken();

        $this->assertNotSame($first, $second);
        $this->page($first)->assertOk()->assertJsonPath('data.purpose', 'home');
        $this->page($second)->assertOk()->assertJsonPath('data.client_first_name', $this->client->firstName());
    }

    public function test_page_links_stay_valid_while_used_and_expire_after_60_idle_days(): void
    {
        $token = $this->homeToken();

        $this->travel(59)->days();
        $this->page($token)->assertOk(); // using it pushes the expiry 60 days ahead

        $this->travel(59)->days();
        $this->page($token)->assertOk();

        $this->travel(61)->days();
        $this->page($token)->assertNotFound();
    }

    public function test_the_to_do_list_shows_the_intake_once_the_coach_asks_for_it(): void
    {
        $token = $this->homeToken();
        $this->page($token)->assertJsonPath('data.tasks', [])->assertJsonMissingPath('data.intake');

        $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/intake-link")->assertOk();
        Mail::assertQueued(IntakeInvitation::class, fn ($m) => str_contains($m->url, '/h/'));
        $this->asAnonymous();

        $this->page($token)
            ->assertJsonPath('data.tasks.0.kind', 'intake')
            ->assertJsonPath('data.tasks.0.status', 'todo')
            ->assertJsonPath('data.intake.consent.version', Consent::VERSION);

        $this->postJson("/api/public/links/{$token}/intake", $this->intakePayload())->assertCreated();

        // Ticked off, and it can't be sent twice.
        $this->page($token)
            ->assertJsonPath('data.tasks.0.kind', 'intake')
            ->assertJsonPath('data.tasks.0.status', 'done')
            ->assertJsonMissingPath('data.intake');
        $this->postJson("/api/public/links/{$token}/intake", $this->intakePayload())->assertStatus(409);
    }

    public function test_the_intake_cannot_be_sent_through_the_page_when_not_asked_for(): void
    {
        $this->postJson('/api/public/links/'.$this->homeToken().'/intake', $this->intakePayload())->assertStatus(409);
    }

    public function test_the_open_check_in_is_on_the_to_do_list_and_can_be_filled_in_from_the_page(): void
    {
        $token = $this->homeToken();
        $this->postJson("/api/public/links/{$token}/check-in", ['weight_kg' => 70])
            ->assertStatus(409)
            ->assertJsonPath('message', "There's no check-in waiting right now.");

        $checkIn = app(CheckInScheduler::class)->sendNow($this->client);

        $this->page($token)
            ->assertJsonPath('data.tasks.0.kind', 'check_in')
            ->assertJsonPath('data.tasks.0.status', 'todo')
            ->assertJsonPath('data.check_in.is_open', true)
            ->assertJsonPath('data.check_in.fields.0.id', 'weight');

        $this->postJson("/api/public/links/{$token}/check-in", ['weight_kg' => 70, 'adherence' => 8])->assertCreated();
        $this->assertSame(CheckInStatus::Submitted, $checkIn->fresh()->status);

        // The page link still works; the check-in shows as done.
        $this->page($token)
            ->assertOk()
            ->assertJsonPath('data.tasks.0.status', 'done')
            ->assertJsonMissingPath('data.check_in');
    }

    public function test_finished_items_drop_off_after_a_week_and_the_next_check_in_is_shown(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 9)->setTime(12, 0)); // Monday; check-in day is Wednesday
        CheckIn::factory()->for($this->client)->submitted()->create(['submitted_at' => now()->subDays(8)]);
        $token = $this->homeToken();

        $this->page($token)
            ->assertJsonPath('data.tasks', [])
            ->assertJsonPath('data.next_check_in', '2026-11-11');
    }

    public function test_old_single_purpose_links_still_work(): void
    {
        $checkIn = CheckIn::factory()->for($this->client)->create();
        $url = app(ClientLinks::class)->create($this->client, LinkPurpose::CheckIn, now()->addDays(7), $checkIn);
        $token = substr($url, strrpos($url, '/') + 1);

        $this->page($token)->assertOk()->assertJsonPath('data.purpose', 'check_in');
        $this->postJson("/api/public/links/{$token}/check-in", ['weight_kg' => 70, 'adherence' => 8])->assertCreated();
    }

    public function test_coach_can_email_or_copy_the_page_link_and_revoke_everything(): void
    {
        $old = $this->homeToken();

        $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/page-link", ['send_email' => true])
            ->assertOk()
            ->assertJsonPath('data.url', fn ($url) => str_contains($url, '/h/'))
            ->assertJsonPath('data.active_links', 2);
        Mail::assertQueued(ClientPageLink::class, fn ($m) => $m->hasTo($this->client->email));

        $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/revoke-links")
            ->assertOk()
            ->assertJsonPath('data.active_links', 0);

        $this->asAnonymous();
        $this->page($old)->assertNotFound();
    }

    public function test_coach_sees_when_the_page_was_last_opened(): void
    {
        $this->page($this->homeToken())->assertOk();

        $this->actingAs($this->coach)->getJson("/api/clients/{$this->client->id}/page")
            ->assertOk()
            ->assertJsonPath('data.active_links', 1)
            ->assertJsonPath('data.last_opened_at', fn ($v) => $v !== null);
    }

    // --- Email code on new devices -------------------------------------------------

    private function requireDeviceCode(): void
    {
        $this->coach->update(['require_device_code' => true]);
    }

    /** Asks for a code and returns it (read from the fake email). */
    private function requestCode(string $token): string
    {
        $this->postJson("/api/public/links/{$token}/device-code")->assertOk();
        $code = null;
        Mail::assertQueued(DeviceCode::class, function (DeviceCode $m) use (&$code) {
            $code = $m->code;

            return $m->hasTo($this->client->email);
        });

        return $code;
    }

    public function test_device_code_is_off_by_default(): void
    {
        $this->page($this->homeToken())->assertOk();
        $this->postJson('/api/public/links/'.$this->homeToken().'/device-code')->assertNotFound();
    }

    public function test_a_new_device_must_confirm_with_an_emailed_code(): void
    {
        $this->requireDeviceCode();
        $token = $this->homeToken();

        $this->page($token)
            ->assertForbidden()
            ->assertJsonPath('verification_required', true)
            ->assertJsonPath('email_hint', fn ($hint) => str_contains($hint, '•••@'))
            ->assertJsonMissingPath('data');

        // Nothing else works either until the device is confirmed.
        $this->postJson("/api/public/links/{$token}/check-in", ['weight_kg' => 70])->assertForbidden();

        $code = $this->requestCode($token);
        $deviceToken = $this->postJson("/api/public/links/{$token}/verify-device", ['code' => $code])
            ->assertCreated()
            ->json('data.device_token');

        $this->page($token, ['X-Device-Token' => $deviceToken])->assertOk();
        // The same device works with any of the client's links.
        $this->page($this->homeToken(), ['X-Device-Token' => $deviceToken])->assertOk();
    }

    public function test_a_wrong_code_is_rejected_and_attempts_are_limited(): void
    {
        $this->requireDeviceCode();
        $token = $this->homeToken();
        $code = $this->requestCode($token);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/api/public/links/{$token}/verify-device", ['code' => $wrong])
                ->assertUnprocessable()->assertJsonValidationErrors('code');
        }

        // Even the right code no longer works: a new one is needed.
        $this->postJson("/api/public/links/{$token}/verify-device", ['code' => $code])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'Too many wrong codes. Please ask for a new one.');
    }

    public function test_codes_expire_and_sending_is_rate_limited(): void
    {
        $this->requireDeviceCode();
        $token = $this->homeToken();
        $code = $this->requestCode($token);

        $this->travel(11)->minutes();
        $this->postJson("/api/public/links/{$token}/verify-device", ['code' => $code])->assertUnprocessable();

        $this->postJson("/api/public/links/{$token}/device-code")->assertOk();
        $this->postJson("/api/public/links/{$token}/device-code")->assertOk();
        $this->postJson("/api/public/links/{$token}/device-code")->assertUnprocessable(); // 4th within 15 minutes
    }

    public function test_a_device_token_only_works_for_its_own_client(): void
    {
        $this->requireDeviceCode();
        $token = $this->homeToken();
        $deviceToken = $this->postJson("/api/public/links/{$token}/verify-device", ['code' => $this->requestCode($token)])
            ->json('data.device_token');

        $otherClient = Client::factory()->for($this->coach)->create();
        $this->page($this->homeToken($otherClient), ['X-Device-Token' => $deviceToken])->assertForbidden();
    }

    public function test_revoking_everything_also_forgets_confirmed_devices(): void
    {
        $this->requireDeviceCode();
        $token = $this->homeToken();
        $deviceToken = $this->postJson("/api/public/links/{$token}/verify-device", ['code' => $this->requestCode($token)])
            ->json('data.device_token');

        $this->actingAs($this->coach)->postJson("/api/clients/{$this->client->id}/revoke-links")->assertOk();
        $this->asAnonymous();

        $this->page($this->homeToken(), ['X-Device-Token' => $deviceToken])->assertForbidden();
    }

    public function test_only_hashes_of_device_tokens_and_codes_are_stored(): void
    {
        $this->requireDeviceCode();
        $token = $this->homeToken();
        $code = $this->requestCode($token);

        $this->assertNotSame($code, $this->client->fresh()->device_code_hash);
        $this->assertNotNull($this->client->fresh()->device_code_hash);

        $deviceToken = $this->postJson("/api/public/links/{$token}/verify-device", ['code' => $code])->json('data.device_token');
        $this->assertDatabaseMissing('client_devices', ['token_hash' => $deviceToken]);
        $this->assertDatabaseHas('client_devices', ['token_hash' => hash('sha256', $deviceToken)]);
    }

    public function test_the_device_code_setting_is_saved_with_coaching_settings(): void
    {
        $settings = $this->actingAs($this->coach)->getJson('/api/settings/coaching')->json('data');

        $this->actingAs($this->coach)->putJson('/api/settings/coaching', [...$settings, 'require_device_code' => true])
            ->assertOk()
            ->assertJsonPath('data.require_device_code', true);
    }

    public function test_home_link_records_are_never_shown_with_their_hash(): void
    {
        $this->homeToken();

        $this->assertArrayNotHasKey('token_hash', ClientLink::withoutGlobalScopes()->first()->toArray());
    }
}
