# Claude Code Build Prompts

_Paste each prompt into Claude Code in **plan mode** (Shift+Tab), review the plan, then let it build. After each phase: `/check` → "use the code-reviewer agent" → fix → confirm the acceptance criteria yourself → commit → `/clear`._

_Note for Claude Code: this file is for the human running the phases. Only work on the phase you've been given._

---

## Phase 0: Foundation

```
We're building an internal Laravel TALL app that imports completed work from external
systems (first: CDS, a chauffeur dispatch system) and creates draft invoices in e-conomic.

Read first, in this order: CLAUDE.md, docs/decisions-log.md, docs/database-schema.md
(§1 conventions only for now), docs/application-spec.md §4 (build order), and
docs/ingestion-architecture.md §1–3. Don't build any features yet.

This phase is PHASE 0: FOUNDATION only. The project "automated-invoices" was created with
`laravel new` using the Livewire starter kit, Pest and MySQL. It's served by Herd at
http://automated-invoices.test.

Do the following:

1. Runtime and config
   - Require PHP ^8.4 in composer.json. Confirm the installed Laravel is the latest major.
   - config/app.php timezone = 'UTC'. Add an app setting display_timezone = 'Europe/Copenhagen'.
   - config/database.php mysql connection: 'timezone' => '+00:00', strict => true,
     charset utf8mb4, collation utf8mb4_0900_ai_ci.
   - .env.example: MySQL (DB_DATABASE=automated_invoices), Redis for cache, queue and
     session, QUEUE_CONNECTION=redis, APP_URL=http://automated-invoices.test, plus
     placeholder keys ECONOMIC_APP_SECRET_TOKEN,
     ECONOMIC_REST_BASE_URL=https://restapi.e-conomic.com, ECONOMIC_OPENAPI_BASE_URL.
     No real secrets anywhere.
   - Create config/economic.php reading those env keys (no client code yet).

2. Packages (install and publish config/migrations where the package requires it;
   don't add feature migrations from docs/database-schema.md)
   - laravel/sanctum, laravel/mcp, laravel/horizon
   - spatie/laravel-permission, spatie/laravel-settings, spatie/laravel-activitylog
   - brick/money
   - dev: larastan/larastan, rector/rector, driftingly/rector-laravel
     (Pint and Pest are already present)
   Don't add Filament or any admin panel package.

3. App-wide strictness (AppServiceProvider)
   - Model::shouldBeStrict() outside production; never Model::unguard().
   - Date::use(CarbonImmutable::class).
   - DB::prohibitDestructiveCommands() in production.
   - In tests (Pest.php / TestCase): Http::preventStrayRequests().
   - Horizon: an `economic` queue with max 2 processes, and a `default` queue.
     Restrict the Horizon dashboard to the gate viewHorizon (super-admin only, wired in phase 2;
     deny everyone for now outside local).

4. Folder skeleton with a .gitkeep in each, matching CLAUDE.md:
   app/Actions, app/Blockers/{Contracts,Rules,Data}, app/Ingestion/{Contracts,Channels,
   Transformers,Connectors,Data,Support}, app/Services/Economic/{Resources,Data,Exceptions},
   app/Services/Geo, app/Mcp/{Servers,Tools}, app/Enums, app/Data, app/Support,
   resources/views/components/ui

5. Quality gate
   - Make sure pint.json, phpstan.neon (Larastan level 8), rector.php and tests/Arch
     work on this codebase. Fix starter-kit code that fails them rather than lowering levels.
     If an arch preset conflicts with unavoidable starter-kit or framework code, add a narrowly
     scoped ignore with a comment explaining why.
   - .editorconfig (4 spaces PHP, 2 spaces JS/CSS/YAML/Blade, LF, final newline).

6. CI: .github/workflows/ci.yml on push and PR
   - PHP 8.4, MySQL 8.4 and Redis services
   - composer install, npm ci && npm run build
   - vendor/bin/pint --test, vendor/bin/rector process --dry-run,
     vendor/bin/phpstan analyse, php artisan test --parallel

7. README.md: what the app does (2 lines), requirements (PHP 8.4, MySQL 8.4 not MariaDB,
   Redis, Node 20+), local setup with Herd + DBngin, how to run the quality gate,
   and a pointer to docs/.

Acceptance criteria (all must be true before you say you're done):
- `composer install && npm ci && npm run build` succeed on a clean checkout.
- `php artisan migrate:fresh` runs cleanly on MySQL 8.4.
- `/check` passes: Pint, Rector dry-run, PHPStan level 8, Pest (including arch tests).
- The CI workflow file is valid YAML and mirrors the local quality gate.
- No secrets committed; .env is gitignored; .env.example is complete.
- The login page still works at http://automated-invoices.test.

Out of scope: migrations from docs/database-schema.md, UI work, the e-conomic client,
MCP tools. Those are later phases.

When finished, list what you changed, anything you couldn't do, and any decision you
had to make that isn't covered by the docs.
```

---

## Phase 1: Design system and layout shell

```
PHASE 1: DESIGN SYSTEM AND LAYOUT SHELL.

Read first: CLAUDE.md, docs/decisions-log.md (UI section), docs/application-spec.md §3
(Screens) and docs/design/design-direction.md (the approved look, "Fjord"). The
e-conomic screenshots in docs/design/ are background only: do NOT copy their look.

Goal: a reusable Blade component library and app layout in the approved "Fjord" design,
so every later screen is assembled from these parts only.
App name: "Automated Invoices" (configurable in config/app.php).

1. Design tokens
   - Define exactly the tokens in docs/design/design-direction.md as Tailwind theme
     tokens (Tailwind v4 @theme in resources/css/app.css).
   - Fonts: Inter (body) and Space Grotesk (headings, large numbers) via Bunny Fonts,
     with system fallbacks.
   - Spacing, radius and shadow tokens as listed there.
   - Views must use tokens only. No hard-coded hex values in Blade.

2. Components (anonymous Blade components in resources/views/components/ui/, with
   documented props and slots, Livewire-friendly with wire:model passthrough and
   $attributes->merge):
   - button: variants primary / secondary / ghost / danger; sizes sm / md; optional
     leading icon; loading state tied to wire:loading + wire:target; disabled while loading
   - icon-button (needs an aria-label), dropdown (Alpine; keyboard accessible)
   - form: input, select, textarea, checkbox, toggle, date (native),
     field (label + hint + error + a "blocking" state: red border, red label, and a
     short explanation slot used to highlight blocker fields)
   - table: header cells (optional sort indicator), optional checkbox column with
     select-all, hairline row separators, row hover, sticky header, body scrolls inside
     its container (no pagination UI), footer with row count ("Rows: 45" / "Poster: 45"),
     empty state, loading skeleton
   - status-pill: done (teal) / attention (amber) / danger (red) / queued (blue) / neutral
   - scope-chip: DK / Intl / ? (small, bold)
   - filter-pill: rounded status filter with a count; the selected one is ink-filled
   - blocker-card: label, big number, action hint (e.g. "Link 1 client → unblocks 2")
   - blocker-banner: amber panel with icon, title, explanation and action buttons
   - route: ordered stops with a dot line and a country chip per stop
   - badge: numeric count (red for blockers)
   - tabs: blue underline on the active tab, optional count per tab, works with a
     Livewire property (?tab= in the URL)
   - toolbar: primary action slot, "More" dropdown slot, filter slot, icon-button slot,
     right-aligned search input with a ⌘F / Ctrl+F hint; the shortcut focuses the search
   - page-header: large light title, optional subtitle, actions slot
   - modal: centred, Alpine + entangle with a Livewire property, focus trap, Esc to close,
     title, body, footer actions
   - bottom-sheet: slides up from the bottom over the page, drag handle, X button,
     title, optional sub-tabs slot, toolbar slot, max height ~85vh with inner scroll,
     Esc closes, focus trap; used for all detail views
   - alert / banner (info, warning, danger), toast notifications (dispatched from
     Livewire via an event), stat-tile (for the dashboard), empty-state
   - money: formats minor units + currency in Danish style (1.234,56 EUR); amounts
     right-aligned with tabular numbers
   - date / datetime: dd.mm.yy and dd.mm.yy HH:mm in the display time zone
     (Europe/Copenhagen) from UTC values
   Put the formatting logic in app/Support/Format.php (unit-tested), not in Blade.
   Icons: Heroicons via blade-ui-kit/blade-heroicons.

3. Layout (resources/views/layouts/app.blade.php), as in docs/design/design-direction.md
   - Dark sidebar (232px, ink token): app mark + name at the top; main navigation:
     Dashboard, Hires (with an amber count badge of items needing attention), Invoices,
     Clients, Payment links, Imports; at the bottom: Settings, language toggle EN/DA,
     and the user block (name, role, menu with profile and log out). The navigation is
     declared in one menu class, not hard-coded in the layout.
   - Content area on the light ground: page-header (Space Grotesk title, one-line
     description, actions on the right incl. search with a ⌘K hint), then status filter
     pills with counts, then an optional row of blocker summary cards, then content.
   - Sub-sections (e.g. inside Settings) use tabs with the accent underline, not a
     second sidebar.
   - Placeholder pages for each top-level section using the components, with a
     "Coming soon" empty state, so navigation works end to end.
   - Responsive down to 1280px wide (desktop internal tool). Below that, collapse the
     sidebar into a menu button.

4. Starter-kit screens
   - Restyle login, forgot password, reset password, email verification, the 2FA
     challenge (if present) and the profile/settings pages using only the ui components.
   - If the starter kit uses Flux or another UI library, replace it with our components
     and remove the dependency once nothing uses it.

5. Language
   - lang/en.json and lang/da.json. All user-facing strings go through __().
   - The locale is taken from users.locale (add the column via a migration:
     varchar(5) default 'en'), and the toggle updates it. Add middleware to set it.
   - Provide Danish translations for everything in this phase.

6. Component gallery
   - A route /_dev/components, registered ONLY when app()->environment('local'),
     showing every component in every variant and state (including a modal, a bottom
     sheet with tabs, a table with 30 rows, blocking fields, toasts).

7. Accessibility
   - Visible focus rings, keyboard navigation for dropdowns, tabs, modal and bottom
     sheet, aria attributes, and text contrast of at least WCAG AA against the tokens.

Tests:
- Pest unit tests for app/Support/Format.php (money in minor units → "1.234,56",
  negative amounts, 0, EUR/DKK; UTC → Copenhagen dates across DST).
- Feature tests: every placeholder page renders for a logged-in user; guests are
  redirected; /_dev/components returns 404 when the environment isn't local; the
  locale toggle switches the language.
- Blade component render tests for button, status-pill, field (blocking state) and money.

Acceptance criteria:
- The gallery shows every component; the layout and colours match the approved design
  (docs/design/design-direction.md and its two reference screens: the Hires list and the
  H1723 detail sheet).
- No hex colours in Blade; all colours come from tokens.
- Login and profile pages use our components; no Flux or other UI kit remains.
- EN/DA toggle works and persists per user.
- /check passes.

Out of scope: real data, models other than users.locale, permissions (phase 2),
the e-conomic client, MCP tools.

When finished, list the components and their props, the tokens and their sampled
values, and anything you assumed.
```

