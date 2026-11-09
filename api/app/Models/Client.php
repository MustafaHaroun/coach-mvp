<?php

namespace App\Models;

use App\Enums\ActivityLevel;
use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Enums\Sex;
use App\Jobs\SyncSeats;
use App\Models\Concerns\BelongsToCoach;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use BelongsToCoach, HasFactory;

    // coach_id is deliberately not fillable: it is set by BelongsToCoach.
    protected $hidden = ['device_code_hash'];

    protected $fillable = [
        'name',
        'email',
        'phone',
        'goal',
        'start_date',
        'status',
        'notes',
        'timezone',
        'check_in_day',
        // Filled from the intake form:
        'sex',
        'birth_date',
        'height_cm',
        'activity_level',
    ];

    protected $attributes = [
        'status' => 'onboarding',
    ];

    /** Seats (non-archived clients) are billed: keep Stripe's quantity in step. */
    protected static function booted(): void
    {
        $sync = fn (Client $client) => SyncSeats::dispatch($client->coach_id);
        static::created($sync);
        static::deleted($sync);
        static::updated(function (Client $client) use ($sync) {
            if ($client->wasChanged('archived_at')) {
                $sync($client);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'goal' => ClientGoal::class,
            'status' => ClientStatus::class,
            'start_date' => 'date',
            'archived_at' => 'datetime',
            'notes' => 'encrypted',
            'check_in_day' => 'integer',
            'sex' => Sex::class,
            'birth_date' => 'date',
            'height_cm' => 'decimal:1',
            'activity_level' => ActivityLevel::class,
            'consented_at' => 'datetime',
            'intake_requested_at' => 'datetime',
            'device_code_expires_at' => 'datetime',
        ];
    }

    public function checkIns(): HasMany
    {
        return $this->hasMany(CheckIn::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(ClientLink::class);
    }

    public function intakeResponses(): HasMany
    {
        return $this->hasMany(IntakeResponse::class);
    }

    public function latestIntake(): HasOne
    {
        return $this->hasOne(IntakeResponse::class)->latestOfMany();
    }

    public function targets(): HasMany
    {
        return $this->hasMany(Target::class);
    }

    /** The newest approved target: the numbers the client sees. */
    public function currentTarget(): HasOne
    {
        return $this->hasOne(Target::class)->ofMany(['approved_at' => 'max', 'id' => 'max']);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function nutritionEntries(): HasMany
    {
        return $this->hasMany(NutritionEntry::class);
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(Suggestion::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function deletionRequests(): HasMany
    {
        return $this->hasMany(DeletionRequest::class);
    }

    /** The client's own time zone, falling back to the coach's. Load the coach relation first. */
    public function effectiveTimezone(): string
    {
        return $this->timezone ?: $this->coach->timezone;
    }

    /** First name, for friendly emails and client pages. */
    public function firstName(): string
    {
        return strtok($this->name, ' ') ?: $this->name;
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

