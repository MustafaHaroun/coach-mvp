<?php

namespace App\Models;

use App\Enums\PhotoPose;
use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A progress photo. Stored in private storage; only reachable through short-lived signed URLs. */
class Photo extends Model
{
    use BelongsToCoach;

    protected $guarded = ['id', 'coach_id'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'pose' => PhotoPose::class,
        ];
    }

    public function checkIn(): BelongsTo
    {
        return $this->belongsTo(CheckIn::class);
    }

    /** A link the browser can open for $minutes. Signed for the browser-facing storage address. */
    public function temporaryUrl(int $minutes = 10): string
    {
        return Storage::disk(config('filesystems.signing_disk'))
            ->temporaryUrl($this->path, now()->addMinutes($minutes));
    }
}
