<?php

namespace App\Services;

use App\Enums\CheckInStatus;
use App\Enums\ClientStatus;
use App\Enums\LinkPurpose;
use App\Mail\CheckInRequest;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\ReminderLog;
use App\Services\Billing\BillingStatus;
use App\Support\CheckInForm;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Runs every 15 minutes (see routes/console.php). Safe to run as often as you
 * like: unique keys on check_ins and reminder_log make every step happen once.
 *
 * 1. On a client's check-in day, from SEND_HOUR in the client's time zone,
 *    create that week's check-in and email the client a link.
 * 2. For pending check-ins, send reminders at the coach's offsets (default
 *    24h and 72h after the request). If several are overdue at once (e.g.
 *    the server was down), only one email is sent.
 * 3. Mark check-ins that were never filled in as missed once the next week's
 *    one is created, or a week after they were due.
 *
 * Only active, non-archived clients with a check-in day get check-ins.
 */
class CheckInScheduler
{
    public const SEND_HOUR = 8; // local time on the check-in day

    public const OPEN_DAYS = 7; // a check-in (and its links) stays open until the next one is due

    public function __construct(private ClientLinks $links, private BillingStatus $billing) {}

    /** @return array{created:int, reminded:int, missed:int} */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return [
            'missed' => $this->markMissed($now),
            'created' => $this->createDueCheckIns($now),
            'reminded' => $this->sendReminders($now),
        ];
    }

    private function createDueCheckIns(CarbonImmutable $now): int
    {
        $created = 0;

        Client::withoutGlobalScopes()
            ->with('coach')
            ->whereNull('archived_at')
            ->where('status', ClientStatus::Active)
            ->whereNotNull('check_in_day')
            ->chunkById(200, function ($clients) use ($now, &$created) {
                foreach ($clients as $client) {
                    if ($this->createCheckInIfDue($client, $now)) {
                        $created++;
                    }
                }
            });

        return $created;
    }

    private function createCheckInIfDue(Client $client, CarbonImmutable $now): bool
    {
        if ($this->billing->isReadOnly($client->coach)) {
            return false; // paused account: no check-ins
        }

        $local = $now->setTimezone($client->effectiveTimezone());
        $dueAt = $local->startOfDay()->setTime(self::SEND_HOUR, 0);

        if ($local->dayOfWeek !== $client->check_in_day || $local->lt($dueAt)) {
            return false;
        }

        $exists = CheckIn::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->whereDate('due_date', $local->toDateString())
            ->exists();
        if ($exists) {
            return false;
        }

        try {
            $this->open($client, $local->toDateString(), $dueAt);
        } catch (UniqueConstraintViolationException) {
            return false; // another run got there first
        }

        return true;
    }

    /**
     * Why the coach can't send a check-in right now, or null if they can.
     * Shown in the coach app next to the "Send check-in now" button.
     */
    public function cannotSendNowReason(Client $client, ?CarbonImmutable $now = null): ?string
    {
        $now ??= CarbonImmutable::now();
        $name = $client->firstName();

        if ($client->isArchived()) {
            return "Archived clients don't get check-ins.";
        }
        if ($client->status !== ClientStatus::Active) {
            return 'Only active clients get check-ins. Approve their intake or set their status to Active first.';
        }

        $open = CheckIn::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('status', CheckInStatus::Pending)
            ->exists();
        if ($open) {
            return "A check-in is already waiting for {$name}. Use \"Resend link\" to email it again.";
        }

        $today = $now->setTimezone($client->effectiveTimezone())->toDateString();
        $hasToday = CheckIn::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->whereDate('due_date', $today)
            ->exists();
        if ($hasToday) {
            return "{$name} already has a check-in today.";
        }

        return null;
    }

    /**
     * The coach sends this week's check-in now instead of waiting for the
     * schedule. The weekly schedule itself does not change. If today is the
     * scheduled day, the scheduled email is not sent again.
     *
     * @throws \DomainException when cannotSendNowReason() gives a reason
     */
    public function sendNow(Client $client, ?CarbonImmutable $now = null): CheckIn
    {
        $now ??= CarbonImmutable::now();
        $client->loadMissing('coach');

        if ($reason = $this->cannotSendNowReason($client, $now)) {
            throw new \DomainException($reason);
        }

        $local = $now->setTimezone($client->effectiveTimezone());

        try {
            return $this->open($client, $local->toDateString(), $now);
        } catch (UniqueConstraintViolationException) {
            throw new \DomainException("{$client->firstName()} already has a check-in today.");
        }
    }

    /**
     * When the scheduler will next send this client a check-in, or null if it won't
     * (no check-in day, not active, or archived).
     *
     * @return array{at: CarbonImmutable, today: bool}|null
     */
    public function nextScheduled(Client $client, ?CarbonImmutable $now = null): ?array
    {
        $now ??= CarbonImmutable::now();

        if ($client->check_in_day === null || $client->isArchived() || $client->status !== ClientStatus::Active) {
            return null;
        }

        $local = $now->setTimezone($client->effectiveTimezone());
        $daysAhead = ($client->check_in_day - $local->dayOfWeek + 7) % 7;
        $next = $local->startOfDay()->addDays($daysAhead)->setTime(self::SEND_HOUR, 0);

        // Today's has already been created (by the schedule or by hand): next week.
        if ($daysAhead === 0) {
            $createdToday = CheckIn::withoutGlobalScopes()
                ->where('client_id', $client->id)
                ->whereDate('due_date', $local->toDateString())
                ->exists();
            if ($createdToday) {
                $next = $next->addDays(7);
            }
        }

        return ['at' => $next, 'today' => $next->isSameDay($local)];
    }

    /** Creates a check-in, its link and the request email. Shared by the schedule and "send now". */
    private function open(Client $client, string $dueDate, CarbonImmutable $dueAt): CheckIn
    {
        [$checkIn, $url] = DB::transaction(function () use ($client, $dueDate, $dueAt) {
            // An earlier check-in that was never filled in.
            $this->closeOpenCheckIns($client);

            $checkIn = new CheckIn([
                'client_id' => $client->id,
                'due_date' => $dueDate,
                'due_at' => $dueAt->utc(),
                // The form as it is today; later edits by the coach don't change this check-in.
                'form' => CheckInForm::forCoach($client->coach),
            ]);
            $checkIn->coach_id = $client->coach_id;
            $checkIn->save();

            // The email opens the client's personal page, where the check-in is on the to-do list.
            $url = $this->links->home($client);

            $this->log($checkIn, 'request', 0);

            return [$checkIn, $url];
        });

        $checkIn->setRelation('client', $client);
        Mail::to($client->email)->queue(new CheckInRequest($checkIn, $url));

        return $checkIn;
    }

    private function sendReminders(CarbonImmutable $now): int
    {
        $sent = 0;

        CheckIn::withoutGlobalScopes()
            ->with(['client' => fn ($q) => $q->withoutGlobalScopes()->with('coach')])
            ->where('status', CheckInStatus::Pending)
            ->where('due_at', '<=', $now)
            ->chunkById(200, function ($checkIns) use ($now, &$sent) {
                foreach ($checkIns as $checkIn) {
                    if ($this->remindIfDue($checkIn, $now)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    private function remindIfDue(CheckIn $checkIn, CarbonImmutable $now): bool
    {
        $client = $checkIn->client;
        if ($client->isArchived() || $client->status !== ClientStatus::Active || $this->billing->isReadOnly($client->coach)) {
            return false;
        }

        $dueAt = CarbonImmutable::instance($checkIn->due_at);
        $closesAt = $dueAt->addDays(self::OPEN_DAYS);

        $passed = collect($client->coach->reminderOffsets())
            ->filter(fn (int $hours) => $now->gte($dueAt->addHours($hours)) && $now->lt($closesAt))
            ->sort()
            ->values();
        if ($passed->isEmpty()) {
            return false;
        }

        $alreadyLogged = ReminderLog::withoutGlobalScopes()
            ->where('check_in_id', $checkIn->id)
            ->where('kind', 'reminder')
            ->pluck('offset_hours');

        $newOffsets = $passed->diff($alreadyLogged);
        if ($newOffsets->isEmpty()) {
            return false;
        }

        // Log every overdue offset, but send a single email.
        $claimed = 0;
        foreach ($newOffsets as $hours) {
            $claimed += $this->log($checkIn, 'reminder', $hours);
        }
        if ($claimed === 0) {
            return false; // another run claimed them
        }

        $url = $this->links->home($client);
        Mail::to($client->email)->queue(new CheckInRequest($checkIn, $url, isReminder: true));

        return true;
    }

    private function markMissed(CarbonImmutable $now): int
    {
        $stale = CheckIn::withoutGlobalScopes()
            ->where('status', CheckInStatus::Pending)
            ->where('due_at', '<=', $now->subDays(self::OPEN_DAYS))
            ->get();

        foreach ($stale as $checkIn) {
            $this->markAsMissed($checkIn);
        }

        return $stale->count();
    }

    private function closeOpenCheckIns(Client $client): void
    {
        CheckIn::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('status', CheckInStatus::Pending)
            ->get()
            ->each(fn (CheckIn $checkIn) => $this->markAsMissed($checkIn));
    }

    private function markAsMissed(CheckIn $checkIn): void
    {
        $checkIn->update(['status' => CheckInStatus::Missed]);
        $checkIn->links()->withoutGlobalScopes()->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /** Returns 1 if this call recorded the email, 0 if it was already recorded. */
    private function log(CheckIn $checkIn, string $kind, int $offsetHours): int
    {
        return ReminderLog::withoutGlobalScopes()->insertOrIgnore([
            'coach_id' => $checkIn->coach_id,
            'client_id' => $checkIn->client_id,
            'check_in_id' => $checkIn->id,
            'kind' => $kind,
            'offset_hours' => $offsetHours,
            'sent_at' => now(),
        ]);
    }
}
