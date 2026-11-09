# Coach MVP (working name)

A dashboard for independent nutrition coaches. Clients don't have accounts. They use mobile web pages opened from personal links.

| Folder    | What it is                                                                  |
| --------- | --------------------------------------------------------------------------- |
| `api/`    | Laravel 13 API (PHP 8.4, Postgres, Sanctum cookie auth, queues, scheduler)   |
| `coach/`  | Angular 22 coach app                                                        |
| `client/` | Angular 22 client pages (served under `/c/`, mobile-first, no login)        |
| `docker/` | Dockerfiles and the production Caddyfile                                    |

Everything runs in Docker, so you don't need PHP or a matching Node version on your machine.

## Run locally

```bash
docker compose up -d
docker compose exec api php artisan migrate --seed
```

| URL                          | What                                    |
| ---------------------------- | --------------------------------------- |
| http://localhost:4200        | Coach app                               |
| http://localhost:4201/c/     | Client pages                            |
| http://localhost:8025        | Mailpit (every email sent locally)      |
| http://localhost:8333        | Local private storage (SeaweedFS)       |

Demo login (from the seeder): `demo@example.test` / `password`. A second coach (`other@example.test` / `password`) has their own clients, so you can check that one coach can't see another coach's clients.

The first `docker compose up` installs the npm packages, so the Angular apps take a minute to appear.

## Tests

```bash
docker compose exec api php artisan test
```

```bash
docker compose run --rm coach npx ng test --watch=false
```

Tests that must exist and stay green:
- `api/tests/Feature/DataIsolationTest.php`: one coach can never read or change another coach's data. **Add every new coach endpoint to `clientRoutes()` or `otherRoutes()`.**
- `api/tests/Feature/ClientLinkSecurityTest.php`: client link tokens (hash-only storage, expiry, revocation, one purpose, rate limiting).
- `api/tests/Feature/ClientHomeTest.php`: the personal page (to-do list, sliding expiry, revoking, device codes).
- `api/tests/Feature/NutritionTest.php` and `AttentionListTest.php`: nutrition logging and averages, and the needs-attention flags.
- `api/tests/Feature/TargetsAndSuggestionsTest.php` and `ReportsAndMessagesTest.php`: target history, every suggestion rule and safety limit, reports, and scheduled messages.
- `api/tests/Feature/BillingTest.php`: prices, trial, checkout, seat sync, webhooks, grace period, read-only mode, reminders and account deletion (Stripe is faked, so no network is needed).
- `api/tests/Feature/CheckInSchedulingTest.php`: weekly check-in requests, reminders and missed check-ins, across time zones.

## Client links and weekly check-ins

- **Each client has one personal page** at `/c/h/<token>`. It shows a to-do list (the intake when the coach asks for it, and the open check-in), recently finished items, and the next check-in date. Every email (intake request, check-in day, reminders, "Email page link") carries a fresh link to the same page, because only the SHA-256 hash of each 256-bit token is stored. Links stay valid while used and expire after 60 days without use. The coach can revoke all of a client's links at once.
- **Optional email code on new devices** (per coach, off by default, in Settings): the first time the page is opened on a new phone or computer, the client enters a 6-digit code sent by email. The device is then remembered for 90 days. Only hashes of codes and device tokens are stored.
- Older single-purpose links (`/c/l/<token>`, intake or check-in) sent before the personal page keep working until they expire.
- `php artisan checkins:run` runs every 15 minutes (the `scheduler` container does this). On each active client's check-in day, at 08:00 in the client's time zone, it creates the check-in and emails a link. If the client hasn't answered, it sends reminders at the coach's offsets (default: 24 h and 72 h later). A check-in nobody answers is marked missed after a week. The command is safe to run any number of times.
- To try it locally, set a client's check-in day to today, then run `docker compose exec api php artisan checkins:run` and open the email in Mailpit.
- **Check-in form builder** (Settings → Check-in form): each coach picks the fields clients fill in. They can switch built-in fields on or off (weight is always on), reorder them, or add their own number, 1–10, yes/no, choice and text questions. The form is defined in [`app/Support/CheckInForm.php`](api/app/Support/CheckInForm.php). Each check-in stores a copy of the form it was sent with, so editing the form never changes check-ins already sent. Answers to custom questions are stored encrypted in `check_ins.answers`.
- Photos are resized on the phone, then decoded and re-encoded on the server, which removes location data. They're stored under `coaches/<id>/clients/<id>/`. The coach app only ever gets 10-minute signed URLs.

## Nutrition and the needs-attention list

