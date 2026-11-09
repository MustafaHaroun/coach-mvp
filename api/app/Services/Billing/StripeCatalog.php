<?php

namespace App\Services\Billing;

use App\Models\StripeObject;
use Laravel\Cashier\Cashier;
use RuntimeException;

/**
 * Creates the product, the two tiered prices (monthly, yearly) and the
 * customer portal configuration in Stripe from config/billing.php, and
 * remembers their IDs. Stripe prices can't be edited: when the amounts
 * change, `sync()` creates new prices (existing subscribers keep theirs).
 */
class StripeCatalog
{
    public function __construct(private BillingPlan $plan) {}

    public function priceId(string $interval): string
    {
        return StripeObject::where('key', "price.{$interval}")->value('stripe_id')
            ?? throw new RuntimeException('Stripe prices are not set up yet. Run: php artisan billing:sync-prices');
    }

    public function portalConfigurationId(): string
    {
        return StripeObject::where('key', 'portal')->value('stripe_id')
            ?? throw new RuntimeException('The Stripe customer portal is not set up yet. Run: php artisan billing:sync-prices');
    }

    /** @return list<string> what was created */
    public function sync(): array
    {
        $stripe = Cashier::stripe();
        $created = [];

        $product = StripeObject::where('key', 'product')->first();
        if (! $product) {
            $p = $stripe->products->create(['name' => config('billing.product_name').' coaching plan']);
            $product = StripeObject::create(['key' => 'product', 'stripe_id' => $p->id, 'fingerprint' => 'v1']);
            $created[] = "product {$p->id}";
        }

        foreach (BillingPlan::intervals() as $interval) {
            $fingerprint = $this->plan->fingerprint($interval);
            $existing = StripeObject::where('key', "price.{$interval}")->first();
            if ($existing && $existing->fingerprint === $fingerprint) {
                continue;
            }

            $a = $this->plan->amounts($interval);
            // Graduated tiers: tier 1 = flat base fee covering the included seats,
            // tier 2 = per extra seat. Stripe bills tier 1's flat fee even at quantity 0.
            $price = $stripe->prices->create([
                'product' => $product->stripe_id,
                'currency' => config('billing.currency'),
                'recurring' => ['interval' => $interval, 'usage_type' => 'licensed'],
                'billing_scheme' => 'tiered',
                'tiers_mode' => 'graduated',
                'tiers' => [
                    ['up_to' => $a['included_seats'], 'flat_amount' => $a['base_cents'], 'unit_amount' => 0],
                    ['up_to' => 'inf', 'unit_amount' => $a['extra_seat_cents']],
                ],
                'nickname' => ucfirst($interval).'ly: '.$fingerprint,
            ]);

            // Archive the price it replaces, so nobody new can subscribe to the old amounts or currency.
            // (Existing subscriptions on it keep working.)
            if ($existing) {
                $stripe->prices->update($existing->stripe_id, ['active' => false]);
                $created[] = "archived old {$interval}ly price {$existing->stripe_id}";
            }

            StripeObject::updateOrCreate(['key' => "price.{$interval}"], ['stripe_id' => $price->id, 'fingerprint' => $fingerprint]);
            $created[] = "{$interval}ly price {$price->id}";
        }

        // Customer portal: update card, see invoices, cancel at period end.
        // No plan or quantity changes: the quantity always follows the client count.
        if (! StripeObject::where('key', 'portal')->exists()) {
            $config = $stripe->billingPortal->configurations->create([
                'business_profile' => ['headline' => config('billing.product_name')],
                'features' => [
                    'payment_method_update' => ['enabled' => true],
                    'invoice_history' => ['enabled' => true],
                    'customer_update' => ['enabled' => true, 'allowed_updates' => ['email', 'address', 'tax_id']],
                    'subscription_cancel' => ['enabled' => true, 'mode' => 'at_period_end'],
                    'subscription_update' => ['enabled' => false],
                ],
            ]);
            StripeObject::create(['key' => 'portal', 'stripe_id' => $config->id, 'fingerprint' => 'v1']);
            $created[] = "portal configuration {$config->id}";
        }

        return $created;
    }
}
