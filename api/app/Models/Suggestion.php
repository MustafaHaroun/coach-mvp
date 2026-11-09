<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Suggestion extends Model
{
    use BelongsToCoach;

    protected $guarded = ['id', 'coach_id'];

    protected function casts(): array
    {
        return [
            'current' => 'array',
            'proposed' => 'array',
            'reason' => 'array',
            'hit_minimum' => 'boolean',
            'decided_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
