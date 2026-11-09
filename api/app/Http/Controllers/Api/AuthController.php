<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CoachResource;
use App\Models\Coach;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Cookie-based (Sanctum SPA) authentication for coaches.
 * The coach app first calls GET /sanctum/csrf-cookie, then these endpoints.
 */
class AuthController extends Controller
{
    public function register(Request $request): CoachResource
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'business_name' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:coaches,email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
            'timezone' => ['nullable', 'timezone:all_with_bc'],
        ]);

        $coach = Coach::create([
            ...$data,
            'email' => Str::lower($data['email']),
            'timezone' => $data['timezone'] ?? 'UTC',
        ]);
        // 14-day free trial with every feature, no card needed.
        $coach->forceFill(['trial_ends_at' => now()->addDays(config('billing.trial_days'))])->save();

        Auth::guard('web')->login($coach);
        $request->session()->regenerate();

        return new CoachResource($coach);
    }

    public function login(Request $request): CoachResource
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);
        $credentials['email'] = Str::lower($credentials['email']);

        if (! Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        $request->session()->regenerate();

        return new CoachResource(Auth::guard('web')->user());
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /** Always answers the same way, so it cannot be used to find out which emails have accounts. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink(['email' => Str::lower($request->string('email'))]);

        return response()->json([
            'message' => 'If an account exists for that email, we have sent a reset link.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            [
                'email' => Str::lower($request->string('email')),
                'password' => $request->string('password'),
                'password_confirmation' => $request->string('password_confirmation'),
                'token' => $request->string('token'),
            ],
            function (Coach $coach, string $password) {
                $coach->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($coach));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => __($status)]);
    }
}
