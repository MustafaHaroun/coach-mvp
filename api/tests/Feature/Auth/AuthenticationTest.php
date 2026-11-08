<?php

namespace Tests\Feature\Auth;

use App\Models\Coach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_coach_can_sign_up_and_is_logged_in(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Sam Coach',
            'business_name' => 'Sam Nutrition',
            'email' => 'Sam@Example.com',
            'password' => 'a-long-password',
            'password_confirmation' => 'a-long-password',
            'timezone' => 'Europe/Berlin',
        ])->assertCreated()
            ->assertJsonPath('data.email', 'sam@example.com')
            ->assertJsonPath('data.business_name', 'Sam Nutrition')
            ->assertJsonMissingPath('data.password');

        $this->assertAuthenticated('web');
        // (Same app instance in tests, so /me still sees the just-created model.)
        $this->getJson('/api/me')->assertSuccessful()->assertJsonPath('data.timezone', 'Europe/Berlin');
    }

    public function test_sign_up_accepts_legacy_browser_timezone_names(): void
    {
        // Chrome reports some zones by their older names, e.g. Asia/Calcutta.
        $this->postJson('/api/register', [
            'name' => 'Priya',
            'email' => 'priya@example.com',
            'password' => 'a-long-password',
            'password_confirmation' => 'a-long-password',
            'timezone' => 'Asia/Calcutta',
        ])->assertCreated();
    }

    public function test_sign_up_rejects_a_taken_email_and_short_password(): void
    {
        Coach::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/register', [
            'name' => 'X',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_a_coach_can_log_in_and_out(): void
    {
        $coach = Coach::factory()->create(['email' => 'c@example.com']);

        $this->postJson('/api/login', ['email' => 'C@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.id', $coach->id);
        $this->assertAuthenticatedAs($coach, 'web');

        $this->postJson('/api/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_wrong_password_is_rejected(): void
    {
        Coach::factory()->create(['email' => 'c@example.com']);

        $this->postJson('/api/login', ['email' => 'c@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->assertGuest('web');
    }

    public function test_login_is_rate_limited(): void
    {
        Coach::factory()->create(['email' => 'c@example.com']);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'c@example.com', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'c@example.com', 'password' => 'password'])
            ->assertTooManyRequests();
    }

    public function test_guests_cannot_use_the_coach_api(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->getJson('/api/clients')->assertUnauthorized();
        $this->postJson('/api/clients', [])->assertUnauthorized();
    }

    public function test_a_coach_can_update_their_profile(): void
    {
        $coach = Coach::factory()->create();

        $this->actingAs($coach)->putJson('/api/me', [
            'name' => 'New Name',
            'business_name' => 'New Business',
            'email' => $coach->email,
            'timezone' => 'America/New_York',
            'unit_system' => 'imperial',
        ])->assertOk()
            ->assertJsonPath('data.business_name', 'New Business')
            ->assertJsonPath('data.unit_system', 'imperial');
    }

    public function test_changing_password_requires_the_current_password(): void
    {
        $coach = Coach::factory()->create();

        $this->actingAs($coach)->putJson('/api/me/password', [
            'current_password' => 'not-it',
            'password' => 'another-long-password',
            'password_confirmation' => 'another-long-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->actingAs($coach)->putJson('/api/me/password', [
            'current_password' => 'password',
            'password' => 'another-long-password',
            'password_confirmation' => 'another-long-password',
        ])->assertNoContent();
    }
}
