<?php

namespace App\Providers;

use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\DeletionRequest;
use App\Models\IntakeResponse;
use App\Models\MessageTemplate;
use App\Models\Report;
use App\Models\ScheduledMessage;
use App\Models\Suggestion;
use App\Policies\CoachOwnedPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use App\Services\Billing\BillingGateway;
use App\Services\Billing\CashierBillingGateway;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Our BillingStatus decides when a past-due account becomes read-only (after a grace period).
        Cashier::keepPastDueSubscriptionsActive();
        $this->app->bind(BillingGateway::class, CashierBillingGateway::class);
    }

    public function boot(): void
    {
        // The Stripe customer is the coach, not a "user".
        Cashier::useCustomerModel(Coach::class);

        // Catch lazy loading and silently dropped attributes while developing.
        Model::shouldBeStrict(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // In production, also reject passwords found in known breaches (k-anonymity check
        // against haveibeenpwned; only a hash prefix leaves the server).
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->uncompromised(3)
            : Password::min(10));

        // Password reset emails link to the coach app, not to the API.
        // The email is not put in the link; the coach types it on the form.
        ResetPassword::createUrlUsing(
            fn (Coach $coach, string $token) => rtrim(config('app.frontend_url'), '/').'/reset-password/'.$token
        );

        // Ownership checks for everything a coach owns (on top of the BelongsToCoach scope).
        foreach ([Client::class, CheckIn::class, IntakeResponse::class, DeletionRequest::class, Suggestion::class, Report::class, MessageTemplate::class, ScheduledMessage::class] as $model) {
            Gate::policy($model, CoachOwnedPolicy::class);
        }

        // Client pages (link token = credential): generous for normal use, tight enough to stop guessing.
        RateLimiter::for('public', fn (Request $request) => [
            Limit::perMinute(60)->by($request->ip()),
        ]);
        RateLimiter::for('public-write', fn (Request $request) => [
            Limit::perMinute(20)->by($request->ip().'|'.$request->route('token')),
        ]);

        // Login, signup and password reset: per email+IP, and per IP overall.
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);
    }
}
