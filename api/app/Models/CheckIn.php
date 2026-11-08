<?php

namespace App\Models;

use App\Enums\CheckInStatus;
use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CheckIn extends Model
{
    use BelongsToCoach, HasFactory;

    protected $guarded = ['id', 'coach_id'];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'status' => CheckInStatus::class,
            'due_date' => 'date',
            'due_at' => 'datetime',
            'weight_kg' => 'decimal:2',
            'measurements' => 'array',
            'adherence' => 'integer',
            'notes' => 'encrypted',
            'coach_reply' => 'encrypted',
            'form' => 'array',
            'answers' => 'encrypted:array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'reply_sent_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(ClientLink::class);
    }

    public function isOpen(): bool
    {
        return $this->status === CheckInStatus::Pending;
    }
}
