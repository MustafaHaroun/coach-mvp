<?php

namespace App\Enums;

enum ActivityLevel: string
{
    case Sedentary = 'sedentary';     // desk job, little exercise
    case Light = 'light';             // exercise 1-3 days a week
    case Moderate = 'moderate';       // exercise 3-5 days a week
    case Active = 'active';           // hard exercise 6-7 days a week
    case VeryActive = 'very_active';  // physical job plus hard training
}
