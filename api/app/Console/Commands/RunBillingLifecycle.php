<?php

namespace App\Console\Commands;

use App\Actions\DeleteCoachAccount;
use App\Mail\AccountDeleted;
use App\Mail\AccountWillBeDeleted;
use App\Mail\TrialEnding;
use App\Models\Coach;
use App\Services\Billing\BillingNotices;
use App\Services\Billing\BillingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Runs hourly. Idempotent: every email is recorded in billing_notices.
 *  - Trial reminders: 3 days before the trial ends, and on its last day.
 *  - Paused accounts: warnings 7 days and 1 day before deletion, then deletion.
 */
class RunBillingLifecycle extends Command
{
    protected $signature = 'billing:run';

    protected $description = 'Trial reminders, deletion warnings, and deleting accounts paused for too long';

    public function handle(BillingStatus $billing, BillingNotices $notices, DeleteCoachAccount $deleteAccount): int
    {
        $now = CarbonImmutable::now();
        $counts = ['reminders' => 0, 'warnings' => 0, 'deleted' => 0];

        Coach::query()->orderBy('id')->each(function (Coach $coach) use ($billing, $notices, $deleteAccount, $now, &$counts) {
            $status = $billing->of($coach);

            if ($status['state'] === BillingStatus::TRIAL && ! $status['subscribed']) {
                $endsAt = CarbonImmutable::parse($status['trial_ends_at']);
                // The most specific reminder that's due: "last day" (0) beats "3 days left".
                $due = $this->smallestPassed(config('billing.trial_reminder_days'), $endsAt, $now, lastDayAsOne: true);
                if ($due !== null) {
                    $counts['reminders'] += (int) $notices->once($coach, "trial_{$due}", $endsAt->toDateString(),
                        fn () => Mail::to($coach->email)->queue(new TrialEnding($coach, $endsAt)));
                }
            }

            if ($status['state'] === BillingStatus::READ_ONLY) {
                $deletesAt = CarbonImmutable::parse($status['deletes_at']);

                if ($now->gte($deletesAt)) {
                    $email = $coach->email;
                    $name = $coach->name;
                    $deleteAccount->handle($coach);
                    Mail::to($email)->queue(new AccountDeleted($name));
                    $counts['deleted']++;

                    return;
                }

                $due = $this->smallestPassed(config('billing.deletion_warning_days'), $deletesAt, $now);
                if ($due !== null) {
                    $counts['warnings'] += (int) $notices->once($coach, "deletion_{$due}", $status['read_only_since'],
                        fn () => Mail::to($coach->email)->queue(new AccountWillBeDeleted($coach, $deletesAt)));
                }
            }
        });

        $this->info("Trial reminders {$counts['reminders']}, deletion warnings {$counts['warnings']}, accounts deleted {$counts['deleted']}.");

        return self::SUCCESS;
    }

    /**
     * Of the "N days before $deadline" thresholds, the smallest one we're past
     * (so a late run sends only the most relevant email). 0 means the last day.
     */
    private function smallestPassed(array $daysBefore, CarbonImmutable $deadline, CarbonImmutable $now, bool $lastDayAsOne = false): ?int
    {
        $passed = collect($daysBefore)
            ->filter(fn (int $d) => $now->gte($deadline->subDays($d === 0 && $lastDayAsOne ? 1 : $d)))
            ->sort()
            ->values();

        return $passed->first();
    }
}
