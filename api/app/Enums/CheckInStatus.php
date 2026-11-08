<?php

namespace App\Enums;

enum CheckInStatus: string
{
    case Pending = 'pending';     // requested, waiting for the client
    case Submitted = 'submitted'; // waiting in the coach's inbox
    case Reviewed = 'reviewed';
    case Missed = 'missed';       // the next check-in came round before this one was filled in
}
