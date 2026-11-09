<?php

use Illuminate\Support\Facades\Schedule;

// Weekly check-ins: requests, reminders and missed check-ins. Idempotent, so running often is safe.
Schedule::command('checkins:run')->everyFifteenMinutes()->withoutOverlapping();

// Scheduled coach messages (nudges). Idempotent per recipient.
Schedule::command('messages:send')->everyMinute()->withoutOverlapping();

// Trial reminders, deletion warnings and deleting accounts paused past the retention period.
Schedule::command('billing:run')->hourly()->withoutOverlapping();

// Nightly encrypted database backup (see docs/backups.md). Emails BACKUP_ALERT_EMAIL if it fails.
Schedule::command('backup:database')->dailyAt('03:00')->withoutOverlapping()
    ->when(fn () => filled(config('backup.age_recipient')))
    ->emailOutputOnFailure(config('backup.alert_email') ?: config('mail.from.address'));

