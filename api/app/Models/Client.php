<?php

namespace App\Models;

use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Models\Concerns\BelongsToCoach;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use BelongsToCoach, HasFactory;

    // coach_id is deliberately not fillable: it is set by BelongsToCoach.
    protected $fillable = [
        'name',
        'email',
        'phone',
        'goal',
        'start_date',
        'status',
        'notes',
        'timezone',
    ];

    protected $attributes = [
        'status' => 'onboarding',
    ];

    protected function casts(): array
    {
        return [
            'goal' => ClientGoal::class,
            'status' => ClientStatus::class,
            'start_date' => 'date',
            'archived_at' => 'datetime',
            'notes' => 'encrypted',
        ];
    }

    public function scopeNotArchived(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function archive(): void
    {
        $this->forceFill(['archived_at' => now()])->save();
    }

    public function unarchive(): void
    {
        $this->forceFill(['archived_at' => null])->save();
    }
}