---

## Phase 2: Users and access

```
PHASE 2: USERS AND ACCESS.

Read first: CLAUDE.md, docs/decisions-log.md, docs/database-schema.md §3.1 (users,
roles and permissions), docs/application-spec.md §3.9 (Users & roles) and §3.11
(Account), and docs/design/design-direction.md. Use only x-ui components and Fjord
tokens for every screen. Work on a branch phase-2-users-access; merge into main at the end.

Goal: real accounts with roles and permissions. A super admin can do everything; other
users can do only what their role allows. No public registration: admins create users.

1. Users table
   - Add is_active (boolean, default true) and last_login_at (datetime(6), null) if
     missing; locale already exists. Update last_login_at on successful login
     (Fortify's login pipeline or a Login event listener).
   - Inactive users can't log in (clear message on the login page) and are logged out
     on their next request if deactivated while signed in.

2. Roles and permissions (spatie/laravel-permission)
   - App\Enums\Permission: a backed enum with exactly the permissions in
     database-schema.md §3.1 (items.view, items.edit, items.exclude,
     blockers.resolve.product, blockers.resolve.merchant_charge, customers.link,
     customers.create, invoices.view, invoices.retry, sources.manage,
     settings.manage, users.manage). Each case has a translated label and a group
     (Hires, Blockers, Clients, Invoices, Administration).
   - App\Enums\Role: super-admin, billing, viewer.
     - super-admin: everything, via Gate::before (no permission rows needed).
     - billing: items.view, items.edit, items.exclude, blockers.resolve.product,
       blockers.resolve.merchant_charge, customers.link, customers.create,
       invoices.view, invoices.retry.
     - viewer: items.view, invoices.view.
   - A seeder (RolesAndPermissionsSeeder) that is idempotent: creates/syncs the
     permissions and the three roles. Safe to run in production.
   - Admins can edit which permissions billing and viewer have, and create extra
     roles; super-admin itself can't be edited or deleted.
   - Never let the last active super admin be demoted, deactivated or deleted.

3. Creating the first super admin
   - Artisan command: php artisan app:create-super-admin (prompts for name, email,
     password with Laravel's Password defaults; --email etc. options for scripts).
     Idempotent: refuses if the email exists, unless --promote is given.
   - Document it in the README. Promote the existing local user
     umer@automated-invoices.test to super admin as part of verification.

4. Settings → Users & roles tab (permission users.manage)
   - Users table: name, email, role, 2FA on/off, status (Active / Deactivated pill),
     last login (x-ui.datetime). Filter by role and status; search by name or email.
   - "Invite user" (modal): name, email, role, language. Creates the user with no
     usable password and sends Laravel's password-reset email as the invitation
     (custom "You've been invited to Automated Invoices" wording, EN/DA by the user's
     locale). Locally MAIL_MAILER=log, so the link appears in storage/logs.
   - User detail in the bottom sheet: change role, deactivate/reactivate, resend
     invite, reset two-factor (clears 2FA so they set it up again). Every change
     needs a confirmation for destructive actions and is written to the activity log.
   - Roles sub-tab: a permission matrix (permissions grouped by area as rows, roles as
     columns, x-ui.checkbox cells). Super admin column is shown checked and locked.

5. Account → Two-factor tab (replaces the phase-2 placeholder)
   - Enable 2FA with Fortify: show the QR code and setup key, confirm with a code,
     then show recovery codes once with a copy button; regenerate codes; disable 2FA
     (requires password confirmation).
   - A setting require_two_factor_for_admins (default true): users with users.manage
     or settings.manage who haven't enabled 2FA are sent to the Two-factor tab after
     login until they do. Super admins included.

6. Authorization everywhere
   - Policies or Gate abilities for every page and action that exists so far.
     Pages check their permission: Hires → items.view, Invoices → invoices.view,
     Clients → customers.link, Payment links → blockers.resolve.merchant_charge,
     Imports → items.view, Settings → settings.manage (Users & roles tab →
     users.manage), Account → any logged-in user.
   - The sidebar only shows items the user may open (the MainMenu items gain a
     permission). Forbidden pages return 403 with a Fjord-styled error page
     (also style 404, 419 and 500).
   - Horizon's viewHorizon gate: super admins only (replace the phase-0 deny-all).
   - The sidebar user block shows the role label instead of the email.

7. Audit
   - spatie/laravel-activitylog logs user created/invited, role changed, permissions
     of a role changed, deactivated/reactivated, 2FA reset, and log-ins (with IP).
   - Show a user's recent activity in their bottom sheet (last 20 entries).

Tests (Pest):
- Every protected route and Livewire action: allowed for the right permission, 403
  otherwise (a dataset over routes × roles).
- Super admin passes every check without permission rows.
- Last active super admin can't be demoted, deactivated or deleted.
- Inactive user can't log in and is logged out when deactivated.
- Invite sends the reset email in the user's language; the link sets a password.
- create-super-admin command: creates, refuses duplicates, --promote works.
- 2FA: enable, confirm, recovery codes, disable; admins without 2FA are redirected.
- The seeder is idempotent (run twice, same result).
- Translations: every new key exists in en.json and da.json.

Acceptance criteria:
- A user without a permission gets 403 on every protected page and action.
- I can log in as a super admin, invite a billing user and a viewer, and see that
  their sidebars and pages differ.
- 2FA works end to end with an authenticator app.
- /check passes; CI is green after merging.

Out of scope: hires, clients, invoices, e-conomic, MCP. Their permissions exist now
and are enforced on the placeholder pages; the real screens come in later phases.

When finished, list the roles with their permissions, the new routes and commands,
and anything you assumed.
```

---

## Phase 3: Data layer

