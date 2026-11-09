<?php

namespace App\Services;

use App\Enums\LinkPurpose;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\ClientLink;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Creates and checks the personal links clients open (no accounts).
 *
 * - The token is 32 random bytes (256 bits), base64url encoded (43 chars).
 * - Only its SHA-256 hash is stored, so a database leak does not leak working links.
 * - Each link belongs to one client and one purpose, and expires.
 * - The plain token exists only in the URL returned by create() and in the
 *   email sent to the client (queued mail payloads are encrypted).
 */
class ClientLinks
{
    public const INTAKE_DAYS = 14;

    /** A home link stays valid as long as it is opened at least once every 60 days. */
    public const HOME_IDLE_DAYS = 60;

    public function create(
        Client $client,
        LinkPurpose $purpose,
        CarbonInterface $expiresAt,
        ?CheckIn $checkIn = null,
    ): string {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $link = new ClientLink([
            'client_id' => $client->id,
            'purpose' => $purpose,
            'check_in_id' => $checkIn?->id,
            'token_hash' => self::hash($token),
            'expires_at' => CarbonImmutable::instance($expiresAt)->utc(), // stored as UTC
        ]);
        $link->coach_id = $client->coach_id;
        $link->save();

        return $purpose === LinkPurpose::Home ? $this->homeUrl($token) : $this->url($token);
    }

    /** A fresh link to the client's personal page. Older ones keep working. */
    public function home(Client $client): string
    {
        return $this->create($client, LinkPurpose::Home, now()->addDays(self::HOME_IDLE_DAYS));
    }

    /** Turns off every link and confirmed device for this client ("Revoke all links"). */
    public function revokeEverything(Client $client): void
    {
        ClientLink::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        ClientDevice::withoutGlobalScopes()->where('client_id', $client->id)->delete();
    }

    /**
     * Finds the usable link for a token, or null. Every failure (malformed,
     * unknown, expired, revoked, archived client) looks the same to the caller.
     */
    public function resolve(string $token, ?LinkPurpose $purpose = null): ?ClientLink
    {
        if (! preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }

        $link = ClientLink::withoutGlobalScopes()
            ->usable()
            ->where('token_hash', self::hash($token))
            ->with(['client' => fn ($q) => $q->withoutGlobalScopes()->with('coach')])
            ->first();

        if (! $link || ! $link->client || $link->client->isArchived()) {
            return null;
        }

        if ($purpose !== null && $link->purpose !== $purpose) {
            return null;
        }

        $link->forceFill([
            'last_used_at' => now(),
            // Home links slide: each visit pushes the expiry 60 days ahead.
            ...($link->purpose === LinkPurpose::Home ? ['expires_at' => now()->addDays(self::HOME_IDLE_DAYS)] : []),
        ])->saveQuietly();

        return $link;
    }

    /** Makes every open link of this kind stop working (used by "send a fresh link" and after submitting). */
    public function revoke(Client $client, LinkPurpose $purpose, ?CheckIn $checkIn = null): void
    {
        ClientLink::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('purpose', $purpose)
            ->when($checkIn, fn ($q) => $q->where('check_in_id', $checkIn->id))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function url(string $token): string
    {
        return rtrim(config('app.client_app_url'), '/').'/l/'.$token;
    }

    public function homeUrl(string $token): string
    {
        return rtrim(config('app.client_app_url'), '/').'/h/'.$token;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
