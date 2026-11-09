<?php

namespace App\Services;

use App\Enums\CheckInStatus;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\IntakeResponse;
use App\Support\CheckInForm;

/**
 * What the client sees on their personal page: a to-do list of forms to fill
 * in, recently finished ones (ticked), and when the next check-in is due.
 */
class ClientHome
{
    /** Finished items stay on the list (ticked) for this many days. */
    public const DONE_VISIBLE_DAYS = 7;

    public function __construct(private CheckInScheduler $scheduler) {}

    /** The intake is on the to-do list from when the coach asks for it until one is submitted. */
    public function intakeIsDue(Client $client): bool
    {
        if (! $client->intake_requested_at) {
            return false;
        }

        return ! IntakeResponse::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('created_at', '>=', $client->intake_requested_at)
            ->exists();
    }

    /** The check-in waiting for the client, if any (there is never more than one). */
    public function openCheckIn(Client $client): ?CheckIn
    {
        return CheckIn::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('status', CheckInStatus::Pending)
            ->latest('due_date')
            ->first();
    }

    /**
     * @return list<array{key:string, kind:string, title:string, description:string, status:string, due_date?:string, done_at?:string}>
     *         to-do items first, then recently finished ones
     */
    public function tasks(Client $client): array
    {
        $todo = [];
        $done = [];
        $recent = now()->subDays(self::DONE_VISIBLE_DAYS);

        if ($this->intakeIsDue($client)) {
            $todo[] = [
                'key' => 'intake',
                'kind' => 'intake',
                'title' => 'Intake form',
                'description' => 'Your goals, health and food preferences. About 5 minutes.',
                'status' => 'todo',
            ];
        } else {
            $lastIntake = IntakeResponse::withoutGlobalScopes()->where('client_id', $client->id)->latest()->first();
            if ($lastIntake && $lastIntake->created_at->gte($recent)) {
                $done[] = [
                    'key' => 'intake',
                    'kind' => 'intake',
                    'title' => 'Intake form',
                    'description' => 'Sent to your coach.',
                    'status' => 'done',
                    'done_at' => $lastIntake->created_at->toIso8601String(),
                ];
            }
        }

        if ($open = $this->openCheckIn($client)) {
            $todo[] = [
                'key' => 'check_in',
                'kind' => 'check_in',
                'title' => 'Weekly check-in',
                'description' => 'Your weight, how the week went'.($this->asksForPhotos($open) ? ' and progress photos.' : '.'),
                'status' => 'todo',
                'due_date' => $open->due_date->toDateString(),
            ];
        }

        $lastCheckIn = CheckIn::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->whereIn('status', [CheckInStatus::Submitted, CheckInStatus::Reviewed])
            ->where('submitted_at', '>=', $recent)
            ->latest('submitted_at')
            ->first();
        if ($lastCheckIn) {
            $done[] = [
                'key' => 'check_in_done',
                'kind' => 'check_in',
                'title' => 'Weekly check-in',
                'description' => $lastCheckIn->status === CheckInStatus::Reviewed ? 'Reviewed by your coach.' : 'Sent to your coach.',
                'status' => 'done',
                'due_date' => $lastCheckIn->due_date->toDateString(),
                'done_at' => $lastCheckIn->submitted_at->toIso8601String(),
            ];
        }

        return [...$todo, ...$done];
    }

    /** The next scheduled check-in, as "2026-11-14" in the client's time zone, or null. */
    public function nextCheckInDate(Client $client): ?string
    {
        $next = $this->scheduler->nextScheduled($client);

        return $next ? $next['at']->toDateString() : null;
    }

    private function asksForPhotos(CheckIn $checkIn): bool
    {
        return CheckInForm::enabledPoses(CheckInForm::ofCheckIn($checkIn->form)) !== [];
    }
}
