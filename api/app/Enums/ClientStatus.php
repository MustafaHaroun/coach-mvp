<?php

namespace App\Enums;

enum ClientStatus: string
{
    case Onboarding = 'onboarding'; // added, intake not finished yet
    case Active = 'active';
    case Paused = 'paused';         // coaching on hold; still counts as a seat until archived
}
