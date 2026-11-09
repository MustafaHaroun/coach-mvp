<?php

namespace App\Services\Billing;

use App\Models\Coach;

class CashierBillingGateway implements BillingGateway
{
    public function __construct(private StripeCatalog $catalog) {}

    public function checkoutUrl(Coach $coach, string $interval, int $quantity, string $successUrl, string $cancelUrl): string
    {
        $builder = $coach->newSubscription('default', $this->catalog->priceId($interval))->quantity($quantity);

        // Subscribing during the free trial: nothing is charged until the trial ends.
        if ($coach->trial_ends_at?->isFuture()) {
            $builder->trialUntil($coach->trial_ends_at);
        }

        return $builder->checkout([
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ], [
            'name' => $coach->business_name ?: $coach->name,
            'email' => $coach->email,
        ])->url;
    }

    public function portalUrl(Coach $coach, string $returnUrl): string
    {
        $coach->createOrGetStripeCustomer(['name' => $coach->business_name ?: $coach->name, 'email' => $coach->email]);

        return $coach->billingPortalUrl($returnUrl, ['configuration' => $this->catalog->portalConfigurationId()]);
    }

    public function updateQuantity(Coach $coach, int $quantity): void
    {
        $subscription = $coach->subscription('default');
        if (! $subscription || $subscription->ended() || $subscription->hasIncompletePayment()) {
            return;
        }
        if ((int) $subscription->quantity !== $quantity) {
            // Stripe's default: the difference is prorated onto the next invoice.
            $subscription->updateQuantity($quantity);
        }
    }

    public function cancelNow(Coach $coach): void
    {
        $subscription = $coach->subscription('default');
        if ($subscription && ! $subscription->ended()) {
            $subscription->cancelNow();
        }
    }

    public function subscriptionDetails(Coach $coach): ?array
    {
        $subscription = $coach->subscription('default');
        if (! $subscription || $subscription->ended()) {
            return null;
        }

        // Checkout saves the card on the subscription (not as the customer's default).
        $stripe = $subscription->asStripeSubscription(['default_payment_method']);
        $item = $stripe->items->data[0] ?? null;
        $periodEnd = $item->current_period_end ?? $stripe->current_period_end ?? null;
        $card = $stripe->default_payment_method->card ?? null;

        return [
            'status' => $stripe->status,
            'interval' => $item?->price?->recurring?->interval,
            'renews_at' => $periodEnd ? date(DATE_ATOM, $periodEnd) : null,
            'cancel_at_period_end' => (bool) $stripe->cancel_at_period_end,
            'card_last_four' => $card->last4 ?? $coach->pm_last_four,
            'card_brand' => $card->brand ?? $coach->pm_type,
            'currency' => config('billing.currency'),
        ];
    }
}
