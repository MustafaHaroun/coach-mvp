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
- `api/tests/Feature/DataIsolationTest.php`: one coach can never read or change another coach's data. **Add every new client-scoped endpoint to `clientRoutes()`.**
- Billing, link-token security and reminder scheduling tests are added in later phases.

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
