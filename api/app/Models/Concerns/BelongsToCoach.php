<?php

namespace App\Models\Concerns;

use App\Models\Coach;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Every client-owned model uses this trait.
 *
 * When a coach is logged in, all queries on the model are limited to that
 * coach's rows, and new rows are assigned to that coach. This is a safety
 * net on top of the policies: even a forgotten check cannot leak another
 * coach's data, because the row is simply not found (404).
 *
 * Without a logged-in coach (queue jobs, scheduler, public client-link
 * endpoints) no scope is applied; that code must look rows up through an
 * explicit owner such as a client link.
 */
trait BelongsToCoach
{
    protected static function bootBelongsToCoach(): void
    {
        static::addGlobalScope('coach', function (Builder $query) {
            $coach = Auth::user();

            if ($coach instanceof Coach) {
                $query->where($query->qualifyColumn('coach_id'), $coach->getKey());
            }
        });

        static::creating(function (Model $model) {
            $coach = Auth::user();

            if ($model->getAttribute('coach_id') === null && $coach instanceof Coach) {
                $model->setAttribute('coach_id', $coach->getKey());
            }
        });
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(Coach::class);
    }
}
