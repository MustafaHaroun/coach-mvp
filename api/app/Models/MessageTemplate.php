<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCoach;
use Illuminate\Database\Eloquent\Model;

/** A saved reply or nudge text. {first_name} and {coach_name} are filled in when used. */
class MessageTemplate extends Model
{
    use BelongsToCoach;

    protected $fillable = ['name', 'body'];
}