```
PHASE 3: DATA LAYER.

Read first: CLAUDE.md, docs/decisions-log.md, docs/database-schema.md (all of it, v3,
MySQL), docs/ingestion-architecture.md §4–5 and docs/cds-data-findings.md. Work on a
branch phase-3-data-layer; merge into main at the end and push.

Goal: every table, model, enum and factory the rest of the app needs, with the
database itself enforcing the integrity rules. No UI and no external calls in this phase.

1. Migrations: every table in database-schema.md §3.2–3.9 that doesn't exist yet:
   sources, economic_agreements, import_batches, raw_records, source_clients,
   billable_items, item_locations, item_blockers, customer_mappings,
   merchant_charge_decisions, address_country_cache, danish_postcodes, place_aliases,
   city_countries, invoices, invoice_lines, api_logs. Not the deferred ones (§3.10).
   - Exactly the column types in the schema: datetime(6), bigint money in minor units,
     char(3) currency, ascii_bin for refs/codes/hashes, json payloads, ulid route keys.
   - Every CHECK constraint, added with DB::statement in the same migration, using
     the enum values (generate the IN (...) list from the PHP enum, not by hand).
   - The stored generated columns + unique indexes for item_blockers.open_key and
     customer_mappings.active_key, exactly as written in the schema.
   - All foreign keys and indexes listed. restrictOnDelete for financial data,
     cascadeOnDelete only where the schema says cascade.
   - sources.cut_over_date is nullable (the settings_incomplete blocker in phase 7
     catches a missing one). Everything else as specified.
   - down() methods that work.

2. Enums (app/Enums, backed, each with a translated label()):
   SourceChannel, ProductStrategy, ImportBatchStatus, RawRecordStatus, ItemStatus,
   TripScope, LocationRole, BlockerType, BlockerKind, BlockerResolution, MatchMethod,
   CountrySource, InvoiceStatus, InvoiceLineKind, AgreementStatus.
   - ItemStatus::canTransitionTo(ItemStatus $to): bool with exactly the lifecycle in
     schema §4, and allowedTransitions().
   - BlockerType carries kind(), group(), permission() (an App\Enums\Permission case),
     severity() and labelKey(), for all 13 types in application-spec.md §1.5.

3. Models (final, strict types, typed casts and relations with generics):
   Source, EconomicAgreement, ImportBatch, RawRecord, SourceClient, BillableItem,
   ItemLocation, ItemBlocker, CustomerMapping, MerchantChargeDecision,
   AddressCountryCache, DanishPostcode, PlaceAlias, CityCountry, Invoice, InvoiceLine,
   ApiLog.
   - Explicit $fillable (no unguard), enum casts, encrypted casts where the schema
     says (economic_agreements.grant_token, sources.config as encrypted json).
   - ULID route keys on the tables that have a ulid column (HasUlids on that column,
     getRouteKeyName).
   - Microseconds: every model in this phase saves timestamps with microseconds
     ($dateFormat 'Y-m-d H:i:s.u', via one shared trait). The users table and framework
     tables stay as they are.
   - Money: a small App\Support\Money helper on top of brick/money (fromMinor,
     toMinor from a decimal string with half-up rounding, percentage in basis points
     with half-up rounding to the cent). Models with *_minor + currency expose a Money
     accessor (e.g. BillableItem::amount(): ?Money).
   - BillableItem::transitionTo(ItemStatus $to): an atomic
     UPDATE ... WHERE id = ? AND status = ? that throws if the transition isn't allowed
     or the row was changed by someone else (affected rows ≠ 1).
   - Canonical payload hashing: App\Support\PayloadHash::of(array $payload): string
     (keys sorted recursively, json_encode with JSON_UNESCAPED_UNICODE |
     JSON_UNESCAPED_SLASHES, sha256). Used for raw_records and billable_items.
   - Address hashing: App\Support\AddressHash::of(string $address) (trim, lower-case,
     collapse whitespace, then sha256), used by item_locations and the country cache.

4. Settings (spatie/laravel-settings): App\Settings\InvoicingSettings with the keys in
   schema §3.3 (layout, payment terms and VAT zone nullable until phase 4;
   product_international "1002", product_domestic "1008", product_merchant_charge
   "1007", merchant_charge_rate_bps 400, adhoc_customer_number 111,
   auto_link_customers true, missed_run_alert_hours 26).

5. Seeders (idempotent, safe in production):
   - CdsSourceSeeder: the "cds" source (channel mcp_push, transformer
     App\Ingestion\Transformers\CdsTransformer, default_currency EUR,
     importable_statuses ["Hire Complete"], import_window_days 14,
     product_strategy trip_scope, cut_over_date null).
   - CityCountrySeeder for the cds source, from CDS's 48 operating cities:
     Copenhagen DK, Aarhus DK, Billund DK, Amsterdam NL, Barcelona ES, Basel CH,
     Belgrade RS, Bergen NO, Berlin DE, Brussels BE, Budapest HU, Crete GR, Doha QA,
     Dubai AE, Dublin IE, Edinburgh GB, Florence IT, Frankfurt DE, Geneva CH,
     Glasgow GB, Gothenburg SE, Guernsey GG, Hamburg DE, Helsinki FI, Leeds GB,
     Leipzig DE, Lisbon PT, London GB, Lyon FR, Madrid ES, Malaga ES, Milan IT,
     Montpellier FR, Munich DE, Oslo NO, Paris FR, Prague CZ, Reykjavik IS, Rome IT,
     Stavanger NO, Stockholm SE, Thessaloniki GR, Tromso NO, Trondheim NO, Tunis TN,
     Vienna AT, Warsaw PL, Zurich CH. (city_normalized = lower-case, accents folded.)
   - DatabaseSeeder calls these after RolesAndPermissionsSeeder.
   - Danish postcodes and place aliases are NOT seeded here (phase 6).

6. Factories for every model, with useful states (e.g. BillableItem: blocked(),
   queued(), draftCreated(), excluded(), withLocations(['…', '…']), forSource()).
   A test helper that builds a BillableItem from tests/Fixtures/cds/records.json is
   phase 5's job, not this one.

Tests (Pest, MySQL):
- Constraint tests: duplicate (source_id, external_ref) fails; an unknown status
  string fails the CHECK; a second open blocker for the same (item, type, field)
  fails but a resolved one plus a new open one succeeds; a second active customer
  mapping fails but an invalidated one plus a new one succeeds; gross ≠ net + vat
  fails; a negative amount fails; a duplicate invoice per item fails; a duplicate
  draft number per agreement fails.
- ItemStatus: every allowed and forbidden transition (dataset).
- BillableItem::transitionTo: succeeds once; a second concurrent attempt from the
  same old status fails.
- Money: fromMinor/toMinor, "425.00" → 42500, "0.005" rounding, 4% of 42500 = 1700,
  4% of 43730 = 1749 (half-up), DKK and EUR.
- PayloadHash: same data with keys in a different order gives the same hash; a value
  change gives a different hash; survives a round trip through a MySQL json column.
- Microseconds are stored and read back on the new models.
- Seeders are idempotent (run twice, same rows).
- Arch: models final; enums backed; no model uses $guarded = [].

Acceptance criteria:
- php artisan migrate:fresh --seed runs cleanly on local MySQL 8.2 and on CI's 8.4.
- Every rule in schema §5 "Integrity guarantees" is proven by a failing-insert test.
- /check passes; CI is green after merging.

Out of scope: screens, the e-conomic client, MCP tools, transformers, the blocker
engine (only the enums and tables for them).

When finished, list the tables with their row counts after seeding, the enums, and
anything you assumed or had to change from the schema (and why).
```

---

## Phase 4: e-conomic client and settings

```
PHASE 4: E-CONOMIC CLIENT AND SETTINGS.

Read first: CLAUDE.md, docs/decisions-log.md, docs/economic-api-findings.md,
docs/application-spec.md §3.8 (Settings) and §1.5 (blockers that depend on e-conomic),
docs/database-schema.md §3.3 and §3.9 (economic_agreements, settings, api_logs), and
every file in docs/economic-samples/ (real requests and responses from our test
company; build the DTOs and tests from them). Work on a branch phase-4-economic-client;
merge into main at the end and push.

Goal: one well-tested client for e-conomic's REST API, the Settings screens to connect
it and choose invoicing defaults, and full request logging. No hires and no draft
creation from hires yet (phase 8); this phase only builds and proves the client.

1. Configuration and connection
   - config/economic.php: rest_base_url, app_secret_token (env), timeout (15s),
     connect_timeout (5s), retries, a list of production agreement numbers
     (ECONOMIC_PRODUCTION_AGREEMENTS, comma-separated).
   - The grant token lives encrypted in economic_agreements (one row). The
     ECONOMIC_AGREEMENT_GRANT_TOKEN env value is a local-only fallback used when no
     row exists.
   - Production guard: outside production, refuse every call (typed exception, clear
     message) if GET /self reports an agreement number in the production list.

2. App\Services\Economic\EconomicClient (one place for HTTP)
   - Http facade with base URL, X-AppSecretToken + X-AgreementGrantToken headers,
     Content-Type/Accept JSON, timeout and connect timeout.
   - Retries ONLY on connection errors, 429 (respect Retry-After) and 5xx, with
     exponential backoff and jitter; never on other 4xx.
   - Rate limiting with Laravel's RateLimiter (configurable per second), shared by
     web requests and jobs.
   - Error mapping to typed exceptions in App\Services\Economic\Exceptions:
     EconomicValidationException (400, carrying "errors"/"developerHint"/"logId"),
     EconomicAuthenticationException (401/403), EconomicNotFoundException (404),
     EconomicRateLimitedException (429 after retries), EconomicUnavailableException
     (5xx/connection after retries), ProductionAgreementGuardException.
   - Every call is written to api_logs: method, path (never the tokens), status,
     duration, sanitised request body, response body truncated to 64 KB,
     correlation id (one per job/request), e-conomic's logId, and the morph target
     when given. A test asserts no token value ever appears in api_logs.

3. Resources (App\Services\Economic\Resources), returning readonly DTOs
   (App\Services\Economic\Data), built from the sample files:
   - SelfApi: get() → agreement number, company name, user.
   - CustomersApi: find(int $number), findByEmail(string), searchByName(string)
     (filter on name, max 5), create(CustomerData) — customerNumber is OMITTED from
     the JSON when null (e-conomic rejects null and assigns the next free number);
     the response's customerNumber is returned.
   - Reference data: VatZonesApi, PaymentTermsApi, LayoutsApi, ProductsApi,
     CurrenciesApi, CustomerGroupsApi — all() with paging (pagesize up to 1000,
     follow nextPage).
   - DraftInvoicesApi: create(DraftInvoiceData) → draft number + totals;
     find(int $number); findByReference(string $reference) using
     filter=references.other$eq:<ref>; pdf(int $number) → binary.
   - Filter values are URL-encoded correctly ($eq:, special characters in emails,
     names with spaces or "&").
   - Money: amounts go to e-conomic as JSON numbers with exactly 2 decimals, built
     from minor units without float arithmetic (e.g. 13500 → 135.00); amounts read
     back are converted to minor units with brick/money (never via float).
   - Product numbers are strings ("1002"), customer numbers integers.

4. Reference-data cache
   - Cache each reference list for 60 minutes per agreement; a "Refresh from
     e-conomic" action clears it. Customers and drafts are never cached.

5. Settings screens (Fjord, x-ui components only; permission settings.manage)
   - "e-conomic connection" tab:
     - Status pill (connected / invalid / revoked / not connected), agreement name
       and number, last verified.
     - "Connect" / "Replace grant token" (modal; the token is write-only, never shown
       again), then an automatic GET /self; on success status connected.
     - "Test connection" button (GET /self) with a toast result.
     - "Disconnect" (confirmation; clears the token, status revoked).
     - All changes are audited (AuditEvent: EconomicConnected, EconomicTokenReplaced,
       EconomicDisconnected, EconomicConnectionTested).
   - "Invoicing defaults" tab (InvoicingSettings):
     - Dropdowns from live reference data: layout, payment terms, VAT zone; product
       pickers for international (1002), domestic (1008) and merchant charge (1007)
       that only allow existing products; ad hoc customer number checked to exist;
       merchant charge rate (percent input, stored as basis points).
     - "Refresh from e-conomic" button.
     - Validation shows which saved value no longer exists in e-conomic.
     - Audited (InvoicingSettingsChanged with old and new values).
   - Logs tab: an API log table (service, method, path, status pill, duration,
     time) with filters; the bottom sheet shows the sanitised request and response.
     (Permission settings.manage.)

6. Commands
   - php artisan economic:ping → prints agreement name/number and the reference-data
     counts; non-zero exit on failure.
   - php artisan economic:reference → prints layouts, payment terms, VAT zones and
     products as tables (useful for setup).

Tests (Pest; Http::fake + Http::preventStrayRequests; fixtures from
docs/economic-samples/ copied to tests/Fixtures/economic/):
- Each resource parses the real sample responses into DTOs.
- create customer: number omitted when null, included when given; returns the number.
- create draft: the JSON sent matches the sample request shape; 135.00 is sent as a
  number with 2 decimals from 13500 minor units; totals parsed to minor units.
- findByReference and findByEmail: correct URL encoding; empty collection → null.
- Error mapping: 400 (with errors/logId), 401, 404, 429 then success (retried),
  429 forever (rate-limited exception), 500 then success, timeout.
- No retry on 400/404.
- api_logs: one row per call, no token values anywhere, response truncated.
- Production guard: a production agreement number blocks calls outside production.
- Settings screens: permission checks (403 without settings.manage), connect flow
  with a faked GET /self, the token never rendered back, defaults validation.
- Commands: ping success and failure exit codes.

Verification (in addition to /check):
- Against our TEST company (never production): economic:ping succeeds; Settings →
  connection shows the company; the defaults dropdowns are filled; Test connection
  works; the API log shows the calls without tokens.
- Report the reference values you see (layout numbers, payment terms, VAT zones,
  products) so I can confirm the defaults.

Out of scope: hires, building invoices from hires, the draft job, customer
linking UI (phases 5–8). The client methods for them exist and are tested now.

When finished, list the client methods, the exceptions, the settings fields, and
anything you assumed.
```

