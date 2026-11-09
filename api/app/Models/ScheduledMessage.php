<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A one-off email to one or more clients, sent at send_at. */
class ScheduledMessage extends Model
{
    use BelongsToCoach;

    protected $fillable = ['subject', 'body', 'send_at'];

    protected $attributes = ['status' => 'scheduled'];

    protected function casts(): array
    {
        return [
            'send_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class, 'scheduled_message_recipients')->withPivot('sent_at');
    }
}
