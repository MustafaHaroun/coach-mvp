<?php

namespace App\Policies;

use App\Models\Coach;
use Illuminate\Database\Eloquent\Model;

/** For any model with a coach_id: only its own coach may see or change it. */
class CoachOwnedPolicy
{
    public function view(Coach $coach, Model $model): bool
    {
        return $model->getAttribute('coach_id') === $coach->id;
    }

    public function update(Coach $coach, Model $model): bool
    {
        return $model->getAttribute('coach_id') === $coach->id;
    }

    public function delete(Coach $coach, Model $model): bool
    {
        return $model->getAttribute('coach_id') === $coach->id;
    }
}