---

## Phase 5: Ingestion framework, CDS source and MCP tools

```
PHASE 5: INGESTION FRAMEWORK, CDS SOURCE AND MCP TOOLS.

Read first: CLAUDE.md, docs/decisions-log.md (esp. phase 3 and 4 outcomes),
docs/ingestion-architecture.md (all), docs/application-spec.md §2 (MCP tools) and §3.7
(Imports), docs/database-schema.md §3.2 and §3.4, docs/cds-data-findings.md, and
tests/Fixtures/cds/records.json + README. Work on a branch phase-5-ingestion; merge into
main at the end and push.

Goal: CDS records arrive through our MCP server, are stored raw first, transformed by
CdsTransformer into billable items, and are visible in Imports. No country detection
(phase 6), no blocker engine (phase 7), no e-conomic calls in this phase.

0. Conventions added after phase 4 (apply them to every new screen in this phase)
   - Navigation: internal links use the x-ui `navigate` prop (wire:navigate). Bottom
     sheets, tabs and the token "copy" button keep working after a soft navigation.
     No window.addEventListener without cleanup.
   - Forms: every x-ui field renders an id and a name, with <label for>. No
     wire:model.live on text or number inputs (use wire:model or .blur;
     .live.debounce.400ms only where live feedback is needed).
   - No external calls or slow queries in mount()/render(); heavy parts use #[Lazy]
     with a skeleton.
   - Large lists (Imports batches, raw records in the batch sheet) are paginated or
     loaded in chunks server-side, never all rows at once.
   - Sensitive actions (create/revoke an MCP token, move the cut-over date earlier,
     deactivate a source) use the same password step-up as the e-conomic connection,
     and are audited so they appear under Settings → Logs → Activity.
   - Before starting: confirm main contains the hardening, spa-navigation and
     perf-settings work and that CI is green. If not, stop and tell me.

1. Groundwork from earlier phases
   - api_logs are written on a separate database connection ("logs", same database)
     so rows survive a rolled-back transaction. Test it.
   - ULID route binding accepts upper- and lower-case ULIDs.

2. Contracts and data (app/Ingestion)
   - Contracts: Channel, Transformer (version(): string, transform(RawRecord):
     TransformResult), SourceConnector (interface only; no implementation yet).
   - Data (readonly): BillableItemData, ClientData, LocationData, TransformResult
     (item or a list of field errors).
   - SourceRegistry: resolves a Source's transformer class from sources.transformer
     (only classes implementing Transformer; anything else is a configuration error).

3. CdsTransformer: exactly the rules in ingestion-architecture.md §5, plus:
   - App\Ingestion\Support\WindowsTimeZoneMap: Windows time-zone IDs → IANA from the
     CLDR windowsZones table (territory 001), covering at least every zone in CDS's
     city list (Romance, W. Europe, Central Europe, Central European, FLE, GTB, GMT,
     Greenwich, Arab, Arabian…). Unknown zone → rejected record.
   - Local pickup time + zone → UTC (DST-safe). pickup_time_tbc=true is accepted but
     recorded in the item (the time is a placeholder).
   - hire.hire_ref must equal report_row.hireNo; amounts via App\Support\Money::toMinor
     from the decimal value (never float arithmetic); null prices stay null.
   - Placeholder addresses (case-insensitive, trimmed): "as directed", "tbc", "tba",
     "n/a", "", "-". Stops in stop_no order.
   - client_reference = client_refs values joined with " / ".
   - Personal data (passengers, booker, chauffeur phones) stays only in the payload.
   - Expected results for each case in tests/Fixtures/cds/records.json (its "_case"
     notes): H1699 85.00 EUR, 2 locations; H1720 amount null, 5 locations incl. a "TbC"
     placeholder; H1723 135.00; H1725 145.00; H1727 rejected (status "Not Started").

4. IngestPipeline (app/Ingestion/IngestPipeline.php)
   - Stage 1 (synchronous, in the MCP request): create/continue the import_batch, store
     every record as a raw_record (status pending, payload, PayloadHash), commit.
   - Stage 2 (queued job TransformBatchJob, default queue): for each pending record:
     transform → canonical validation (status in the source's importable_statuses,
     service date not before the source's cut_over_date, currency, dates) → upsert:
     - source_client by (source, external_code): create or update name/email/phone,
       last_seen_at; raw_payload = the client part.
     - billable_item by (source, external_ref): new → status received; same hash →
       duplicate; changed and not yet draft_created → updated (fields refreshed,
       item_locations replaced); changed after draft → changed_after_draft
       (changed_after_draft_at set, item untouched otherwise).
     - item_locations with AddressHash and is_placeholder; country_code null and
       trip_scope 'unresolved' for now.
     - Client with is_excluded → item excluded via transitionTo with reason
       "client excluded".
     - Same-source rule: the item's client and batch must belong to the same source.
     - Race-safe: a unique-key collision is handled as duplicate/updated, never a 500.
     - raw_record gets its final status, errors, transformer_version and the item id.
     - Batch counters updated; events ItemIngested / ItemUpdatedFromSource dispatched
       after commit (no listeners yet).
   - Rejections never stop the batch.

5. MCP server (laravel/mcp)
   - routes/ai.php: Mcp::web('/mcp/ingest', IngestServer::class) with auth:sanctum and
     a throttle. Tools: get_sync_state, submit_records, finish_run exactly as in
     application-spec.md §2.2–2.4, each taking "source". A token may only act for
     sources it has the ability ingest:<source_key> for.
   - get_sync_state: window_start = max(today − import_window_days, cut_over_date);
     if cut_over_date is null, the tool returns an error "cut-over date not set" (no
     import before it's configured). known_refs = refs already stored in the window.
   - submit_records: envelope validation (source active, run fields, 1–50 records,
     each with external_ref and raw.{client,hire,report_row}, request ≤ 2 MB);
     idempotent by (source, run_id, batch_index): a repeated batch returns the same
     result without storing twice. Returns "received" per record.
   - finish_run: waits up to 20 s for the batch's transform job(s), then closes the
     batch, compares declared_row_count and declared_total (sum of
     fullRevenueIncTax, null as 0) with what was received → completed or
     completed_with_errors; returns totals, checksum_match and rejected refs with
     their errors. Updates sources.last_import_at.
   - Tool descriptions are written for an LLM caller: precise, with the exact input
     shape and an example.

6. Service users and tokens
   - Each source gets a service user (e.g. "cds-scheduler"), created on first token
     issue. Service users can never log in through the web (and can't be invited,
     promoted or shown as normal users).
   - Tokens: Sanctum personal access tokens with ability ingest:<source_key> and an
     expiry (default 365 days). Shown once on creation.

7. Settings → Sources tab (permission sources.manage)
   - Per source: active toggle, default currency, importable statuses (multi-select of
     CDS's statuses: Hire Complete, Client dropped, Cancelled - Chargeable, No Show,
     Cancelled), import window days, cut-over date (date picker + "1st of this month" /
     "1st of next month"; moving it EARLIER shows a warning and needs confirmation),
     duplicate check until, product strategy (read-only for CDS).
   - MCP access: create token (shown once, copy button), list tokens with last used
     and expiry, revoke. Audited.
   - Clients sub-view is NOT built here (phase 7).

8. Imports screen (permission items.view; re-transform needs items.edit)
   - Batches table: source, started, finished, window, received, accepted, duplicate,
     updated, changed after draft, rejected, checksum ✓/✗, status pill.
   - Batch bottom sheet: every raw record with its result pill and errors;
     "Re-transform" for rejected records (runs the current transformer version again).

9. Local testing tools
   - php artisan ingest:replay {file} --source=cds [--run-id=]: reads a file shaped like
     tests/Fixtures/cds/records.json and runs exactly the same pipeline (both stages,
     synchronously), printing per-record results.
   - docs/scheduled-task-prompt.md: the prompt the scheduled Claude task will use
     (application-spec §2.5), written so it can also be pasted into Claude Code
     locally with the CDS connector and our local MCP server.
   - README: how to register the local MCP server in Claude Code
     (claude mcp add --transport http …/mcp/ingest with the bearer token) and run the
     prompt against the CDS connector for an end-to-end test.

Tests (Pest):
- CdsTransformer against every case in records.json (amounts, UTC times across DST,
  locations and placeholders, client, rejection of H1727, hireNo mismatch, unknown
  time zone).
- WindowsTimeZoneMap: every CDS city's zone maps; unknown → null.
- Pipeline: new / duplicate / updated / changed_after_draft / rejected (status,
  before cut-over, invalid), excluded client, same-source violation, concurrent
  upsert collision, raw stored even when transform fails.
- MCP tools via laravel/mcp's testing helpers: auth required, wrong-source ability
  refused, envelope errors, 51 records refused, idempotent batch, get_sync_state
  window with and without cut-over, finish_run checksum match and mismatch.
- ingest:replay on the fixture file gives the expected results and is idempotent.
- Sources tab and Imports screen: permissions, token shown once, earlier cut-over
  warning, re-transform.
- api_logs survive a rolled-back transaction.

Verification (in addition to /check):
- Set a cut-over date for CDS locally, run ingest:replay on the fixture, check Imports.
- Create a CDS token, register the local MCP server in Claude Code, and (I'll do this
  with you) run docs/scheduled-task-prompt.md against the real CDS connector for the
  last 14 days. Report the batch result.

Out of scope: country detection (phase 6), blockers and the Hires screen (phase 7),
drafts (phase 8), the real scheduled task (phase 10).

When finished, list the tools with their input/output, the pipeline result types, the
settings fields, and anything you assumed.
```

