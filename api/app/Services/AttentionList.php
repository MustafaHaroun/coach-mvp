<?php

namespace App\Services;

use App\Enums\CheckInStatus;
use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Models\AttentionDismissal;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\Suggestion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The coach's home screen: active clients who need attention, and why.
 *
 *   missed_check_in  a check-in still unanswered N hours after it was sent
 *                    (default 48), or the latest check-in was missed
 *   weight_stalled   for fat-loss / muscle-gain clients: weight moved less than
 *                    X kg in the right direction over the last 2 weeks (default 0.3)
 *   low_adherence    the latest check-in's adherence is below N/10 (default 6)
 *
 * Calculated live from the latest data. "Mark as handled" hides a flag until
 * something newer happens (e.g. the next check-in comes in).
 */
class AttentionList
{
    public const DEFAULTS = [
        'missed_check_in_hours' => 48,
        'weight_stall_kg' => 0.3,
        'low_adherence_below' => 6,
    ];

    public const STALL_DAYS = 14;

    public static function settingsFor(Coach $coach): array
    {
        return array_replace(self::DEFAULTS, $coach->attention_settings ?? []);
    }

    /** @return list<array{client: array, flags: list<array>}> most flags first, then the oldest problem first */
    public function forCoach(Coach $coach, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $settings = self::settingsFor($coach);

        $clients = Client::withoutGlobalScopes()
            ->where('coach_id', $coach->id)
            ->whereNull('archived_at')
            ->where('status', ClientStatus::Active)
            ->orderBy('name')
            ->get();

        $checkIns = CheckIn::withoutGlobalScopes()
            ->whereIn('client_id', $clients->pluck('id'))
            ->where('due_date', '>=', $now->subDays(60)->toDateString())
            ->orderByDesc('due_date')
            ->get()
            ->groupBy('client_id');

        $suggestions = Suggestion::withoutGlobalScopes()
            ->whereIn('client_id', $clients->pluck('id'))
            ->where('status', 'pending')
            ->get()
            ->keyBy('client_id');

        $dismissals = AttentionDismissal::withoutGlobalScopes()
            ->whereIn('client_id', $clients->pluck('id'))
            ->get()
            ->groupBy('client_id');

        return $clients
            ->map(function (Client $client) use ($checkIns, $dismissals, $suggestions, $settings, $now) {
                $history = $checkIns->get($client->id, collect());
                $dismissed = $dismissals->get($client->id, collect())->keyBy('reason');

                $flags = collect([
                    $this->missedCheckIn($history, $settings, $now),
                    $this->weightStalled($client, $history, $settings),
                    $this->lowAdherence($history, $settings),
                ])
                    ->filter()
                    // "Handled" hides a flag until its data is newer than when it was handled.
                    ->reject(fn (array $flag) => ($d = $dismissed->get($flag['reason']))
                        && $d->dismissed_at->gte($flag['since']))
                    ->map(fn (array $flag) => [...$flag, 'since' => $flag['since']->toIso8601String()])
                    ->values();

                // A suggestion waiting for approval (approve or dismiss it on the client page).
                if ($s = $suggestions->get($client->id)) {
                    $flags->push([
                        'reason' => 'target_suggestion',
                        'since' => $s->created_at->toIso8601String(),
                        'check_in_id' => $s->check_in_id,
                        'detail' => [
                            'from_calories' => $s->current['calories'],
                            'to_calories' => $s->proposed['calories'],
                            'rule' => $s->rule,
                        ],
                    ]);
                }

                return $flags->isEmpty() ? null : [
                    'client' => ['id' => $client->id, 'name' => $client->name, 'goal' => $client->goal],
                    'flags' => $flags->all(),
                ];
            })
            ->filter()
            ->sortBy([
                fn ($a, $b) => count($b['flags']) <=> count($a['flags']),
                fn ($a, $b) => min(array_column($a['flags'], 'since')) <=> min(array_column($b['flags'], 'since')),
            ])
            ->values()
            ->all();
    }

    public function markHandled(Client $client, string $reason): void
    {
        $dismissal = AttentionDismissal::withoutGlobalScopes()->firstOrNew([
            'client_id' => $client->id,
            'reason' => $reason,
        ]);
        $dismissal->coach_id = $client->coach_id;
        $dismissal->dismissed_at = now();
        $dismissal->save();
    }

    private function missedCheckIn(Collection $history, array $settings, CarbonInterface $now): ?array
    {
        $latest = $history->first();
        if (! $latest) {
            return null;
        }

        $overdueSince = $latest->due_at->copy()->addHours((int) $settings['missed_check_in_hours']);
        $unanswered = ($latest->status === CheckInStatus::Pending && $now->gte($overdueSince))
            || $latest->status === CheckInStatus::Missed;

        if (! $unanswered) {
            return null;
        }

        return [
            'reason' => 'missed_check_in',
            'since' => $latest->due_at,
            'check_in_id' => $latest->id,
            'can_resend' => $latest->status === CheckInStatus::Pending,
            'detail' => [
                'due_date' => $latest->due_date->toDateString(),
                'hours' => (int) $latest->due_at->diffInHours($now, true),
                'status' => $latest->status,
            ],
        ];
    }

    private function weightStalled(Client $client, Collection $history, array $settings): ?array
    {
        $direction = match ($client->goal) {
            ClientGoal::LoseFat => -1,
            ClientGoal::BuildMuscle => 1,
            default => null,
        };
        if ($direction === null) {
            return null; // maintaining weight: a flat line is the goal
        }

        $weighIns = $history->filter(fn (CheckIn $c) => $c->weight_kg !== null)->values();
        $latest = $weighIns->first();
        if (! $latest) {
            return null;
        }

        // The oldest weigh-in within the last 2 weeks (needs at least ~2 weeks between them).
        $windowStart = $latest->due_date->copy()->subDays(self::STALL_DAYS);
        $earliest = $weighIns->filter(fn (CheckIn $c) => $c->due_date->gte($windowStart))->last();
        if (! $earliest || $earliest->is($latest) || $earliest->due_date->diffInDays($latest->due_date) < self::STALL_DAYS - 1) {
            return null;
        }

        $change = (float) $latest->weight_kg - (float) $earliest->weight_kg;
        if ($change * $direction >= (float) $settings['weight_stall_kg']) {
            return null; // moving the right way
        }

        return [
            'reason' => 'weight_stalled',
            'since' => $latest->submitted_at ?? $latest->due_at,
            'check_in_id' => $latest->id,
            'detail' => [
                'from_kg' => (float) $earliest->weight_kg,
                'to_kg' => (float) $latest->weight_kg,
                'from_date' => $earliest->due_date->toDateString(),
                'to_date' => $latest->due_date->toDateString(),
            ],
        ];
    }

    private function lowAdherence(Collection $history, array $settings): ?array
    {
        $latest = $history->first(fn (CheckIn $c) => in_array($c->status, [CheckInStatus::Submitted, CheckInStatus::Reviewed], true));
        if (! $latest || $latest->adherence === null || $latest->adherence >= (int) $settings['low_adherence_below']) {
            return null;
        }

        return [
            'reason' => 'low_adherence',
            'since' => $latest->submitted_at ?? $latest->due_at,
            'check_in_id' => $latest->id,
            'detail' => ['adherence' => $latest->adherence, 'due_date' => $latest->due_date->toDateString()],
        ];
    }
}
