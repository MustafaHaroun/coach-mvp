# Deploying on DigitalOcean

The setup: one **Droplet** (server) runs the app in Docker; **Spaces** holds files and backups;
a **Managed PostgreSQL** database holds the data (DigitalOcean backs it up and patches it).

Rough monthly cost at the smallest sizes (check current prices): Droplet ~$12, Managed
PostgreSQL ~$15, Spaces ~$5.

Pick **one region for everything**, close to your coaches (Toronto `tor1` for Canada).

## 1. Domain

You need a domain (e.g. `yourproduct.com`). The app will run at `app.yourproduct.com`.

## 2. Managed database

1. Databases → Create → PostgreSQL **17**, region `tor1`, smallest plan.
2. When it's ready: create a database named `coach` and a user.
3. **Trusted sources**: add the Droplet (step 4) so only it can connect.
4. Note the host, port (usually 25060), user and password.

## 3. Spaces (two buckets)

1. Spaces → Create: `yourproduct-files` (photos, reports) and `yourproduct-backups` (database backups),
   both in `tor1`, **File listing: Restricted**. Don't enable the CDN.
2. API → Spaces Keys → create a key for the app. (Better: one key per bucket, if your account
   supports bucket-scoped keys.)
3. Endpoint: `https://tor1.digitaloceanspaces.com`, region `tor1`.

## 4. Droplet

1. Droplets → Create → Ubuntu 24.04, `tor1`, 2 GB RAM, add your SSH key. Enable backups if you like.
2. Point DNS: an **A record** for `app.yourproduct.com` → the Droplet's IP.
3. On the Droplet:

   ```bash
   curl -fsSL https://get.docker.com | sh
   ```

   ```bash
   ufw allow OpenSSH && ufw allow 80 && ufw allow 443 && ufw --force enable
   ```

4. Copy the project to the Droplet (e.g. `git clone` your private GitHub repo with a deploy key).

## 5. Configuration

```bash
cp api/.env.production.example api/.env.production
```

Fill in `api/.env.production`:

| Setting | Value |
|---|---|
| `APP_KEY` | run `docker run --rm php:8.4-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"` |
| `APP_URL`, `FRONTEND_URL` | `https://app.yourproduct.com` |
| `CLIENT_APP_URL` | `https://app.yourproduct.com/c` |
| `SANCTUM_STATEFUL_DOMAINS` | `app.yourproduct.com` |
| `DB_*` | from step 2, `DB_SSLMODE=require` |
| `AWS_*` | Spaces key, `AWS_DEFAULT_REGION=tor1`, `AWS_BUCKET=yourproduct-files`, `AWS_ENDPOINT=https://tor1.digitaloceanspaces.com` |
| `BACKUP_*` | `BACKUP_AWS_BUCKET=yourproduct-backups`, your age public key (docs/backups.md) |
| `POSTMARK_API_KEY`, `MAIL_FROM_ADDRESS` | from Postmark (verify your domain there first) |
| `STRIPE_KEY`, `STRIPE_SECRET` | **live** keys from Stripe |
| `CASHIER_CURRENCY` | `cad` |

## 6. First deploy

```bash
APP_DOMAIN=app.yourproduct.com ./deploy.sh
```

Then, once:

```bash
docker compose -f docker-compose.prod.yml exec php php artisan billing:sync-prices
```

```bash
docker compose -f docker-compose.prod.yml exec php php artisan cashier:webhook --url "https://app.yourproduct.com/stripe/webhook"
```

The second command creates the Stripe webhook. Copy its signing secret (Stripe dashboard →
Developers → Webhooks → your endpoint → Signing secret) into `STRIPE_WEBHOOK_SECRET`, then also
enable these extra events on that endpoint: `invoice.payment_failed`, `invoice.paid`,
`invoice.upcoming`. Run `./deploy.sh` again so the setting is loaded.

## 7. Stripe settings (dashboard, live mode)

- **Settings → Billing → Subscriptions and emails → Manage failed payments**: Smart Retries on;
  after all retries fail: **cancel the subscription**. (The app gives a 7-day grace period of its own.)
- **Settings → Billing → Subscriptions and emails → Upcoming renewal events**: on (the app syncs
  client counts before each renewal).
- Turn on Stripe's customer emails for receipts and failed payments if you like.

## 8. Check

- `https://app.yourproduct.com/up` returns 200.
- Sign up, add a client, subscribe with a real card, then refund yourself in Stripe.
- `docker compose -f docker-compose.prod.yml exec php php artisan backup:database` works.

## Updating

```bash
git pull && APP_DOMAIN=app.yourproduct.com ./deploy.sh
```