---

## Phase 6: Country detection and trip scope

```
PHASE 6: COUNTRY DETECTION AND TRIP SCOPE.

Read first: CLAUDE.md, docs/decisions-log.md (Confirmed → Trip scope and Country
detection; Phase 5 outcomes), docs/database-schema.md §3.4 (item_locations) and §3.7
(address_country_cache, danish_postcodes, place_aliases, city_countries),
docs/application-spec.md §1 (rule 9 trip_scope_unresolved, "rules are pure") and §3.6
(Addresses), docs/cds-data-findings.md (F4–F6), and tests/Fixtures/cds/addresses.json
+ README. Work on a branch phase-6-country-resolver; merge into main at the end and push.

Goal: every location of every hire gets a country (or is honestly "unresolved"), and
every hire gets a trip scope: domestic (all real locations in Denmark), international,
or unresolved. No blocker engine yet (phase 7 reads trip_scope); no e-conomic calls;
no external geocoder.

0. Conventions (as in phase 5, section 0): navigate prop, ids/names on fields, no
   wire:model.live on text inputs, no slow work in mount()/render(), paginated lists,
   audited changes. Plan mode first; ask when the docs don't settle something.

1. Reference data
   - Danish postcodes: a committed data file database/data/danish-postcodes.csv
     (postcode, town), produced once by php artisan geo:fetch-danish-postcodes from
     Dataforsyningen/DAWA's public postnumre endpoint (no key). If the endpoint isn't
     reachable, stop and tell me. A seeder loads the CSV idempotently into
     danish_postcodes (town_normalized via TextNormalizer: lower-case, accents folded,
     "København K" also matchable as "københavn"). Safe in production.
   - Country names: App\Services\Geo\CountryNames, a committed PHP data file generated
     from ext-intl (Locale::getDisplayRegion) for every ISO 3166 code in English and
     the local languages we see (da, nb, sv, fi, is, de, fr, nl, it, es, pt, pl, cs, hu,
     el), plus extras: UK, U.K., United Kingdom, England, Scotland, Wales, Holland,
     Czechia, UAE, USA. Normalised like the addresses. Document how to regenerate.
   - place_aliases seeder (idempotent, editable later): airport codes and names and
     city names that appear without a country, at least: cph, kastrup, copenhagen,
     kobenhavn, kobenhavns lufthavn, billund, aarhus, zrh, zurich, zurich airport,
     arlanda, gardermoen, osl, kef, hel, vantaa, bud, ory, cdg, dub, lhr, heathrow,
     gatwick. Each with country_code and a note.
   - city_countries is already seeded for CDS (48 cities); keep it.

2. CountryResolver (App\Services\Geo\CountryResolver), pure: reads only our database
   (loaded once per run, memoised), never the network.
   resolve(string $address): Resolution {country_code|null, method (manual, country_name,
   postcode_town, alias), confidence 0–100, evidence (the matched text)}.
   Order:
   a. Placeholder (the phase 5 list) → not resolved, never cached.
   b. address_country_cache by AddressHash with source manual → that country (always wins).
   c. Country name: split on commas, scan segments from the RIGHT; the first segment
      that contains a country name as a whole word wins. If segments name two different
      countries, the rightmost wins with lower confidence. Accent- and case-insensitive.
   d. Danish postcode + town TOGETHER: a 4-digit token that exists in danish_postcodes
      AND that postcode's town appears in the same address → DK. A postcode alone never
      decides (1134 Budapest, 2060/2061 Norway).
   e. Alias: whole-word match of a place_aliases entry → its country.
   f. Otherwise unresolved. Never "not found = foreign".
   Cache: write rule results to address_country_cache (source rule, confidence,
   resolver_version). Add a resolver_version column; when the resolver version or the
   alias/postcode data changes, rule results are recomputed (manual ones never).
   All 37 cases in tests/Fixtures/cds/addresses.json must pass exactly.

3. Trip scope (App\Services\Geo\TripScopeResolver) per billable item, over its
   item_locations in order (placeholders ignored):
   - Any real location resolved to a non-DK country → international.
   - All real locations resolved to DK → domestic.
   - Some resolved DK and some unresolved → unresolved (never guess Denmark; a stop
     could be in Malmö). 
   - No real location at all, or none resolved: city fallback from the hire's CDS city
     via city_countries (source city_fallback, low confidence) → domestic if DK,
     international otherwise; city unknown → unresolved.
   - Write item_locations.country_code (+ how it was resolved) and
     billable_items.trip_scope (+ trip_scope_resolved_at). If the hire's CDS city isn't
     stored on billable_items yet, add a column, fill it in the transformer and
     backfill it from the latest payload (it must not change the data hash).
   - When trip_scope changes, dispatch TripScopeChanged (after commit; phase 7 listens).

4. When it runs
   - After ItemIngested / ItemUpdatedFromSource: a queued ResolveItemCountriesJob
     (unique per item). ingest:replay runs it synchronously.
   - php artisan geo:resolve [--item=] [--source=] [--stale] [--all]: re-resolves and
     prints a summary (domestic / international / unresolved counts, changes).
   - After any edit on the Addresses screen: re-resolve only the affected items (by
     address_hash, alias or city), queued.

5. Settings → Addresses tab (lists: settings.manage; the country cache can also be
   edited with blockers.resolve.product)
   - Country cache: address, country, method/source, confidence, resolved by, updated;
     filter by source and "unresolved addresses in open hires"; search. Set or change
     a country (manual, "resolved by" = user). Paginated.
   - Unresolved list: every unresolved real address with how many hires use it; set its
     country in one click ("fix once, unblock many").
   - Aliases: add / edit / delete. City → country per source: add / edit.
   - Danish postcodes: count and last import date (read-only).
   - Every change audited (AuditEvent: AddressCountrySet, PlaceAliasChanged,
     CityCountryChanged) and shown under Logs → Activity.

6. Hire data shown elsewhere: no Hires screen yet (phase 7). Make sure the Imports
   batch sheet can show each accepted record's resulting trip scope.

Tests (Pest):
- Every case in addresses.json (dataset), including the traps.
- Resolver unit tests: rightmost country wins; two countries; Danish spelling
  (Danmark), Norge; postcode without town → not DK; postcode + town → DK; alias only
  (Zurich operator note); manual cache beats rules; resolver_version bump recomputes
  rule entries but keeps manual ones; placeholders never cached.
- Trip scope: all DK → domestic; DK + foreign → international; foreign + unresolved →
  international; DK + unresolved → unresolved; only placeholders → city fallback (DK →
  domestic, Paris → international); unknown city → unresolved; manual fix re-resolves
  every hire using that address.
- Fixture hires end to end (ingest:replay then geo:resolve): report each hire's scope.
- Addresses tab: permissions, audit, re-resolve dispatched only for affected items.
- No HTTP during resolve (Http::preventStrayRequests); the resolver makes a bounded
  number of queries per batch (assert query count).

Verification (in addition to /check):
- php artisan geo:resolve --all on the local data (the fixture hires plus the real
  ones from the live run: H1506, H1754, H1767, H1726, H1768). Report per hire: route
  countries, trip scope and method. I'll compare with the CDS addresses.
- Report the unresolved addresses, if any.

Out of scope: blockers and the Hires screen (phase 7), products and invoices (phase 8),
any geocoding service.

When finished, list the resolver order with an example per step, the new columns and
commands, and anything you assumed.
```

