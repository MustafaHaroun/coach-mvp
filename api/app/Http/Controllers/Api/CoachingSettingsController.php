<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AttentionList;
use App\Services\NutritionFormula;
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
            ...(isset($data['attention']) ? ['attention_settings' => [
                'missed_check_in_hours' => (int) $data['attention']['missed_check_in_hours'],
                'weight_stall_kg' => (float) $data['attention']['weight_stall_kg'],
                'low_adherence_below' => (int) $data['attention']['low_adherence_below'],
            ]] : []),
        ]);

        return $this->respond($request);
    }

    private function respond(Request $request): JsonResponse
    {
        $coach = $request->user();

        return response()->json(['data' => [
            'reminder_offsets_hours' => $coach->reminderOffsets(),
            'require_device_code' => (bool) $coach->require_device_code,
            'attention' => AttentionList::settingsFor($coach),
            'formula' => NutritionFormula::settingsFor($coach),
        ]]);
    }
}
