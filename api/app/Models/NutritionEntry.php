<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Model;

/** One day's totals, or one week's averages (kind = week, date = that Monday). */
class NutritionEntry extends Model
{
    use BelongsToCoach;

    public const DAY = 'day';

    public const WEEK = 'week';

    protected $guarded = ['id', 'coach_id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'calories' => 'integer',
            'protein_g' => 'integer',
            'carbs_g' => 'integer',
            'fat_g' => 'integer',
        ];
    }
}