---

## Phase 7a: Blocker engine, Hires screen and Payment links

_Phase 7 is split in two. 7a: the engine, every rule, the Hires screen and the fixes that need no e-conomic call. 7b: customers (candidate lookup, link/create, Clients screen, go-live matching) and the duplicate check._

```
PHASE 7A: BLOCKER ENGINE, HIRES SCREEN AND PAYMENT LINKS.

Read first: CLAUDE.md, docs/decisions-log.md (all, especially the "for later" notes for
phase 7 and the Phase 5 and 6 outcomes), docs/application-spec.md §1 (blocker engine,
all of it) and §3.2–3.3 (Hires, Payment links), docs/database-schema.md §3.4–3.7,
docs/design/design-direction.md and the reference canvas markup in docs/design/reference/
(the Hires list and the H1723 detail sheet). Work on a branch phase-7a-blockers; merge
into main at the end and push.

Goal: every open hire is checked by the blocker engine; staff see the Hires list with
blockers and can fix everything that needs no e-conomic call. Items with zero blockers
become queued (the draft job comes in phase 8). Customer linking is phase 7b: rule 7
(customer_not_linked) is built now, but its fix modals come in 7b.

0. Conventions as in phases 5–6 (navigate prop, ids/names, no wire:model.live on text
   inputs, nothing slow in mount()/render(), server-side pagination, audited changes,
   EN + DA). Plan mode first; ask where the docs don't settle something.
   Also fix the placeholder pages' "Coming soon" text: Invoices → phase 8, Clients →
   phase 7b, and remove the Hires placeholder.

1. Lifecycle follow-ups (from the decisions log)
   - Add queued → blocked (a queued item whose data changed and now has violations).
     A queued item that still has 0 violations stays queued: never request a
     transition to the same status.
   - Un-exclude only for items excluded by a person, never for automatic exclusions
     (client excluded). Keep before_cut_over and status_not_importable as blockers
     (spec rules 3–4), not exclusions.

2. Engine (app/Blockers, exactly as spec §1.2–1.3)
   - BlockerRule contract, BlockerViolation, EvaluationContext (one per batch, eager
     loaded, no N+1), BlockerRegistry (container tag, ordered), BlockerEngine::evaluate.
   - Evaluate items in received, blocked, failed and queued. Per item: short
     transaction with lockForUpdate; diff against open COMPUTED blockers (insert / keep
     and refresh message and context / auto_clear); never touch RAISED ones; set
     open_blocker_count; status blocked if > 0, queued if 0 (via transitionTo, only when
     the status actually changes). After commit: ItemBlocked / ItemUnblocked /
     ItemQueued events. No draft job yet: ItemQueued has no listener in this phase.
   - Items whose trip scope hasn't been resolved yet (trip_scope_resolved_at null) are
     skipped, not blocked: ResolveItemCountries triggers the evaluation when it
     finishes. So ItemIngested / ItemUpdatedFromSource lead to resolve → evaluate, never
     to a premature trip_scope_unresolved blocker.

3. Rules 1–10 (spec §1.5), one final class each, pure (database only):
   1 economic_connection_failed, 2 settings_incomplete (layout, payment terms, VAT zone,
   products 1002/1008/1007, ad hoc customer, source cut-over), 3 before_cut_over (local
   service date, as in phase 5), 4 status_not_importable, 5 amount_invalid (null or
   ≤ 0), 6 currency_not_enabled, 7 customer_not_linked (no active mapping; candidates in
   context come in 7b), 8 adhoc_recipient_missing, 9 trip_scope_unresolved (field per
   unresolved real location), 10 merchant_charge_unanswered.
   - Rule 6 must not depend on a cache that expires: store the agreement's enabled
     currencies on economic_agreements (json + refreshed_at), filled on connect,
     "Refresh from e-conomic" and a daily scheduled refresh. The rule reads that column.
     Never set → treat as unknown and don't block (log once), so a cold start doesn't
     block every hire.
   - Raised types 11–13: enum support, display, and the generic clear/override flow
     (super admin, note required) now; the jobs that raise them come in 7b and 8.
   - The ADHOC client: is_adhoc is set when a source client with code ADHOC is first
     ingested (CDS rule, in the transformer/upsert, not hard-coded in the engine).

4. Triggers (spec §1.4) for what exists now: resolve finished, TripScopeChanged,
   AddressCountrySet / alias / city changes (through their re-resolve), InvoicingSettings
   saved, Source updated, e-conomic connected / replaced / disconnected / tested OK,
   MerchantChargeDecided, SourceClientUpdated (flags), a nightly safety-net re-check.
   Bulk re-checks: queued RecheckBlockersJob in chunks of 200 (unique per scope); a
   single item from the sheet is re-checked synchronously.

5. Invoice lines (pure, reused by phase 8)
   - App\Actions\Invoicing\BuildInvoiceLines(BillableItem): the lines the draft will
     have: product 1008 if trip scope domestic, 1002 if international; one line with
     the hire amount and a description (hire ref, date, route short form); if the
     merchant decision applies, a 1007 line of rate_bps of the hire amount, half-up to
     the cent (100.00 → 4.00, total 104.00). Returns lines and totals in minor units.
     Throws/returns "not buildable" while blockers that affect lines are open.
   - Used by the sheet's Invoice preview tab now; phase 8 sends exactly this.

6. Hires screen (spec §3.2; items.view)
   - Status pills with counts (All, Needs attention = blocked, Queued, Draft created,
     Failed, Excluded, Changed after draft), blocker summary cards (counts per blocker
     type, click filters the list), filters (source, pickup date range, client, blocker
     type, scope, status), search (hire ref, booking ref, client). Server-side
     pagination (50), sortable by pickup date and amount; counts computed with grouped
     queries. Columns as in the spec. Sidebar Hires badge = blocked count.
   - Bulk: Re-check, Exclude (reason required, items.exclude), Retry failed (later).
   - Hire bottom sheet (?hire=<ulid>): header with status, client, amount and actions;
     blocker panel first (grouped System → Customer → Product → Pricing → Amount; a fix
     button only with that blocker's permission, otherwise "Needs: <permission>"; green
     "No blockers" / "Queued for draft creation" when clear); sub-tabs Hire (route with
     each location's country, method and confidence), Client (source client, flags,
     mapping or "not linked"), Chauffeur & partner, Pricing (all source price parts,
     invoiced amount, merchant decision), Invoice preview (BuildInvoiceLines), History
     (activity, blocker history, raw record revisions, related API calls). Blocking
     fields highlighted with the explanation.

7. Fix modals in this phase (each: authorize, validate, audit, then re-check the
   item synchronously and every other affected item queued)
   - Resolve country: per unresolved location; "Remember for this address" on by
     default (uses SetAddressCountry from phase 6, so every hire with that address is
     re-resolved and re-checked).
   - Merchant charge: "Paying by payment link?" Yes/No, date, note; shows the 1007 line
     on Yes. Writes merchant_charge_decisions (source, external_ref).
   - Client flags in the sheet's Client tab: may_pay_by_link, is_adhoc, is_excluded
     (customers.link; excluding a client asks for confirmation and excludes its open
     items with reason "client excluded"). The Clients screen reuses these actions in 7b.
   - Ad hoc recipient: name and address (items.edit).
   - Exclude / un-exclude (items.exclude; reason required; un-exclude only for manual
     exclusions).
   - Override a raised blocker (super admin, note required).

8. Payment links screen (spec §3.3; blockers.resolve.merchant_charge)
   - Register of decisions: source, hire ref, client, applies, date, recorded by,
     imported yet. Record form: source + hire ref (works before import; when the hire
     arrives later, rule 10 sees the decision), Yes/No, date, note. Paginated, search.

Tests (Pest):
- Every rule: pass, fail, appliesTo guard, field paths (dataset per rule).
- Engine: diff (new / kept / auto-cleared), raised untouched, counts, status changes
  incl. queued → blocked, no same-status transition, events after commit, no N+1
  (query count for 200 items), concurrency (two evaluations of one item).
- Resolve → evaluate ordering: a fresh ingest never gets a transient
  trip_scope_unresolved blocker.
- Currency rule with stored currencies, without (not blocking), and after refresh.
- "Fix once, unblock many": one country fix / one merchant decision / one client
  flag re-checks every affected item, and items with 0 blockers become queued.
- BuildInvoiceLines: domestic 1008, international 1002, 100.00 + 4% → 104.00, 437.30
  → 17.49, no 1007 line when the decision is No or the client can't pay by link.
- Hires screen: permissions per fix ("Needs: …"), filters, search, pagination, counts,
  sheet tabs, upper-case ULID in ?hire=.
- Payment links: record before import, then ingest → rule 10 satisfied.

Verification (in addition to /check):
- On the local data (9 hires): run the engine and report per hire: blockers (type),
  status. Expected now: every hire blocked at least by customer_not_linked (7b),
  H1720 also amount_invalid; trip scope resolved for all.
- Open the Hires screen in the browser: list, a sheet, one country fix and one
  merchant decision; report what you saw.

Out of scope: customer lookup/link/create, Clients screen, go-live matching, the
duplicate-check job (7b); the draft job and Invoices (8); dashboard and notifications (9).

When finished, list the rules with their permissions, the triggers, the modals, any
lifecycle or schema change, and anything you assumed.
```

---

## Phase 7b: Customers, Clients screen and duplicate check

