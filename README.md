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
4. Herd serves the app at https://automated-invoices.test (the project lives in `~/Herd/automated-invoices`). Keep it secured (`herd secure automated-invoices`) and keep `APP_URL` on https: links in emails and queued jobs are built from `APP_URL`, and an http URL next to the https site gives mixed-content and "preloaded but not used" warnings.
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

## SPA navigation (wire:navigate)

App pages open in place with Livewire's `wire:navigate`; the sidebar, toasts and the screen-reader announcer are persisted (`@persist`). The rules:

- Links get `wire:navigate` from the x-ui components (`x-ui.button`, `x-ui.link`, `x-ui.dropdown.item`, `x-ui.tabs.tab`, …), never by hand. With no `navigate` prop it's on only when the target is a full-page Livewire route (`App\Support\Navigation\NavigateLink`), so guest pages, logout, downloads, Horizon and external links load normally. Pass `:navigate="false"` to opt out.
- Alpine components that listen on `window`/`document` use the `.window`/`.document` modifiers or remove the listener in `destroy()`. Code that must run on every page listens to `livewire:navigated` in `resources/js/app.js`; a `<script>` in the body that must run only once gets `data-navigate-once`.
- A Livewire form (`wire:submit`) whose fields changed since its last successful submit asks before you navigate away or close the tab. Add `data-unsaved-guard="off"` to a form to skip this. Only `wire:model` fields of the form's own component inside a `<form wire:submit>` count: an editor that saves with `wire:click` instead of a form isn't guarded.
- The persisted sidebar is rendered once per full page load: its menu items (permissions) and the CSRF token in the Log out and language forms stay as they were. Anything that regenerates the session token mid-session must do a full page load afterwards, or Log out fails with 419.
- A redirect answering a navigate request (logged out, deactivated, two-factor required) becomes a full page load (`ForceFullRedirectOnNavigate`).

### Manual leak check

Run this after changing the layout, Alpine components or `resources/js/app.js`:

1. Run `npm run build`, sign in as a super admin in Chrome and open the dashboard.
2. Open DevTools → **Performance monitor** and turn on *JS heap size*, *DOM Nodes* and *JS event listeners*. Note the values.
3. DevTools → **Memory** → *Heap snapshot*: take snapshot 1.
4. In the **Console**, run the script below. It visits every sidebar page 50 times, one after another:

   ```js
   (async () => {
       const links = [...document.querySelectorAll('#main-navigation a[wire\\:navigate\\.hover]')];
       const navigated = () => new Promise((resolve) => document.addEventListener('livewire:navigated', resolve, { once: true }));
       for (let round = 1; round <= 50; round++) {
           for (const link of links) {
               const done = navigated();
               link.click();
               await done;
           }
           console.log(`round ${round}`, getEventListeners(window), getEventListeners(document));
       }
       console.log('done');
   })();
   ```

5. Click the bin icon (*Collect garbage*) in the Memory panel, then take snapshot 2.
6. Pass when the *JS event listeners* count ends where it started (it may move while a page loads), when the per-round `getEventListeners` counts in the console stay the same from round to round, and when the heap and *DOM Nodes* stay flat. In snapshot 2, the *Comparison* view against snapshot 1 should show no growing `Detached HTMLDivElement` / `Detached HTMLElement` counts.

## Importing hires (MCP ingest)

Hires arrive through our own MCP server at `/mcp/ingest` (tools `get_sync_state`, `submit_records`, `finish_run`). Each record is stored raw first, then transformed by a queued job (`TransformBatchJob`), so a queue worker must run locally: `php artisan horizon` with Redis, or `php artisan queue:work` with `QUEUE_CONNECTION=database`. Without one, `finish_run` answers `processing`. Results show in **Imports**.

**Without CDS (local test):**
1. Settings → Sources: set the CDS cut-over date (e.g. 2026-11-01) and save.
2. `php artisan ingest:replay tests/Fixtures/cds/records.json --source=cds` sends the fixture through the same pipeline, synchronously. `--run-id=<uuid>` repeats a run (it is stored once).

**With Claude Code and the real CDS connector:**
1. Settings → Sources → MCP access → *Create token*. It is shown once: copy it straight into the command below, never into a chat or a file.
2. Register the server (local Herd site shown):
   ```bash
   claude mcp add --transport http automated-invoices-ingest https://automated-invoices.test/mcp/ingest \
     --header "Authorization: Bearer <token>"
   ```
   Claude Code runs on Node, which doesn't trust Herd's local certificate authority. Start it with
   `NODE_EXTRA_CA_CERTS="$HOME/Library/Application Support/Herd/config/valet/CA/LaravelValetCASelfSigned.pem" claude`.
3. Run the prompt in [`docs/scheduled-task-prompt.md`](docs/scheduled-task-prompt.md). It only reads from CDS.

Tokens can only ingest for their own source, expire after 365 days by default, and are revoked in Settings → Sources. Browser sessions are never accepted on `/mcp/ingest`.

## Countries and trip scope

Every hire's pickup, stops and drop-off get a country from our own data only (no geocoder): country names, a Danish postcode together with its town, place aliases, and staff choices in Settings → Addresses. A hire is domestic only when every real address is in Denmark. When no address resolves, the source's city decides. It runs in a queued job after each import, and `ingest:replay` runs it synchronously.

- `php artisan geo:resolve [--item=H1699] [--source=cds] [--all]` resolves again and reports each hire. Without options it takes the hires that were never resolved or are still unresolved. Run it with `--all` after changing the resolver (`CountryResolver::VERSION`), the country names or the postcodes.
- `php artisan geo:fetch-danish-postcodes` downloads the Danish postcodes and rewrites `database/data/danish-postcodes.csv`; `php artisan db:seed --class=DanishPostcodeSeeder` loads it. Only the committed file is used in production.
- `php artisan geo:generate-country-names` regenerates `app/Services/Geo/CountryNames.php` from ext-intl.

Postcode data: [GeoNames](https://www.geonames.org/) (geonames.org), licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).

## Documentation

Design and decisions live in [`docs/`](docs/). Start with `docs/decisions-log.md`, which overrides the other docs where they disagree. Project rules for contributors and AI assistants are in `CLAUDE.md`.
