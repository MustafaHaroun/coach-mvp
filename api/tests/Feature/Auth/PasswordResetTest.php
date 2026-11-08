<?php

namespace Tests\Feature\Auth;

use App\Models\Coach;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_points_to_the_coach_app_without_the_email(): void
    {
        Notification::fake();
        $coach = Coach::factory()->create(['email' => 'c@example.com']);

        $this->postJson('/api/forgot-password', ['email' => 'c@example.com'])->assertOk();

        Notification::assertSentTo($coach, ResetPassword::class, function (ResetPassword $n) use ($coach) {
            $url = $n->toMail($coach)->actionUrl;

            return str_starts_with($url, config('app.frontend_url').'/reset-password/')
                && ! str_contains($url, 'c@example.com')
                && ! str_contains($url, urlencode('c@example.com'));
        });
    }

    public function test_unknown_email_gets_the_same_answer(): void
    {
        Notification::fake();

        $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk()
            ->assertJsonPath('message', 'If an account exists for that email, we have sent a reset link.');

        Notification::assertNothingSent();
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        Notification::fake();
        $coach = Coach::factory()->create(['email' => 'c@example.com']);
        $this->postJson('/api/forgot-password', ['email' => 'c@example.com']);

        $token = null;
        Notification::assertSentTo($coach, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'c@example.com',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('brand-new-password', $coach->fresh()->password));
    }

    public function test_an_invalid_token_is_rejected(): void
    {
        Coach::factory()->create(['email' => 'c@example.com']);

        $this->postJson('/api/reset-password', [
            'token' => 'made-up',
            'email' => 'c@example.com',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertUnprocessable();
    }
}
