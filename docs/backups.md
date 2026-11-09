# Database backups

Every night at 03:00 (server time), `php artisan backup:database`:

1. dumps the database with `pg_dump` (custom format, compressed),
2. encrypts it with [age](https://age-encryption.org) for your **public** key,
3. uploads it to a separate private bucket (`BACKUP_AWS_BUCKET`),
4. deletes backups older than `BACKUP_KEEP_DAYS` (default 30).

There is never an unencrypted copy on disk or in the bucket. If a backup fails, the
output is emailed to `BACKUP_ALERT_EMAIL`.

Photos and reports live in object storage (Spaces / S3), which stores them redundantly.
If your provider offers bucket versioning, turn it on for the main bucket as well.

## One-time setup: your encryption key

On **your own computer** (not the server):

```bash
brew install age
```

```bash
age-keygen -o coach-backup-key.txt
```

The file contains a private key (`AGE-SECRET-KEY-…`) and prints a public key (`age1…`).

- Put the **public** key on the server: `BACKUP_AGE_RECIPIENT=age1…` in `api/.env.production`.
- Keep the **private key file** offline and safe (password manager + a second copy). Without it,
  backups cannot be read. Anyone with it (and the bucket) can read them.

## Check that backups run

```bash
docker compose -f docker-compose.prod.yml exec php php artisan backup:database
```

It prints the uploaded file name and size. In the DigitalOcean control panel you should see one
new file per day under `db/YYYY/MM/` in the backups Space.

## Restore

1. Download the backup file you want (e.g. `coach-20261109-030000.dump.age`) from the backups Space.
2. Decrypt it on your computer:

   ```bash
   age -d -i coach-backup-key.txt coach-20261109-030000.dump.age > coach.dump
   ```

3. Check what's inside (optional):

   ```bash
   pg_restore --list coach.dump | head
   ```

4. Restore into an **empty** database (for a managed database: create a new database or cluster
   first; never restore over the live one without a fresh backup of it):

   ```bash
   pg_restore --no-owner --no-privileges --dbname "postgresql://USER:PASSWORD@HOST:PORT/DBNAME?sslmode=require" coach.dump
   ```

5. Point `DB_*` in `api/.env.production` at the restored database and run `./deploy.sh`.
6. Delete the decrypted `coach.dump` from your computer when you're done.

Test a restore once before launch, and every few months after.
