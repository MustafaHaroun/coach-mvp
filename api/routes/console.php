<?php

use Illuminate\Support\Facades\Schedule;

// Weekly check-ins: requests, reminders and missed check-ins. Idempotent, so running often is safe.
Schedule::command('checkins:run')->everyFifteenMinutes()->withoutOverlapping();

// Scheduled coach messages (nudges). Idempotent per recipient.
Schedule::command('messages:send')->everyMinute()->withoutOverlapping();
