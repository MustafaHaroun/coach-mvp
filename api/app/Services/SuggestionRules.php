<?php

namespace App\Services;

use App\Enums\CheckInStatus;
use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\Suggestion;
use App\Models\Target;
use App\Services\Billing\BillingStatus;
use Illuminate\Support\Collection;

/**
 * Simple rules that propose a calorie change after a check-in comes in.
 * A suggestion only waits for the coach: nothing changes for the client
 * until the coach approves it (App\Services\Targets).
 *
 * Safety:
 * - No suggestions at all until the coach has set their minimum calories
 *   and minimum fat. A suggestion never goes below them.
 * - Nothing within 14 days of the last target change (let it work first).
 * - "Not moving" rules only fire when adherence averaged 7+ (no cutting
 *   calories for someone who isn't following the plan).
 * - Calories change through carbs first, then fat; protein stays the same.
 */
class SuggestionRules
{
    public const WINDOW_DAYS = 14;

    public const COOLDOWN_DAYS = 14;

    public const DEFAULTS = [
        'fat_loss_stall' => ['enabled' => true, 'max_loss_kg' => 0.25, 'min_adherence' => 7, 'calories' => -150],
        'fat_loss_fast' => ['enabled' => true, 'max_pct_per_week' => 1.0, 'calories' => 100],
        'gain_stall' => ['enabled' => true, 'min_gain_kg' => 0.1, 'min_adherence' => 7, 'calories' => 100],
        'gain_fast' => ['enabled' => true, 'max_pct_per_week' => 0.5, 'calories' => -100],
    ];

    public static function settingsFor(Coach $coach): array
    {
        return array_replace_recursive(self::DEFAULTS, $coach->suggestion_rules ?? []);
    }

    public static function minimumsSet(Coach $coach): bool
    {
        return $coach->min_calories !== null && $coach->min_fat_g !== null;
    }

    /** Checks the rules for one client; creates (or replaces) a pending suggestion when one matches. */
    public function evaluate(Client $client, ?CheckIn $trigger = null): ?Suggestion
    {
        $client->loadMissing('coach');
        $coach = $client->coach;

        if (! self::minimumsSet($coach) || $client->status !== ClientStatus::Active || $client->isArchived()
            || app(BillingStatus::class)->isReadOnly($coach)) {
            return null;
        }

        $target = Target::withoutGlobalScopes()->where('client_id', $client->id)->latest('approved_at')->latest('id')->first();
        if (! $target || $target->approved_at->gt(now()->subDays(self::COOLDOWN_DAYS))) {
            return null;
        }

        $trend = $this->trend($client);
        if (! $trend) {
            return null;
        }

        $match = $this->match($client->goal, $trend, self::settingsFor($coach));
        if (! $match) {
            return null;
        }

        [$proposed, $hitMinimum] = $this->apply($target, $match['calories'], $coach);
        if ($proposed['calories'] === $target->calories) {
            return null; // already at the minimum: nothing to suggest
        }

        // One open suggestion per client: a newer one replaces it.
        Suggestion::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('status', 'pending')
            ->update(['status' => 'superseded', 'decided_at' => now()]);

        $suggestion = new Suggestion([
            'client_id' => $client->id,
            'check_in_id' => $trigger?->id,
            'rule' => $match['rule'],
            'current' => $this->values($target),
            'proposed' => $proposed,
            'reason' => $trend + ['goal' => $client->goal->value],
            'hit_minimum' => $hitMinimum,
        ]);
        $suggestion->coach_id = $client->coach_id;
        $suggestion->save();

        return $suggestion;
    }

