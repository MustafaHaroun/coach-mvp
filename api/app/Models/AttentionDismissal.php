<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Model;

class AttentionDismissal extends Model
{
    use BelongsToCoach;

    protected $guarded = ['id', 'coach_id'];

    protected function casts(): array
    {
        return ['dismissed_at' => 'datetime'];
    }
}
