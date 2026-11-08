<?php

namespace App\Services;

use App\Enums\ActivityLevel;
use App\Enums\ClientGoal;
use App\Enums\Sex;
use App\Models\Coach;

/**
 * Suggests starting calories and macros from the intake answers.
 *
 *   BMR (Mifflin-St Jeor) = 10 x kg + 6.25 x cm - 5 x age + 5 (male) / - 161 (female)
 *                           ("other" uses the average of the two: - 78)
 *   Maintenance           = BMR x activity factor
 *   Calories              = maintenance x (1 + goal adjustment %), rounded to 10
 *   Protein               = g per kg of body weight
 *   Fat                   = % of calories / 9
 *   Carbs                 = whatever calories are left / 4 (never below 0)
 *
 * Coaches can override every number; DEFAULTS are used for anything they leave out.
 * This is only a suggestion: the coach approves (and can change) it before the client sees anything.
 */
class NutritionFormula
{
    public const DEFAULTS = [
        'activity_factors' => [
            'sedentary' => 1.2,
            'light' => 1.375,
            'moderate' => 1.55,
            'active' => 1.725,
            'very_active' => 1.9,
        ],
        'goal_adjustment_percent' => [
            'lose_fat' => -20,
            'maintain' => 0,
            'build_muscle' => 10,
        ],
        'protein_g_per_kg' => 2.0,
        'fat_percent' => 25,
    ];

    public static function settingsFor(Coach $coach): array
    {
        return array_replace_recursive(self::DEFAULTS, $coach->formula_settings ?? []);
    }

    /**
     * @return array{calories:int, protein_g:int, carbs_g:int, fat_g:int, bmr:int, maintenance:int, inputs:array}
     */
    public function suggest(
        array $settings,
        Sex $sex,
        int $ageYears,
        float $heightCm,
        float $weightKg,
        ActivityLevel $activity,
        ClientGoal $goal,
    ): array {
        $sexConstant = match ($sex) {
            Sex::Male => 5,
            Sex::Female => -161,
            Sex::Other => -78,
        };

        $bmr = 10 * $weightKg + 6.25 * $heightCm - 5 * $ageYears + $sexConstant;
        $maintenance = $bmr * (float) $settings['activity_factors'][$activity->value];
        $adjustment = (float) $settings['goal_adjustment_percent'][$goal->value];

        $calories = (int) (round($maintenance * (1 + $adjustment / 100) / 10) * 10);
        $protein = (int) round($weightKg * (float) $settings['protein_g_per_kg']);
        $fat = (int) round($calories * (float) $settings['fat_percent'] / 100 / 9);
        $carbs = (int) max(0, round(($calories - $protein * 4 - $fat * 9) / 4));

        return [
            'calories' => $calories,
            'protein_g' => $protein,
            'carbs_g' => $carbs,
            'fat_g' => $fat,
            'bmr' => (int) round($bmr),
            'maintenance' => (int) round($maintenance),
            'inputs' => [
                'sex' => $sex->value,
                'age' => $ageYears,
                'height_cm' => $heightCm,
                'weight_kg' => $weightKg,
                'activity_level' => $activity->value,
                'goal' => $goal->value,
                'settings' => $settings,
            ],
        ];
    }
}
