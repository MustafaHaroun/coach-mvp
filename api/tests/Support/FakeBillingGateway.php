<?php

namespace Tests\Support;

use App\Models\Coach;
use App\Services\Billing\BillingGateway;

/** Records what would be sent to Stripe, so billing rules can be tested offline. */
class FakeBillingGateway implements BillingGateway
{
    public array $checkouts = [];

    public array $quantities = [];

    public array $cancelled = [];

    public function checkoutUrl(Coach $coach, string $interval, int $quantity, string $successUrl, string $cancelUrl): string
    {
        $this->checkouts[] = compact('interval', 'quantity', 'successUrl', 'cancelUrl') + ['coach_id' => $coach->id];

        return 'https://checkout.stripe.test/session';
    }

    public function portalUrl(Coach $coach, string $returnUrl): string
    {
        return 'https://billing.stripe.test/portal?return='.urlencode($returnUrl);
    }

    public function updateQuantity(Coach $coach, int $quantity): void
    {
        $this->quantities[] = $quantity;
    }

    public function cancelNow(Coach $coach): void
    {
        $this->cancelled[] = $coach->id;
    }

    public function subscriptionDetails(Coach $coach): ?array
    {
        return ['status' => 'active', 'interval' => 'month', 'renews_at' => now()->addMonth()->toIso8601String(),
            'cancel_at_period_end' => false, 'card_last_four' => '4242', 'card_brand' => 'visa', 'currency' => 'usd'];
    }
}
