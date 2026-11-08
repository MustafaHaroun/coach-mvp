<?php

namespace Tests\Feature;

use App\Enums\LinkPurpose;
use App\Mail\IntakeInvitation;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\ClientLink;
use App\Models\Coach;
use App\Services\ClientLinks;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Client links are the only credential clients have, so they get their own tests. */
class ClientLinkSecurityTest extends TestCase
{
    use RefreshDatabase;

    private ClientLinks $links;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->links = app(ClientLinks::class);
        $this->client = Client::factory()->create();
    }

    private function tokenFrom(string $url): string
    {
        return substr($url, strrpos($url, '/') + 1);
    }

    private function intakeToken(?\DateTimeInterface $expires = null): string
    {
        return $this->tokenFrom($this->links->create($this->client, LinkPurpose::Intake, $expires ?? now()->addDays(14)));
    }

    public function test_tokens_are_long_random_and_only_their_hash_is_stored(): void
    {
        $a = $this->intakeToken();
        $b = $this->intakeToken();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $a); // 256 bits
        $this->assertNotSame($a, $b);

        $stored = DB::table('client_links')->pluck('token_hash')->all();
        $this->assertContains(hash('sha256', $a), $stored);
        $this->assertNotContains($a, $stored);
        $this->assertSame(0, DB::table('client_links')->where('token_hash', 'like', "%{$a}%")->count());
    }

    public function test_the_link_url_points_to_the_client_pages(): void
    {
        $url = $this->links->create($this->client, LinkPurpose::Intake, now()->addDay());

        $this->assertStringStartsWith(config('app.client_app_url').'/l/', $url);
    }

    public function test_a_valid_link_resolves_to_its_client(): void
    {
        $token = $this->intakeToken();

        $this->getJson("/api/public/links/{$token}")
            ->assertOk()
            ->assertJsonPath('data.purpose', 'intake')
            ->assertJsonPath('data.client_first_name', $this->client->firstName())
            ->assertJsonMissingPath('data.email');
    }

    public function test_unknown_malformed_expired_and_revoked_links_all_return_the_same_404(): void
    {
        $expired = $this->intakeToken(now()->subMinute());
        $revoked = $this->intakeToken();
        $this->links->revoke($this->client, LinkPurpose::Intake);

        $cases = [
            'unknown' => str_repeat('a', 43),
            'malformed' => 'short',
            'sql-ish' => "' OR 1=1 --",
            'expired' => $expired,
            'revoked' => $revoked,
        ];

        foreach ($cases as $name => $token) {
            $this->getJson('/api/public/links/'.rawurlencode($token))
                ->assertNotFound()
                ->assertJsonPath('message', 'This link is not valid.');
        }
    }

    public function test_a_link_only_works_for_its_own_purpose(): void
    {
        $intakeToken = $this->intakeToken();

        // An intake link cannot submit a check-in or upload photos.
        $this->postJson("/api/public/links/{$intakeToken}/check-in", ['weight_kg' => 80, 'adherence' => 5])
            ->assertNotFound();
        $this->postJson("/api/public/links/{$intakeToken}/check-in/photos", [])
            ->assertNotFound();

        // A check-in link cannot submit an intake.
        $checkIn = CheckIn::factory()->for($this->client)->create();
        $checkInToken = $this->tokenFrom(
            $this->links->create($this->client, LinkPurpose::CheckIn, now()->addDays(7), $checkIn)
        );
        $this->postJson("/api/public/links/{$checkInToken}/intake", [])->assertNotFound();
    }

    public function test_links_stop_working_when_the_client_is_archived(): void
    {
        $token = $this->intakeToken();
        $this->client->archive();

        $this->getJson("/api/public/links/{$token}")->assertNotFound();
    }

    public function test_sending_a_fresh_intake_link_revokes_the_old_one(): void
    {
        Mail::fake();
        $old = $this->intakeToken();

        $response = $this->actingAs($this->client->coach)
            ->postJson("/api/clients/{$this->client->id}/intake-link")
            ->assertOk();
        $new = $this->tokenFrom($response->json('data.url'));

        $this->flushSession(); // act as an anonymous client from here on
        $this->app['auth']->forgetGuards();

        $this->getJson("/api/public/links/{$old}")->assertNotFound();
        $this->getJson("/api/public/links/{$new}")->assertOk();

        Mail::assertQueued(IntakeInvitation::class, fn ($mail) => $mail->hasTo($this->client->email) && $mail->url === $response->json('data.url'));
    }

    public function test_queued_client_emails_are_encrypted_because_they_contain_tokens(): void
    {
        $this->assertTrue(is_subclass_of(IntakeInvitation::class, ShouldBeEncrypted::class));
    }

    public function test_public_endpoints_are_rate_limited(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/public/links/'.str_repeat('b', 43))->assertNotFound();
        }

        $this->getJson('/api/public/links/'.str_repeat('b', 43))->assertTooManyRequests();
    }

    public function test_public_endpoints_do_not_use_the_coach_session(): void
    {
        // A different coach logged in in the same browser must not affect a client's link.
        $otherCoach = Coach::factory()->create();
        $token = $this->intakeToken();

        $this->actingAs($otherCoach)
            ->getJson("/api/public/links/{$token}")
            ->assertOk()
            ->assertCookieMissing(config('session.cookie'));
    }

    public function test_last_used_is_recorded(): void
    {
        $token = $this->intakeToken();
        $this->getJson("/api/public/links/{$token}")->assertOk();

        $this->assertNotNull(ClientLink::withoutGlobalScopes()->first()->last_used_at);
    }
}