- Clients log calories (required) and protein, carbs and fat (optional) on their personal page, day by day or as one weekly average. They copy the totals from their own tracking app. They can log or correct the last 14 days. Weeks run Monday to Sunday in the client's time zone. A week's number is its weekly average if there is one, otherwise the mean of the days logged.
- Clients also see **My plan**: their goal and the targets the coach approved (never the coach's notes).
- The coach sees 4 weeks of averages against the target on the client page, and the 7 days up to each check-in in the check-in review.
- The coach's home screen is the **needs-attention list**: missed check-ins (default: unanswered after 48 h), stalled weight (default: under 0.3 kg in the right direction over 2 weeks, for fat-loss and muscle-gain clients) and low adherence (default: below 6/10). Thresholds are per coach. "Mark as handled" hides a flag until newer data arrives. See [`AttentionList.php`](api/app/Services/AttentionList.php).
- Demo data for this can be added to an existing local database without wiping anything:

```bash
docker compose exec api php artisan db:seed --class=NutritionAttentionDemoSeeder
```

## Targets, suggestions, reports and messages

- **Targets** are never edited in place: every change (intake approval, set by hand, approved suggestion) is a new row, so the history is kept. The client sees the latest one on "My plan" and gets a short "Your plan has been updated" email. Coaches can set any numbers by hand.
- **Suggestions** ([`SuggestionRules.php`](api/app/Services/SuggestionRules.php)) are checked after each check-in, and when a coach saves their suggestion settings. They stay off until the coach sets a minimum for calories and fat, and never go below those minimums. Other safety rules:
  - nothing within 14 days of a target change
  - "not moving" rules only fire when adherence averaged 7+
  - calorie changes come from carbs first, then fat; protein stays the same

  The coach approves (optionally editing the numbers) or dismisses each suggestion.
- **PDF reports** are built in the background with dompdf ([`ReportBuilder.php`](api/app/Services/ReportBuilder.php), template in `resources/views/reports/`). They're stored privately with the client's files, downloaded through 10-minute signed links, and shown on the client's page only after the coach shares them. Private client notes are never included.
- **Messages:** saved replies (also insertable when reviewing a check-in), and one-off scheduled emails, sent by `php artisan messages:send` every minute. `{first_name}` and `{coach_name}` are filled in for each client.
- Demo data for this (a client with a stalled weight, and saved messages) is added without wiping anything:

```bash
docker compose exec api php artisan db:seed --class=TargetsDemoSeeder
```

**Restart the background workers after installing PHP packages.** They load code when they start, so a new package isn't visible to them until then:

```bash
docker compose restart queue scheduler
```

## Billing (Stripe, CAD)

- **One plan**, configured in [`config/billing.php`](api/config/billing.php) (never hardcoded): C$29/month includes 15 clients, plus C$1.50 per extra client. Annual billing is 10 months for 12. A seat is one non-archived client.
- **The 14-day trial** needs no card and is tracked in our database. Coaches subscribe through Stripe Checkout (choosing during the trial keeps the remaining trial days) and manage cards, invoices and cancelling in Stripe's customer portal.
- **Stripe's quantity follows the client count** automatically (`SyncSeats` job, and again before each renewal). Changes are prorated onto the next invoice.
- **Account status** ([`BillingStatus.php`](api/app/Services/Billing/BillingStatus.php)):

  | State | When |
  |---|---|
  | trial | the 14-day free trial |
  | active | paying |
  | grace | a payment failed: 7 days to fix it |
  | read_only | the trial ended without a card, the payment wasn't fixed, or a cancellation took effect |

  While read-only, coaches can view everything, pay, delete clients and log out. Client pages show "temporarily unavailable" (deleting data still works). No check-ins, reminders, scheduled emails or suggestions go out.
- **`php artisan billing:run`** (hourly) sends trial reminders (3 days before and on the last day), warns paused accounts 7 days and 1 day before deletion, and deletes them after 30 days.
- **Stripe setup:**
  - `php artisan billing:sync-prices` creates the product, both tiered prices and the portal configuration from config. Changed amounts create new prices and archive the old ones.
  - The Stripe dashboard settings are in [docs/deploy-digitalocean.md](docs/deploy-digitalocean.md).
- **Local testing:**
  - put Stripe **test** keys in `api/.env`, then run `billing:sync-prices`
  - forward webhooks with `docker compose --profile stripe up -d stripe` (`STRIPE_WEBHOOK_SECRET` is printed by `stripe listen --print-secret`)
  - pay with Stripe's test card `4242 4242 4242 4242`

## Backups, deploying, legal pages

- **Nightly encrypted database backups:** pg_dump + age, uploaded to a separate private bucket and kept for 30 days. Setup and restore: [docs/backups.md](docs/backups.md).
- **Deploying on DigitalOcean** (Droplet + Spaces + managed Postgres): [docs/deploy-digitalocean.md](docs/deploy-digitalocean.md).
- **Privacy policy and terms:** `/privacy` and `/terms` in the coach app, and a client-focused privacy page at `/c/privacy`. **These are drafts. Have them reviewed by a lawyer** and fill in the bracketed details in [`legal.ts`](coach/src/app/legal/legal.ts) before launch. The intake consent text is in [`Consent.php`](api/app/Support/Consent.php).

## How data isolation works

Every client-owned model uses `App\Models\Concerns\BelongsToCoach`:
- When a coach is logged in, every query is limited to that coach's rows.
- New rows are assigned to that coach automatically.
- `coach_id` is never fillable from requests.

Policies check ownership again on top of that. Queue jobs and the public client-link endpoints have no logged-in coach, so they must always look rows up through an explicit owner, such as the client link.

## Deploying (single server)

This needs one Linux server with Docker, plus a domain whose DNS points at it. Caddy gets and renews the HTTPS certificate automatically.

1. Copy the project to the server.
2. `cp api/.env.production.example api/.env.production`, then fill it in:
   - app key
   - database password
   - a private S3 bucket
   - Postmark API key
3. `cp .env.db.production.example .env.db.production`, then set the same database password.
4. Run:

```bash
APP_DOMAIN=app.example.com ./deploy.sh
```

Everything is served from one domain:
- `/api` → Laravel
- `/c/` → client pages
- everything else → the coach app

Encrypted database backups are set up in phase 5.
