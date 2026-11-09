<?php

/*
| One paid plan: a monthly base price that includes some client seats, plus a
| price per extra seat. A seat is one non-archived client. Annual billing
| charges `annual_months_charged` months for 12. All amounts are in cents and
| are NOT hardcoded anywhere else: change them here (or in .env), then run
| `php artisan billing:sync-prices` to create matching prices in Stripe.
*/
return [
    'currency' => env('CASHIER_CURRENCY', 'cad'),
    'product_name' => env('BILLING_PRODUCT_NAME', env('APP_NAME', 'Coach')),

    'base_price_cents' => (int) env('BILLING_BASE_PRICE_CENTS', 2900),
    'included_seats' => (int) env('BILLING_INCLUDED_SEATS', 15),
    'extra_seat_cents' => (int) env('BILLING_EXTRA_SEAT_CENTS', 150),
    'annual_months_charged' => (int) env('BILLING_ANNUAL_MONTHS_CHARGED', 10),

    'trial_days' => 14,
    // After a failed payment the account keeps working this long, then becomes read-only.
    'grace_days' => 7,
    // A read-only (paused) account's data is deleted after this many days, with warnings first.
    'retention_days' => 30,
    'deletion_warning_days' => [7, 1],
    'trial_reminder_days' => [3, 0],
];
