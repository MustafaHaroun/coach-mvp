<?php

namespace App\Services;

use App\Mail\DeviceCode;
use App\Models\Client;
use App\Models\ClientDevice;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Optional extra check (per coach): the first time a client opens their page
 * on a new phone or computer, they type a 6-digit code sent to their email.
 * The device then gets its own token (kept in the browser, sent as the
 * X-Device-Token header), valid for DEVICE_DAYS.
 *
 * A forwarded link is then useless on someone else's device.
 */
class DeviceVerification
{
    public const CODE_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const DEVICE_DAYS = 90;

    public function required(Client $client): bool
    {
        return (bool) $client->coach->require_device_code;
    }

    /** Is the device token (from the X-Device-Token header) confirmed for this client? */
    public function isTrusted(Client $client, ?string $deviceToken): bool
    {
        if (! $deviceToken || ! preg_match('/^[A-Za-z0-9_-]{43}$/', $deviceToken)) {
            return false;
        }

        $device = ClientDevice::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('token_hash', hash('sha256', $deviceToken))
            ->where('expires_at', '>', now())
            ->first();

        $device?->forceFill(['last_used_at' => now()])->saveQuietly();

        return $device !== null;
    }

    /** Emails a new code (replacing any earlier one). Limited to 3 per 15 minutes per client. */
    public function sendCode(Client $client): void
    {
        $key = 'device-code:'.$client->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages([
                'code' => 'Too many codes sent. Please wait a few minutes and try again.',
            ]);
        }
        RateLimiter::hit($key, 15 * 60);

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $client->forceFill([
            'device_code_hash' => Hash::make($code),
            'device_code_expires_at' => now()->addMinutes(self::CODE_MINUTES),
            'device_code_attempts' => 0,
        ])->save();

        Mail::to($client->email)->queue(new DeviceCode($client, $code));
    }

    /** Checks the code; on success returns a new device token for the browser to keep. */
    public function verify(Client $client, string $code): string
    {
        $invalid = fn (string $message) => ValidationException::withMessages(['code' => $message]);

        if (! $client->device_code_hash || ! $client->device_code_expires_at?->isFuture()) {
            throw $invalid('This code has expired. Please ask for a new one.');
        }
        if ($client->device_code_attempts >= self::MAX_ATTEMPTS) {
            throw $invalid('Too many wrong codes. Please ask for a new one.');
        }
        if (! Hash::check($code, $client->device_code_hash)) {
            $client->increment('device_code_attempts');
            throw $invalid('That code is not right. Please check the email and try again.');
        }

        $client->forceFill(['device_code_hash' => null, 'device_code_expires_at' => null, 'device_code_attempts' => 0])->save();

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $device = new ClientDevice([
            'client_id' => $client->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::DEVICE_DAYS),
        ]);
        $device->coach_id = $client->coach_id;
        $device->save();

        return $token;
    }

    /** "j•••@gmail.com", so the client knows where to look without the page revealing the address. */
    public static function emailHint(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).'•••@'.$domain;
    }

    /**
     * An opaque value that identifies the client to their own browser, so it can
     * keep device tokens for more than one client apart (e.g. a shared tablet).
     */
    public static function scope(Client $client): string
    {
        return substr(hash_hmac('sha256', 'device-scope:'.$client->id, config('app.key')), 0, 16);
    }
}
