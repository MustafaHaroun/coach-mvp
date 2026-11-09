<?php

namespace App\Models;

use Database\Factories\CoachFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Cashier\Billable;

class Coach extends Authenticatable
{
    /** @use HasFactory<CoachFactory> */
    use Billable, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'business_name',
        'timezone',
        'unit_system',
        'reminder_offsets_hours',
        'formula_settings',
        'check_in_form',
        'require_device_code',
        'attention_settings',
        'min_calories',
        'min_fat_g',
        'suggestion_rules',
    ];

    // Optional settings; null means "use the defaults".
    protected $attributes = [
        'reminder_offsets_hours' => null,
        'formula_settings' => null,
        'check_in_form' => null,
        'require_device_code' => false,
        'attention_settings' => null,
        'min_calories' => null,
        'min_fat_g' => null,
        'suggestion_rules' => null,
        'payment_failed_at' => null,
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'reminder_offsets_hours' => 'array',
            'formula_settings' => 'array',
            'check_in_form' => 'array',
            'require_device_code' => 'boolean',
            'attention_settings' => 'array',
            'suggestion_rules' => 'array',
            'min_calories' => 'integer',
            'min_fat_g' => 'integer',
            'trial_ends_at' => 'datetime',
            'payment_failed_at' => 'datetime',
        ];
    }

    /** Default: remind 24 and 72 hours after a check-in was due. */
    public const DEFAULT_REMINDER_OFFSETS = [24, 72];

    /** @return list<int> */
    public function reminderOffsets(): array
    {
        return $this->reminder_offsets_hours ?? self::DEFAULT_REMINDER_OFFSETS;
    }

    /** Name clients see in emails and on their pages. */
    public function displayName(): string
    {
        return $this->business_name ?: $this->name;
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /** A seat is one non-archived client. Used for billing in phase 5. */
    public function seatCount(): int
    {
        return $this->clients()->withoutGlobalScope('coach')->notArchived()->count();
    }
}
