<?php

return [
    // age PUBLIC key (starts with "age1"). Generate a key pair with `age-keygen` on your own
    // computer and keep the private key offline. See docs/backups.md.
    'age_recipient' => env('BACKUP_AGE_RECIPIENT'),
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 30),
    // Send an email here if a backup fails.
    'alert_email' => env('BACKUP_ALERT_EMAIL'),
];
