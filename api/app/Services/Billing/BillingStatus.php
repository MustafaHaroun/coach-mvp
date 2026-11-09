<?php

namespace App\Services\Billing;

use App\Models\Coach;
use Carbon\CarbonImmutable;

/**
 * Where a coach's account stands, in one place:
 *
 *   trial      on the 14-day free trial (no card needed)
 *   active     paying (or a trial that started through Checkout)
 *   grace      a payment failed; still working for `grace_days`
 *   read_only  trial ended without a card, payment not fixed in time,
 *              or the subscription was cancelled and has ended.
 *              Data is kept for `retention_days`, then deleted.
 */
class BillingStatus
{
    public const TRIAL = 'trial';

    public const ACTIVE = 'active';

    public const GRACE = 'grace';

    public const READ_ONLY = 'read_only';

    /** @var array<int, array> per-run cache (the scheduler asks for many clients of the same coach) */
    private array $cache = [];

    public function isReadOnly(Coach $coach): bool
    {
        return $this->of($coach)['state'] === self::READ_ONLY;
    }

    /**
     * @return array{state:string, reason:?string, trial_ends_at:?string, grace_ends_at:?string,
     *               read_only_since:?string, deletes_at:?string, subscribed:bool}
     */
    public function of(Coach $coach): array
    {
        return $this->cache[$coach->id] ??= $this->compute($coach);
    }

    public function forget(Coach $coach): void
    {
        unset($this->cache[$coach->id]);
    }

    private function compute(Coach $coach): array
    {
        $now = CarbonImmutable::now();
        $subscription = $coach->subscriptions()->where('type', 'default')->latest('id')->first();
        $graceDays = (int) config('billing.grace_days');

        $result = fn (string $state, ?string $reason = null, ?CarbonImmutable $since = null, array $extra = []) => [
            'state' => $state,
            'reason' => $reason,
            'trial_ends_at' => $coach->trial_ends_at?->toIso8601String(),
            'grace_ends_at' => null,
            'read_only_since' => $since?->toIso8601String(),
            'deletes_at' => $since?->addDays((int) config('billing.retention_days'))->toIso8601String(),
            'subscribed' => $subscription !== null && ! $subscription->ended(),
            ...$extra,
        ];

        if ($subscription && ! $subscription->ended()) {
            $failedAt = $coach->payment_failed_at ? CarbonImmutable::instance($coach->payment_failed_at) : null;
            $unpaid = in_array($subscription->stripe_status, ['past_due', 'unpaid'], true) || $failedAt !== null;

            if ($unpaid && $subscription->stripe_status !== 'trialing') {
                $failedAt ??= CarbonImmutable::instance($subscription->updated_at);
                $graceEnds = $failedAt->addDays($graceDays);

                return $now->lt($graceEnds)
                    ? $result(self::GRACE, 'payment_failed', null, ['grace_ends_at' => $graceEnds->toIso8601String()])
                    : $result(self::READ_ONLY, 'payment_failed', $graceEnds);
            }

            if (in_array($subscription->stripe_status, ['incomplete', 'incomplete_expired'], true)) {
                // Checkout never completed: treat as not subscribed (fall through to the trial rules).
            } else {
                return $result(self::ACTIVE);
            }
        }

        if ($coach->trial_ends_at && $now->lt($coach->trial_ends_at)) {
            return $result(self::TRIAL);
        }

        if ($subscription && $subscription->ended()) {
            return $result(self::READ_ONLY, 'canceled', CarbonImmutable::instance($subscription->ends_at));
        }

        $trialEnded = $coach->trial_ends_at
            ? CarbonImmutable::instance($coach->trial_ends_at)
            : CarbonImmutable::instance($coach->created_at)->addDays((int) config('billing.trial_days'));

        return $result(self::READ_ONLY, 'trial_ended', $trialEnded);
    }
}
