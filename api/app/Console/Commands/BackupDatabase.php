<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Nightly encrypted database backup.
 *
 *   pg_dump (custom format) | age -r <public key>  ->  "backups" disk (a separate private bucket)
 *
 * Only the age PUBLIC key is on the server (BACKUP_AGE_RECIPIENT). The private
 * key that can decrypt backups is kept offline by the owner. Backups older than
 * BACKUP_KEEP_DAYS (default 30) are deleted. Restore steps: docs/backups.md.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Dump the database, encrypt it with age and upload it to the backups bucket';

    public function handle(): int
    {
        $recipient = (string) config('backup.age_recipient');
        if (! str_starts_with($recipient, 'age1')) {
            $this->error('BACKUP_AGE_RECIPIENT is not set to an age public key (age1...). Refusing to make an unencrypted backup.');

            return self::FAILURE;
        }

        $db = config('database.connections.'.config('database.default'));
        $name = 'db/'.now()->format('Y/m/').'coach-'.now()->format('Ymd-His').'.dump.age';
        $tmp = tempnam(sys_get_temp_dir(), 'backup');

        try {
            // pg_dump's custom format is compressed; age encrypts the stream. No unencrypted copy touches disk.
            $process = Process::fromShellCommandline(
                'pg_dump --format=custom --no-owner --no-privileges | age -r "$RECIPIENT" > "$OUT"',
                null,
                [
                    'PGHOST' => $db['host'], 'PGPORT' => (string) $db['port'], 'PGDATABASE' => $db['database'],
                    'PGUSER' => $db['username'], 'PGPASSWORD' => $db['password'], 'PGSSLMODE' => $db['sslmode'] ?? 'prefer',
                    'RECIPIENT' => $recipient, 'OUT' => $tmp,
                ],
                null,
                1800,
            );
            $process->mustRun();

            $size = filesize($tmp);
            if (! $size) {
                throw new RuntimeException('The backup file is empty.');
            }

            $stream = fopen($tmp, 'r');
            Storage::disk('backups')->writeStream($name, $stream, ['visibility' => 'private']);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $this->info(sprintf('Backup %s (%s KB) uploaded.', $name, round($size / 1024)));
        } finally {
            @unlink($tmp);
        }

        $this->prune();

        return self::SUCCESS;
    }

    private function prune(): void
    {
        $cutoff = now()->subDays((int) config('backup.keep_days'))->getTimestamp();
        $disk = Storage::disk('backups');

        foreach ($disk->allFiles('db') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $this->line("Deleted old backup {$file}");
            }
        }
    }
}
