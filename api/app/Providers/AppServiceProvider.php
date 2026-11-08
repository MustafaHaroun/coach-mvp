<?php

namespace App\Providers;

use App\Models\Coach;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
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

        // Login, signup and password reset: per email+IP, and per IP overall.
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);
    }
}
