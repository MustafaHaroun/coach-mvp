<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A client asked for their data to be deleted. The coach confirms by deleting the client. */
class DeletionRequest extends Model
{
    use BelongsToCoach;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dismissed_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
