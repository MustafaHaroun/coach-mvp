<?php

namespace App\Actions;

use App\Models\Client;
use App\Models\Coach;
use App\Services\Billing\BillingGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Permanently deletes a coach account and everything in it: every client
 * (with their files), reports, settings and the login. Used when a paused
 * account passes the retention period. The Stripe customer is kept (Stripe
 * keeps invoices for accounting); any subscription is cancelled first.
 */
class DeleteCoachAccount
{
    public function __construct(private DeleteClient $deleteClient, private BillingGateway $gateway) {}

    public function handle(Coach $coach): void
    {
        try {
            $this->gateway->cancelNow($coach);
        } catch (Throwable $e) {
            Log::warning('Could not cancel Stripe subscription before deleting account', ['coach_id' => $coach->id, 'error' => $e->getMessage()]);
        }

        Client::withoutGlobalScopes()->where('coach_id', $coach->id)->each(fn (Client $c) => $this->deleteClient->handle($c));
        Storage::deleteDirectory("coaches/{$coach->id}");

        DB::transaction(function () use ($coach) {
            DB::table('subscription_items')->whereIn('subscription_id', $coach->subscriptions()->pluck('id'))->delete();
            $coach->subscriptions()->delete();
            DB::table('sessions')->where('user_id', $coach->id)->delete();
            DB::table('password_reset_tokens')->where('email', $coach->email)->delete();
            $coach->delete(); // remaining rows cascade
        });
    }
}
