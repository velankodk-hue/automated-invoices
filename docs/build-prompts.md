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

## Later phases
Prompts for phases 2–10 are written one at a time, after each phase is reviewed, so they reflect what was actually built.
