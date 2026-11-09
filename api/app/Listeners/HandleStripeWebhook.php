<?php

namespace App\Listeners;

use App\Jobs\SyncSeats;
use App\Mail\PaymentFailed;
use App\Models\Coach;
use App\Services\Billing\BillingNotices;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Our part of Stripe's webhooks. (Cashier itself keeps the subscriptions table
 * in sync from customer.subscription.created / updated / deleted.)
 *
 *   invoice.payment_failed      start the grace period and tell the coach
 *   invoice.payment_succeeded   end it
 *   invoice.paid                end it
 *   invoice.upcoming            make sure the seat count is right before renewal
 */
class HandleStripeWebhook
{
    public function __construct(private BillingNotices $notices) {}

    public function handle(WebhookReceived $event): void
    {
        $object = $event->payload['data']['object'] ?? [];
        $coach = isset($object['customer']) ? Coach::where('stripe_id', $object['customer'])->first() : null;
        if (! $coach) {
            return;
        }

        match ($event->payload['type'] ?? null) {
            'invoice.payment_failed' => $this->paymentFailed($coach),
            'invoice.payment_succeeded', 'invoice.paid' => $coach->forceFill(['payment_failed_at' => null])->save(),
            'invoice.upcoming' => SyncSeats::dispatch($coach->id),
            default => null,
        };
    }

    private function paymentFailed(Coach $coach): void
    {
        if ($coach->payment_failed_at === null) {
            $coach->forceFill(['payment_failed_at' => now()])->save();
        }

        // One email per failure episode (Stripe retries the payment several times).
        $this->notices->once($coach, 'payment_failed', $coach->payment_failed_at->toDateString(),
            fn () => Mail::to($coach->email)->queue(new PaymentFailed($coach)));
    }
}
