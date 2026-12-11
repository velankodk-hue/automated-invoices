# Automated Invoices

An internal Laravel app that imports completed work from external systems (first: CDS, a chauffeur dispatch system) through an MCP endpoint.
It checks each hire against a set of blocker rules and creates draft invoices in e-conomic.

## Requirements

- PHP 8.4 (extensions: `pdo_mysql`, `redis`, `intl`, `bcmath`)
- MySQL 8.4 LTS (**not MariaDB**)
- Redis (cache, sessions and queues, run by Horizon)
- Node 22+

> **Local MySQL on older macOS:** macOS 13 can't run MySQL 8.4, so local development there uses MySQL 8.2 in DBngin. CI and production run 8.4. Don't rely on anything that behaves differently between 8.2 and 8.4: for example, foreign keys must reference a primary or unique key, and `mysql_native_password` is off by default in 8.4.

## Local setup (Herd + DBngin)

1. In DBngin, start a MySQL service (8.4, or 8.2 on macOS 13) on port 3306 with user `root` and no password, and a Redis service on port 6379.
2. Create the two databases:
   ```sql
   CREATE DATABASE automated_invoices CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
   CREATE DATABASE automated_invoices_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
   ```
3. Install and configure:
   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   php artisan migrate
   php artisan db:seed --class=RolesAndPermissionsSeeder
   npm ci && npm run build
   ```
4. Herd serves the app at http://automated-invoices.test (the project lives in `~/Herd/automated-invoices`).
5. Run the queue workers with `php artisan horizon`. The dashboard is at `/horizon`: open in the local environment, super admins only elsewhere.

> **No Redis on macOS 13:** Redis won't run there, so in your local `.env` only, set `SESSION_DRIVER=database`, `CACHE_STORE=database` and `QUEUE_CONNECTION=database`. The tables come from the default migrations. Instead of Horizon, run `php artisan queue:work --queue=economic,default`. `.env.example`, CI and production stay on Redis.

Leave the e-conomic tokens in `.env` empty unless you are working on the e-conomic client. Never commit them.

## Users and the first super admin

There is no public registration. Create the first super admin from the command line, then invite everyone else from **Settings → Users & roles**:

```bash
php artisan app:create-super-admin                 # prompts for name, email and password
php artisan app:create-super-admin --name="Jane Doe" --email=jane@example.com --password=...
php artisan app:create-super-admin --email=jane@example.com --promote   # make an existing user super admin
```

The command refuses an email that already exists unless `--promote` is given, and seeds the roles if they are missing. `RolesAndPermissionsSeeder` is safe to run again in production: it adds missing permissions and roles but never undoes changes made in the permission matrix.

Invitations are emailed (`MAIL_MAILER=log` locally, so the link appears in `storage/logs/laravel.log`) and stay valid for 7 days. Super admins, and anyone who can manage users or settings, must turn on two-factor authentication before using the app (Settings → Users & roles → Security).

## Quality gate

Each of these must pass before work counts as done. CI (`.github/workflows/ci.yml`) runs the same checks against MySQL 8.4 and Redis.

```bash
vendor/bin/pint
vendor/bin/rector process --dry-run
vendor/bin/phpstan analyse --memory-limit=1G
php artisan test --parallel
```

Tests run on MySQL (`automated_invoices_testing`). With `--parallel`, Laravel creates one copy of the test database per process.

## Documentation

Design and decisions live in [`docs/`](docs/). Start with `docs/decisions-log.md`, which overrides the other docs where they disagree. Project rules for contributors and AI assistants are in `CLAUDE.md`.