```
PHASE 7B: CUSTOMERS, CLIENTS SCREEN AND DUPLICATE CHECK.

Read first: CLAUDE.md, docs/decisions-log.md (all; especially Phase 4 VAT zone rule,
e-conomic findings, Phase 7a outcomes), docs/economic-api-findings.md,
docs/application-spec.md §1.5 rules 7, 11, 12, §1.6 (external checks) and §3.5
(Customers), docs/database-schema.md §3.6 (customer_mappings). Work on a branch
phase-7b-customers; merge into main at the end and push.

Goal: every source client can be linked to an e-conomic customer (automatically when
it's certain, otherwise by staff in a few clicks), new customers can be created from
the app, and possible duplicate invoices are flagged. After this phase a hire can
reach 0 blockers on real data.

0. Conventions as in phases 5–7a. e-conomic calls never run in mount()/render();
   interactive searches are synchronous web calls (1 retry), everything else runs on
   the `economic` queue, rate-limited, through the existing EconomicClient and
   api_logs. Plan mode first; ask where the docs don't settle something.

1. Mappings
   - CustomerMapping per (source_client, agreement), as in the schema (active_key).
     Actions: LinkCustomer (verify the number with GET /customers/{n} first: it must
     exist and not be barred; store its name), UnlinkCustomer (invalidates with a
     reason), RelinkCustomer. Each audited, then fires CustomerLinked /
     CustomerMappingInvalidated → re-check all open hires of that client (7a engine).
   - Several source clients may share one e-conomic customer.
   - Ad hoc: a client with is_adhoc gets an automatic adhoc_default mapping to the
     settings' adhoc_customer_number (checked to exist, as in phase 4) when it's first
     seen or flagged, and when the ad hoc customer number setting changes.
   - Mappings belong to an agreement: switching agreements (test → production) leaves
     every client unlinked for the new agreement until it is linked there (go-live
     matching, §4). Old mappings stay for history.

2. FindCustomerCandidatesJob (spec §1.6)
   - Once per unmapped source client per import batch (and on demand: "Search
     again"). Searches e-conomic by email (filter email$eq) and by name
     (searchByName, max 5). Exact name AND exact email (case-insensitive, trimmed)
     on exactly one customer → auto-link (auto_exact), if the auto_link_customers
     setting is on. Otherwise up to 5 candidates (number, name, email, matched on)
     are stored in rule 7's blocker context and shown in the sheet.
   - Barred customers are never auto-linked and are marked in the candidates.
   - Unique per client; skipped when a mapping exists; failures logged, retried, and
     never block ingest.

3. Fix modals (from the hire sheet's rule 7 card and the Clients sheet)
   - Link customer (customers.link): the stored candidates first, plus a search box
     (by number, name or email; synchronous search on submit, results shown with
     barred status). Choosing one runs LinkCustomer.
   - Create customer (customers.create): prefilled from the source client (name,
     email, phone); currency = the source's default currency; payment terms, customer
     group and layout from InvoicingSettings (add customer_group_number to the settings
     and the Invoicing defaults tab if missing, default 1); VAT zone chosen in the
     modal, defaulting to default_vat_zone_number (EU / Abroad / Domestic per the
     phase 4 rule, the accountant confirms for production); number: "Let e-conomic
     assign" (default; omit customerNumber) or "Type a number" (checked free first).
     Synchronous POST /customers; on success LinkCustomer (admin_created). On a 400,
     show e-conomic's message in the modal; never retry a POST blindly (phase 4 rule).
   - Both audited and both re-check the client's open hires.

4. Clients screen (spec §3.5; customers.link, creating needs customers.create)
   - Replaces the placeholder. Tabs: Linked · Unlinked · Excluded, with counts.
     Columns: source, client code, name, email, e-conomic no. + name, match method,
     flags (Ad hoc · Pays by link · Excluded), open hires. Filters, search, paginated.
   - Client sheet: details, mapping and its history, flags as switches (reusing 7a's
     UpdateSourceClientFlags), Link / Relink / Unlink / Create, candidates, "Search
     again", and the client's open hires (links to the Hires list filtered by client).
   - Go-live matching (a sub-tab or toolbar action): every unlinked client next to
     its candidates, with "Link" per row and "Link all exact matches" (only exact
     name + email). "Find candidates for all unlinked" queues the lookup job for each
     (rate-limited, progress shown).

5. CheckDuplicateInvoiceJob and rule 12 (raised)
   - Once per hire at ingest (after resolve), only while the hire's service date is on
     or before the source's duplicate_check_until (null → no check). Searches
     e-conomic drafts and booked invoices for the hire ref (references.other$eq, and
     as available notes.heading / textLine1 $like). Verify which filters the booked
     invoices endpoint supports against our test company and record the finding in
     docs/economic-api-findings.md.
   - A match raises possible_duplicate_invoice (raised blocker; context: invoice type,
     number, date, customer, amount). Cleared by: Exclude the hire, or super-admin
     override with a note (7a's OverrideBlocker). The job clears its own blocker if a
     later check finds nothing.
   - Ask me before building how the team references hires on invoices made by hand
     today (references.other? heading? line text?); the search must cover that.

6. Rule 11 (customer_invalid_in_economic) is raised by the draft job in phase 8; here,
   make sure LinkCustomer / RelinkCustomer clear it and re-check.

Tests (Pest; Http::fake with the sample responses):
- LinkCustomer: exists → linked; barred or 404 → refused; audit; re-check of every
  open hire of the client; several clients → one customer.
- Ad hoc auto-mapping; the setting changes → mapping updated.
- Candidate job: exact match → auto_exact (setting on), not when off, not when two
  customers match, never barred; candidates stored in the blocker context; skipped
  when mapped; unique per client.
- Create customer: number omitted vs given, 400 shown in the modal, no retry of the
  POST, mapping admin_created, VAT zone default.
- Agreement switch: clients unlinked for the new agreement; old mappings kept.
- Duplicate job: match raises, no match clears, outside the date window not run,
  override works.
- Clients screen and go-live matching: permissions, tabs, "Link all exact matches"
  only exact ones.
- End to end on fixtures: link the clients → hires reach 0 blockers → queued (except
  H1720: amount).

Verification (in addition to /check), against our TEST company only:
- Run the candidate lookup for the local clients and report what it found and
  auto-linked. Link or create the rest (I'll tell you which, or use "Let e-conomic
  assign" on the test company).
- php artisan blockers:recheck --all: report per hire; expected all queued except
  H1720 (amount missing).
- Browser: Clients screen, go-live matching, one link and one create.

Out of scope: draft creation (phase 8), the Invoices screen, notifications.

When finished, list the actions, jobs, screens, the e-conomic calls each makes, the
duplicate-check findings and anything you assumed.
```

---

## Phase 8: Draft invoices

