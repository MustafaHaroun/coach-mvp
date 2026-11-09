<?php

namespace App\Services\Billing;

use App\Models\Coach;

/**
 * Everything that talks to Stripe for a coach, behind one interface so the
 * billing rules can be tested without network calls (see FakeBillingGateway).
 */
interface BillingGateway
{
    /** A Stripe Checkout URL to start the subscription. */
    public function checkoutUrl(Coach $coach, string $interval, int $quantity, string $successUrl, string $cancelUrl): string;

    /** A Stripe customer portal URL (cards, invoices, cancel). */
    public function portalUrl(Coach $coach, string $returnUrl): string;

    /** Sets the subscription's seat quantity (prorated onto the next invoice). */
    public function updateQuantity(Coach $coach, int $quantity): void;

    /** Cancels the subscription straight away (used before deleting an account). */
    public function cancelNow(Coach $coach): void;

    /** Details for the billing page: renewal date, card, interval. Null when not subscribed. */
    public function subscriptionDetails(Coach $coach): ?array;
}
