<?php

namespace App\Jobs;

use App\Models\Coach;
use App\Services\Billing\BillingGateway;
use App\Services\Billing\BillingPlan;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sets the Stripe quantity to the coach's number of non-archived clients.
 * Runs after clients are added, archived, unarchived or deleted, and before
 * each renewal (invoice.upcoming). Unique per coach: several changes in a row
 * become one update, which reads the count when it runs.
 */
class SyncSeats implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $uniqueFor = 60;

    public function __construct(public int $coachId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->coachId;
    }

    public function handle(BillingGateway $gateway): void
    {
        $coach = Coach::find($this->coachId);
        if ($coach && $coach->subscribed('default')) {
            $gateway->updateQuantity($coach, BillingPlan::quantityFor($coach->seatCount()));
        }
    }
}
