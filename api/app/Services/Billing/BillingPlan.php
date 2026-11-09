<?php

namespace App\Services\Billing;

/**
 * The one paid plan, from config/billing.php: a base price including N seats,
 * plus a price per extra seat. Annual = `annual_months_charged` x monthly.
 */
class BillingPlan
{
    public const MONTH = 'month';

    public const YEAR = 'year';

    public static function intervals(): array
    {
        return [self::MONTH, self::YEAR];
    }

    /** @return array{base_cents:int, included_seats:int, extra_seat_cents:int} */
    public function amounts(string $interval): array
    {
        $multiplier = $interval === self::YEAR ? (int) config('billing.annual_months_charged') : 1;

        return [
            'base_cents' => (int) config('billing.base_price_cents') * $multiplier,
            'included_seats' => (int) config('billing.included_seats'),
            'extra_seat_cents' => (int) config('billing.extra_seat_cents') * $multiplier,
        ];
    }

    /** What a coach with this many seats pays per interval. */
    public function quote(int $seats, string $interval): array
    {
        $a = $this->amounts($interval);
        $extraSeats = max(0, $seats - $a['included_seats']);

        return [
            'interval' => $interval,
            'seats' => $seats,
            'included_seats' => $a['included_seats'],
            'extra_seats' => $extraSeats,
            'base_cents' => $a['base_cents'],
            'extra_seat_cents' => $a['extra_seat_cents'],
            'total_cents' => $a['base_cents'] + $extraSeats * $a['extra_seat_cents'],
            'currency' => config('billing.currency'),
        ];
    }

    /** Stripe quantity for a seat count. The base fee covers 0 and 1 alike; Checkout needs at least 1. */
    public static function quantityFor(int $seats): int
    {
        return max(1, $seats);
    }

    /** Identifies a price configuration, so changed amounts create new Stripe prices. */
    public function fingerprint(string $interval): string
    {
        return implode(':', [config('billing.currency'), $interval, ...array_values($this->amounts($interval))]);
    }
}