```
PHASE 8: DRAFT INVOICES.

Read first: CLAUDE.md, docs/decisions-log.md (all; especially the phase 4 retry rule
and VAT zone rule, the phase 5 deferred-update notes, the phase 7a/7b notes for phase 8),
docs/economic-api-findings.md and docs/economic-samples/ (the draft request/response),
docs/application-spec.md §1.5 rules 11 and 13, §1.6 (CreateDraftInvoiceJob) and §3.4
(Invoices), docs/database-schema.md §3.8 (invoices, invoice_lines). Work on a branch
phase-8-drafts; merge into main at the end and push.

Goal: every queued hire becomes exactly one draft invoice in e-conomic, never two,
with exactly the lines BuildInvoiceLines shows in the preview. Failures land in the
right place (blocked with a raised blocker, or failed for a person to retry). Drafts
only: no booking, no sending.

0. Conventions as before. Plan mode first; ask where the docs don't settle something.
   Groundwork: job timeouts must be shorter than the queue's retry_after on every
   connection (7b found RecheckBlockersJob at 900 s vs retry_after 90 s, so a long
   job could run twice). Fix it (smaller chunks per job and/or per-queue retry_after),
   and add a test/arch rule that every job's timeout < its connection's retry_after.

1. Safety switch
   - InvoicingSettings::auto_create_drafts (default OFF), on the Invoicing defaults tab,
     audited. Off: queued hires wait; the Hires list shows "Queued (drafts paused)" and
     a "Create drafts now" action (invoices.retry) for selected or all queued hires.
     On: ItemQueued dispatches the job.

2. CreateDraftInvoiceJob (economic queue; unique per item; tries/backoff for transient
   errors only)
   a. Lock the item. Re-run the blocker engine for it under that lock and continue only
      if it is still queued with 0 open blockers, its trip scope is resolved, and its
      duplicate check has run when it's inside the window (second guard from 7b).
   b. transitionTo(creating_draft). Create or reuse the invoices row (unique per item):
      snapshot customer number, agreement, date, currency, payment terms, layout,
      recipient, heading, reference = external_ref, the lines from BuildInvoiceLines,
      and data_hash = the item's data hash the draft is built from (add the column).
   c. GET /customers/{n} (fresh): it must exist and not be barred. Use ITS vatZone for
      the recipient (the phase 4 rule: VAT zone belongs to the customer). Not found or
      barred → raise customer_invalid_in_economic, invoice failed, item blocked.
   d. Before every POST attempt after the first: findByReference(ref). Found → adopt
      that draft (store its number and totals) instead of posting again.
   e. POST /invoices/drafts once per attempt, with references.other = external_ref,
      the ad hoc recipient (name, address) for ad hoc clients, and exactly the
      snapshot lines (amounts as 2-decimal numbers from minor units).
   f. Outcomes:
      - 201 → store draft number, due date and totals (parsed to minor units).
        If e-conomic's net total ≠ our net total, still keep the draft but flag the
        invoice ("total mismatch") and show it in Invoices and the sheet.
        Invoice draft_created; item draft_created; then ApplyPendingUpdate (phase 5).
      - 400 validation → economic_rejected raised with e-conomic's message (and
        logId), invoice failed, item blocked. No retry.
      - 401/403 → mark the agreement invalid (the connection rule then blocks
        everything); item back to queued without counting an attempt.
      - 404 customer → as in c.
      - Timeout / 5xx / connection error → never re-POST blindly: the next attempt
        starts with findByReference (d). 429 → respect Retry-After.
      - Attempts exhausted → invoice failed, item failed, retry_required_at set.
   g. Every call is in api_logs with the invoice as the morph target.

3. Pending updates (phase 5 note): when the job ends, ApplyPendingUpdate compares the
   deferred record's data hash with the invoice's data_hash: equal → no change (the
   change was reverted); different → changed_after_draft. Fix the bug logged in 7b's
   decisions log the same way.

4. Retry and changed-after-draft
   - Retry (invoices.retry): failed → queued for a person, clears retry_required_at,
     audited; bulk from the Hires and Invoices lists.
   - Changed after draft: the sheet shows what changed (old → new: amount, route,
     date, client) from the deferred record vs the invoice snapshot. Actions:
     "Mark reviewed" (audited, note) and, if verified on the test company that a draft
     can be updated (PUT /invoices/drafts/{n}) while it's still a draft, "Update draft
     in e-conomic" (rebuild lines, same rules: GET customer first, never blind
     retries). Verify PUT first and record the finding; if it isn't supported, build
     only "Mark reviewed" and tell me.

5. Invoices screen (spec §3.4; invoices.view)
   - Replaces the placeholder. Tabs: Draft created · Failed · Changed after draft ·
     Total mismatch. Columns: draft no., hire ref, customer, invoice date, amount,
     currency, status, created. Filters, search, paginated.
   - Invoice sheet laid out like an e-conomic invoice: customer block left; date, due
     date, currency, payment terms, VAT zone, layout right; lines; totals. "Open in
     e-conomic" (external link, no wire:navigate) and the PDF (streamed through a
     controller with permission check, downloaded, not wire:navigate).
   - Hire sheet: "Open draft" and the invoice tab show the real draft once created.

6. Invoice date: the draft's date is the day it's created (Europe/Copenhagen); e-conomic
   computes the due date from the payment terms. Ask me before building if the docs
   say otherwise.

Tests (Pest; Http::fake with the samples):
- Happy path: domestic 1008, international 1002, merchant 100.00 → 104.00, ad hoc
  recipient, the customer's VAT zone used, references.other = hire ref.
- No double draft: timeout after POST → next attempt finds the draft by reference and
  adopts it (exactly one POST in the log); unique job; two workers.
- 400 → economic_rejected + blocked; barred/404 customer → rule 11 + blocked;
  401 → agreement invalid; 5xx then success; attempts exhausted → failed and not
  re-queued by the nightly check; Retry → queued.
- Second guard: unresolved scope, duplicate check pending, new blocker → no POST.
- Total mismatch flagged; pending update equal hash → no flag, different → flagged.
- Safety switch off → nothing dispatched; "Create drafts now" works.
- Job timeout < retry_after for every job.
- Invoices screen permissions, PDF permission.

Verification (in addition to /check), on our TEST company only:
- Turn auto_create_drafts on, let the 8 queued local hires become drafts. Report per
  hire: draft number, product(s), amounts, VAT zone, e-conomic's totals vs ours.
- Open two drafts in e-conomic (I'll check them too) and one PDF in the app.
- Simulate a timeout once (local fake) and show the api_logs proving one POST.
- Report the PUT finding.

Out of scope: booking and sending invoices, notifications and the dashboard (phase 9).

When finished, list the job's states and outcomes, the e-conomic calls per draft, the
screens, the findings and anything you assumed.
```

---

## Phase 9: Operations — dashboard, alerts, retention, monitoring

```
PHASE 9: OPERATIONS.

Read first: CLAUDE.md, docs/decisions-log.md (all; Phase 5 note on last_import_at and
empty runs, Phase 7b index pruning, Phase 8 outcomes), docs/application-spec.md §3.1
(Dashboard) and §3.10 (Logs), docs/client-questions.md (A4 retention), and the
existing Settings → Logs tab. Work on a branch phase-9-operations; merge into main at
the end and push.

Goal: the app tells people when something needs attention, without anyone having to
look: a missed import, a broken connection, failed drafts, unexpected VAT. Old data is
pruned or redacted by rule. Errors reach the developer. Nothing here changes how hires
are imported or invoiced.

0. Conventions as before. Plan mode first; ask where the docs don't settle something.
   Small fixes from the phase 8 live check first:
   - The line description's "→" doesn't show in e-conomic's PDF font. Use a character
     the PDF prints (check: plain " - " or " til "), keep "·" (it prints). Use the date
     format dd.mm.yyyy in the line text, like the heading. Prove it with one draft PDF
     on the TEST company (throwaway, deleted after).
   - Clean up the two stale failed RecheckBlockersJobs; prune failed_jobs after 30 days.

1. Dashboard (spec §3.1; items.view)
   - Tiles with counts and links to the filtered lists: Needs attention (blocked),
     Queued (and "drafts paused" when the switch is off), Drafts created today,
     Failed, Changed after draft, Total mismatch, Unexpected VAT.
   - Per source: last import (time, received/accepted/rejected, checksum ✓/✗), next
     expected run; red banner when no run within missed_run_alert_hours (26).
   - "Your blockers": counts per blocker type the current user can resolve, linking to
     the Hires list filtered by that type.
   - System health (super admin and settings.manage): e-conomic connection status and
     last test, queue health (pending per queue, oldest pending age, failed jobs),
     scheduler heartbeat (last schedule:run; warning after 10 minutes), last nightly
     re-check / duplicate index / currency refresh with their results.
   - Grouped queries, cached briefly (30–60 s), no e-conomic calls on render.

2. Alerts and notifications
   - Laravel notifications: database (a bell in the top bar with unread count) and
     mail. Conditions:
     missed import run; import completed_with_errors or checksum mismatch; e-conomic
     connection invalid/revoked; draft failed (retries used up); unexpected VAT or total
     mismatch on a draft; changed after draft; possible duplicate invoice; queue stuck
     (oldest pending > 15 min or new failed jobs); scheduler not running; MCP ingest
     token expiring within 30 days.
   - Recipients by permission (e.g. connection → settings.manage; failed drafts →
     invoices.retry; changed after draft → invoices.view). Per-user preferences on
     the Account screen (per condition: in-app / mail / off; defaults sensible).
   - De-duplicated: one notification per condition and subject until it's resolved
     (and at most one reminder per day); an "all clear" notification when a
     system-level condition (missed run, connection, queue, scheduler) recovers.
   - Mail is in the user's language (EN/DA); locally MAIL_MAILER=log.

3. Retention and redaction (settings, audited; defaults from client-questions A4,
   which the accountant still has to confirm)
   - RetentionSettings: api_logs 180 days; failed_jobs 30 days; notifications 90 days;
     redact personal data in raw payloads after 24 months; enabled flags.
   - Redaction (default OFF until A4 is confirmed): passenger, booker and chauffeur
     names, phones and emails in raw_records.payload and billable_items.payload are
     replaced by "[redacted]"; amounts, refs, routes and client data stay. Irreversible,
     so a dry-run command first (counts per table), batched, logged.
   - Never pruned: invoices, invoice_lines, billable_items, customer_mappings,
     merchant_charge_decisions, activity log entries about invoicing (accounting
     records, at least 5 years).
   - All via Prunable models / scheduled commands with --dry-run; results shown on
     the dashboard's system health.

4. Monitoring
   - Error tracking: sentry/sentry-laravel, active only when SENTRY_LARAVEL_DSN is
     set; scrub tokens, Authorization headers, passwords and passenger data; release =
     git commit; environment tag. Test that a scrubbed event contains no token.
   - Horizon dashboard stays super-admin only. Add laravel/pulse only if it fits
     without Redis locally; otherwise skip it and tell me.
   - A health endpoint for uptime monitoring (beyond /up): database, cache, queue
     heartbeat, scheduler heartbeat, e-conomic connection status; JSON, token-protected,
     no secrets in the output.

5. Backups: ask me first where production will run and where backups should go. If it
   isn't decided, build the configuration (spatie/laravel-backup: database dump +
   storage, encrypted, retention, monitor + notification) with the destination disk
   from env, and document it; don't pick a provider.

Tests (Pest): every tile count; each alert condition fires once, de-duplicates,
reminds at most daily, resolves with "all clear"; recipients by permission and
preference; redaction dry-run and real run (only the listed fields change; amounts and
refs untouched; invoices never touched); prunes respect the settings; Sentry scrubbing;
health endpoint auth and content; scheduler heartbeat warning.

Verification (in addition to /check): show the dashboard with the local data; trigger a
missed-run alert (set last_import_at back), a failed draft (faked) and a queue-stuck
alert and show the notifications; run the redaction dry-run and report counts; one
throwaway draft PDF on the TEST company showing the new line text.

Out of scope: go-live (phase 10): production server, scheduled CDS task, cut-over.

When finished, list the tiles, alert conditions with recipients, retention rules, the
monitoring setup, and anything you assumed.
```

---

## Later phases
Prompt for phase 10 are written one at a time, after each phase is reviewed, so they reflect what was actually built.
