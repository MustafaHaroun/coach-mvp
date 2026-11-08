<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntakeResponse extends Model
{
    use BelongsToCoach;

    protected $guarded = ['id', 'coach_id'];

    protected function casts(): array
    {
        return [
            'answers' => 'encrypted:array',
            'weight_kg' => 'decimal:2',
            'measurements' => 'array',
            'suggestion' => 'array',
            'consented_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
