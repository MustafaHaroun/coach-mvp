<?php

namespace App\Enums;

enum ClientGoal: string
{
    case LoseFat = 'lose_fat';
    case Maintain = 'maintain';
    case BuildMuscle = 'build_muscle';
}
