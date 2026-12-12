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

## Later phases
Prompts for phases 5–10 are written one at a time, after each phase is reviewed, so they reflect what was actually built.