    /** Weight change over about the last 2 weeks, and average adherence then. */
    private function trend(Client $client): ?array
    {
        /** @var Collection<int, CheckIn> $weighIns newest first */
        $weighIns = CheckIn::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->whereIn('status', [CheckInStatus::Submitted, CheckInStatus::Reviewed])
            ->whereNotNull('weight_kg')
            ->orderByDesc('due_date')
            ->limit(10)
            ->get();

        $latest = $weighIns->first();
        if (! $latest) {
            return null;
        }

        $window = $weighIns->filter(fn (CheckIn $c) => $c->due_date->gte($latest->due_date->copy()->subDays(self::WINDOW_DAYS)));
        $earliest = $window->last();
        $days = $earliest->due_date->diffInDays($latest->due_date);
        if ($days < self::WINDOW_DAYS - 1) {
            return null; // not enough history yet
        }

        $change = round((float) $latest->weight_kg - (float) $earliest->weight_kg, 2);
        $adherence = $window->pluck('adherence')->filter(fn ($a) => $a !== null);

        return [
            'from_kg' => (float) $earliest->weight_kg,
            'to_kg' => (float) $latest->weight_kg,
            'from_date' => $earliest->due_date->toDateString(),
            'to_date' => $latest->due_date->toDateString(),
            'change_kg' => $change,
            'pct_per_week' => round(abs($change) / (float) $earliest->weight_kg * 100 / $days * 7, 2),
            'avg_adherence' => $adherence->isEmpty() ? null : round($adherence->avg(), 1),
        ];
    }

    /** @return array{rule:string, calories:int}|null */
    private function match(ClientGoal $goal, array $t, array $rules): ?array
    {
        $adherent = fn (array $rule) => $t['avg_adherence'] !== null && $t['avg_adherence'] >= $rule['min_adherence'];

        $checks = match ($goal) {
            ClientGoal::LoseFat => [
                // Losing too fast is checked first: it's the safety rule.
                'fat_loss_fast' => fn ($r) => $t['change_kg'] < 0 && $t['pct_per_week'] > $r['max_pct_per_week'],
                'fat_loss_stall' => fn ($r) => -$t['change_kg'] < $r['max_loss_kg'] && $adherent($r),
            ],
            ClientGoal::BuildMuscle => [
                'gain_fast' => fn ($r) => $t['change_kg'] > 0 && $t['pct_per_week'] > $r['max_pct_per_week'],
                'gain_stall' => fn ($r) => $t['change_kg'] < $r['min_gain_kg'] && $adherent($r),
            ],
            default => [],
        };

        foreach ($checks as $name => $check) {
            $rule = $rules[$name];
            if ($rule['enabled'] && $check($rule)) {
                return ['rule' => $name, 'calories' => (int) $rule['calories']];
            }
        }

        return null;
    }

    /**
     * New targets: calories change by $delta (never below the minimum), taken
     * from carbs first, then fat (never below the fat minimum). Protein stays.
     *
     * @return array{0: array, 1: bool} [values, stopped at a minimum]
     */
    private function apply(Target $target, int $delta, Coach $coach): array
    {
        $calories = $target->calories + $delta;
        $hitMinimum = false;
        if ($delta < 0 && $calories < $coach->min_calories) {
            // Stop at the minimum, and never raise a target the coach set below it.
            $calories = min($target->calories, $coach->min_calories);
            $hitMinimum = true;
        }

        $change = $calories - $target->calories; // kcal to add (+) or remove (-)
        $carbs = $target->carbs_g;
        $fat = $target->fat_g;

        if ($change >= 0) {
            $carbs += (int) round($change / 4);
        } else {
            $remove = -$change;
            $fromCarbs = min($carbs * 4, $remove);
            $carbs -= (int) round($fromCarbs / 4);
            $remove -= $fromCarbs;
            if ($remove > 0) {
                $fatRoom = max(0, $fat - $coach->min_fat_g) * 9;
                $fromFat = min($fatRoom, $remove);
                $fat -= (int) round($fromFat / 9);
                if ($fromFat < $remove) {
                    // Carbs are at 0 and fat at its minimum: calories can't go lower.
                    $calories += (int) ($remove - $fromFat);
                    $hitMinimum = true;
                }
            }
        }

        return [[
            'calories' => (int) $calories,
            'protein_g' => $target->protein_g,
            'carbs_g' => max(0, $carbs),
            'fat_g' => $fat,
        ], $hitMinimum];
    }

    private function values(Target $target): array
    {
        return [
            'calories' => $target->calories,
            'protein_g' => $target->protein_g,
            'carbs_g' => $target->carbs_g,
            'fat_g' => $target->fat_g,
        ];
    }
}
