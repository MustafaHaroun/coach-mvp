<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A PDF progress report. Stored privately; downloaded through short-lived signed links. */
class Report extends Model
{
    use BelongsToCoach;

    protected $fillable = ['client_id', 'period_from', 'period_to', 'summary', 'shared_at'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'summary' => 'encrypted',
            'shared_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function downloadUrl(int $minutes = 10): string
    {
        $name = 'progress-report-'.$this->period_from->toDateString().'-to-'.$this->period_to->toDateString().'.pdf';

        return Storage::disk(config('filesystems.signing_disk'))->temporaryUrl($this->path, now()->addMinutes($minutes), [
            'ResponseContentType' => 'application/pdf',
            'ResponseContentDisposition' => 'attachment; filename="'.$name.'"',
        ]);
    }
}
