<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Enums\ClientStatus;
use App\Models\Client;
use App\Models\Coach;
use App\Services\AttentionList;
use App\Services\NutritionFormula;
use App\Services\SuggestionRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Per-coach settings for reminders and the starting-targets formula. */
class CoachingSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->respond($request);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reminder_offsets_hours' => ['present', 'array', 'max:3'],
            'reminder_offsets_hours.*' => ['integer', 'between:1,144', 'distinct'],
            'require_device_code' => ['sometimes', 'boolean'],
            'min_calories' => ['nullable', 'integer', 'between:0,10000'],
            'min_fat_g' => ['nullable', 'integer', 'between:0,1000'],
            'suggestion_rules' => ['sometimes', 'array'],
            'suggestion_rules.*.enabled' => ['required', 'boolean'],
            'suggestion_rules.*.calories' => ['required', 'integer', 'between:-1000,1000'],
            'suggestion_rules.fat_loss_stall.max_loss_kg' => ['sometimes', 'numeric', 'between:0,5'],
            'suggestion_rules.fat_loss_stall.min_adherence' => ['sometimes', 'integer', 'between:1,10'],
            'suggestion_rules.gain_stall.min_gain_kg' => ['sometimes', 'numeric', 'between:0,5'],
            'suggestion_rules.gain_stall.min_adherence' => ['sometimes', 'integer', 'between:1,10'],
            'suggestion_rules.fat_loss_fast.max_pct_per_week' => ['sometimes', 'numeric', 'between:0,5'],
            'suggestion_rules.gain_fast.max_pct_per_week' => ['sometimes', 'numeric', 'between:0,5'],
            'attention' => ['sometimes', 'array'],
            'attention.missed_check_in_hours' => ['required_with:attention', 'integer', 'between:1,336'],
            'attention.weight_stall_kg' => ['required_with:attention', 'numeric', 'between:0,5'],
            'attention.low_adherence_below' => ['required_with:attention', 'integer', 'between:1,10'],
            'formula' => ['required', 'array'],
            'formula.activity_factors' => ['required', 'array'],
            'formula.activity_factors.sedentary' => ['required', 'numeric', 'between:1,3'],
            'formula.activity_factors.light' => ['required', 'numeric', 'between:1,3'],
            'formula.activity_factors.moderate' => ['required', 'numeric', 'between:1,3'],
            'formula.activity_factors.active' => ['required', 'numeric', 'between:1,3'],
            'formula.activity_factors.very_active' => ['required', 'numeric', 'between:1,3'],
            'formula.goal_adjustment_percent' => ['required', 'array'],
            'formula.goal_adjustment_percent.lose_fat' => ['required', 'numeric', 'between:-50,50'],
            'formula.goal_adjustment_percent.maintain' => ['required', 'numeric', 'between:-50,50'],
            'formula.goal_adjustment_percent.build_muscle' => ['required', 'numeric', 'between:-50,50'],
            'formula.protein_g_per_kg' => ['required', 'numeric', 'between:0.5,4'],
            'formula.fat_percent' => ['required', 'numeric', 'between:10,60'],
        ]);

        $offsets = collect($data['reminder_offsets_hours'])->map(fn ($h) => (int) $h)->sort()->values()->all();

        // Store only the known keys, as numbers.
        $formula = [];
        foreach (NutritionFormula::DEFAULTS as $key => $default) {
            $formula[$key] = is_array($default)
                ? array_map('floatval', array_intersect_key($data['formula'][$key], $default))
                : (float) $data['formula'][$key];
        }

        $request->user()->update([
            'reminder_offsets_hours' => $offsets,
            'formula_settings' => $formula,
            ...(array_key_exists('require_device_code', $data) ? ['require_device_code' => (bool) $data['require_device_code']] : []),
            ...(array_key_exists('min_calories', $data) ? ['min_calories' => $data['min_calories']] : []),
            ...(array_key_exists('min_fat_g', $data) ? ['min_fat_g' => $data['min_fat_g']] : []),
            ...(isset($data['suggestion_rules']) ? ['suggestion_rules' => $this->rules($data['suggestion_rules'])] : []),
            ...(isset($data['attention']) ? ['attention_settings' => [
                'missed_check_in_hours' => (int) $data['attention']['missed_check_in_hours'],
                'weight_stall_kg' => (float) $data['attention']['weight_stall_kg'],
                'low_adherence_below' => (int) $data['attention']['low_adherence_below'],
            ]] : []),
        ]);

        // Minimums or rules changed: check every active client now instead of waiting for their next check-in.
        if (array_key_exists('min_calories', $data) || isset($data['suggestion_rules'])) {
            $this->evaluateAll($request->user()->fresh());
        }

        return $this->respond($request);
    }

    private function evaluateAll(Coach $coach): void
    {
        if (! SuggestionRules::minimumsSet($coach)) {
            return;
        }
        $rules = app(SuggestionRules::class);
        Client::query()->where('status', ClientStatus::Active)->whereNull('archived_at')
            ->whereDoesntHave('suggestions', fn ($q) => $q->where('status', 'pending'))
            ->each(fn (Client $client) => $rules->evaluate($client->setRelation('coach', $coach)));
    }

    /** Keeps only the known rules and settings, as numbers. */
    private function rules(array $given): array
    {
        $out = [];
        foreach (SuggestionRules::DEFAULTS as $name => $defaults) {
            if (! isset($given[$name])) {
                continue;
            }
            foreach ($defaults as $key => $default) {
                if (array_key_exists($key, $given[$name])) {
                    $out[$name][$key] = is_bool($default) ? (bool) $given[$name][$key] : $given[$name][$key] + 0;
                }
            }
        }

        return $out;
    }

    private function respond(Request $request): JsonResponse
    {
        $coach = $request->user();

        return response()->json(['data' => [
            'reminder_offsets_hours' => $coach->reminderOffsets(),
            'require_device_code' => (bool) $coach->require_device_code,
            'attention' => AttentionList::settingsFor($coach),
            'min_calories' => $coach->min_calories,
            'min_fat_g' => $coach->min_fat_g,
            'suggestion_rules' => SuggestionRules::settingsFor($coach),
            'formula' => NutritionFormula::settingsFor($coach),
        ]]);
    }
}
