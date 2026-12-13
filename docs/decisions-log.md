# CDS → e-conomic Integration: Decisions Log

_Last updated: 2026-12-10 · This file overrides every other doc where they disagree._

## Confirmed
- **Project:** Laravel app `automated-invoices`, local URL `http://automated-invoices.test` (Herd), database `automated_invoices`.
- **Scope and extensibility:**
  - Phase 1 builds CDS only; two more source systems are expected later.
  - The core is source-agnostic from day one (see `docs/ingestion-architecture.md`).
  - **Built now:** `sources`, `import_batches`, `raw_records`, the generic names, the Channel / Transformer / SourceConnector contracts, the canonical DTO + `IngestPipeline`, `CdsTransformer`, and generic MCP tools with a `source` key and a per-source token.
  - **Deferred:** API pull, file upload, webhooks, multi-line items.
- **Naming (confirmed 2026-12-10):** the database uses `billable_items` and `source_clients`; the UI says "Hires" and "Clients". Older docs that say `hires`, `cds_clients`, `import_runs`, `hire_blockers` or `hire_ref` mean `billable_items`, `source_clients`, `import_batches`, `item_blockers` and `external_ref`.
- **Tenancy:** single company.
- **Database:** MySQL 8.4 LTS (not MariaDB). Schema: `docs/database-schema.md` **v3**.
- **Stack:** Laravel TALL, MySQL, laravel/mcp, Redis + Horizon. No Filament.
- **Code quality:** the Claude Code quality kit (CLAUDE.md, a Pint hook, Larastan level 8, Rector, Pest arch tests, a code-reviewer subagent, `/check`).
- **Other docs:** `docs/application-spec.md`, `docs/ingestion-architecture.md`, `docs/cds-data-findings.md`. Test fixtures: `tests/Fixtures/cds/`.
- **UI (changed 2026-12-10):** our own "Fjord" design, NOT an e-conomic look-alike. Spec and tokens: `docs/design/design-direction.md`; reference canvas: https://claude.ai/artifact/QX1MrCKAjbhMzmyrprb8kS. Dark teal-black sidebar, light work surface, one teal accent; amber = needs attention. Tailwind tokens, in-house `x-ui.*` components.
- **API call pattern:** Alpine handles UI state only; Livewire submit → Action → Service; interactive calls are synchronous, drafts and bulk re-checks are queued.
- **API efficiency:** one client with timeouts and retries on 429, 5xx and connection errors only; lookups only for unmapped clients; one POST per draft; reference data cached for 30–60 minutes; a dedicated `economic` queue; `api_logs`.
- **Access:** a super admin can do everything; other users get only their assigned permissions.
- **CDS fetch:**
  - A scheduled Claude task calls `search_hires` (status), `get_report_table(Hire)` (prices) and `get_hire` (details) for each new hire.
  - It sends the records **raw** to our MCP; `CdsTransformer` maps them in Laravel.
- **Import window:** **14 days** by pickup date (default, configurable per source).
- **Importable statuses:**
  - **Now: only `Hire Complete`.**
  - Per-source setting `importable_statuses` (a list, default `["Hire Complete"]`), editable in Settings.
  - `get_sync_state` returns it; Laravel re-checks it on ingest.
  - Candidates for later: `Cancelled - Chargeable`, `No Show`.
- **Currency:** CDS has no currency field. The source setting `default_currency = EUR` applies. No payments go through CDS.
- **Time zones:** CDS gives local times with Windows zone names; `CdsTransformer` maps them to IANA zones and stores UTC.
- **Ingest:** store raw first → transform → validate → dedupe on `(source, external_ref)`.
- **Customer link:** a permanent source-client → e-conomic customer mapping. Auto-link only on an exact name and email match; otherwise an admin links or creates. No bulk sync.
- **Blockers:** a rule engine; zero blockers → queue automatically.
- **Queue job:** **draft** invoices only. No booking or sending for now.
- **Grouping:** one invoice per hire.
- **Invoice amount (CDS):** `fullRevenueIncTax` (includes time, waiting, expenses, parking, gratuity, discount). A null or 0 amount → blocker.
- **Trip scope:** local Denmark (1008) only if pickup, **all stops** and drop-off are all in Denmark. Anything else is international (1002).
  - Placeholder addresses ("As directed", "TbC") are ignored.
  - If no address resolves, the hire's CDS city is the fallback, then the blocker.
- **Products:**
  - **1002** = international
  - **1008** = local Denmark
  - **1007** = merchant service charge
- **Merchant charge:**
  - A separate 1007 line of 4% of the hire amount (100 → 4.00 → total 104).
  - Applies only to clients flagged `may_pay_by_link`, where staff answer "paying by payment link? Yes/No" (a blocker).
  - The CDS payment method (Account/Card) is **not** used for this. The decision stays manual.
- **Ad hoc clients:** CDS client code `ADHOC` → e-conomic customer **111**; the real recipient's name and address are entered by staff.
- **Excluded clients:** "TEST TESTESEN" is excluded at setup.
- **Cut-over date:** a default (the 1st of the go-live month), configurable per source in Settings. It's returned by `get_sync_state` and enforced again on ingest. Moving it earlier → warning + audit + duplicate check.
- **Country detection:**
  - Results: Denmark, foreign, or unresolved (a blocker). Never "not found = foreign".
  - Signals: country names (incl. Danmark, Norge), Danish postcode + town together (never a postcode alone), aliases incl. foreign cities and airports, and the CDS city → country fallback.
  - Cached per address, learning from staff choices.

## Phase 0 outcomes (2026-12-10)
- **Versions:** Laravel 13, Livewire 4, PHP 8.4. Local dev: MySQL 8.2 (macOS 13 can't run 8.4); CI and production: MySQL 8.4. Node 22.
- **Auth:** Fortify with plain views (phase 1 restyles). Registration off: admins create users. Profile and password updates come back with the Account screen.
- **Tests** run on MySQL (`automated_invoices_testing`); `ci.yml` replaces `tests.yml`.
- **e-conomic config:** `ECONOMIC_AGREEMENT_GRANT_TOKEN` is an optional env fallback for local dev only; the real token lives encrypted in `economic_agreements`.
- **Arch rules:** `App\Actions\Fortify` is exempt from the `handle()` rule (Fortify's interfaces).
- **All date columns are `datetime(6)`,** framework tables included. **For phase 3:** decide whether Eloquent saves microseconds (model `$dateFormat = 'Y-m-d H:i:s.u'`). Recommended for `raw_records`, `item_blockers` and `api_logs`, where ordering within a second matters.
- **For phase 5:** Sanctum MCP tokens must get an expiry and rotation policy.
- **Local Redis:** Redis can't run on the dev Mac (macOS 13). The local `.env` uses database drivers for session, cache and queue, plus `php artisan queue:work` instead of Horizon. `.env.example`, CI and production use Redis.
- **Git and CI:** default branch `main`, GitHub repo `velankodk-hue/automated-invoices` (private). CI runs green on MySQL 8.4 + Redis. Dependabot keeps the GitHub Actions versions updated.
- **Phase 0 completed 2026-12-10.**

## Phase 1 and 2 outcomes (2026-12-11)
- **Phase 1:** the Fjord design system is built: tokens only (Tailwind's default palette is disabled), about 30 `x-ui.*` components, a dev-only gallery at `/_dev/components`, EN/DA, and guard tests against hard-coded colours and missing Danish keys.
- **Phase 2:**
  - **Roles:** super-admin (everything, via `Gate::before`), billing, viewer. Admins edit billing and viewer in the matrix and can add custom roles.
  - **Users:** one role per user; no public registration; invitations are 7-day links with their own token table, only for people who have never signed in.
  - **2FA:** required for anyone with `users.manage` or `settings.manage`. Only the Account tab can change it. The Security sub-tab (super admins only) holds the switch.
  - **Admin limits:** non-super admins can only manage less powerful users and can't grant what they don't hold.
  - **Safeguards:** the last active super admin is protected.
  - **Audit log:** logins (with IP), invites, role and permission changes, deactivation and 2FA changes.
  - `php artisan app:create-super-admin [--promote]`.
- **Microseconds (decided for phase 3):** all domain models save timestamps with microseconds; users and framework tables don't.

## Phase 3 outcomes (2026-12-11)
- **Item lifecycle (confirmed):** schema §4 plus received → queued, creating_draft → blocked, failed → blocked, queued → excluded, and excluded → received (un-exclude; the next re-check decides blocked/queued). draft_created is final. Status changes only through `BillableItem::transitionTo()`, which writes related columns (e.g. `excluded_*`) in the same conditional UPDATE.
- **Blocker groups (confirmed):** System = connection, settings, currency, e-conomic rejected, before cut-over, status not importable, possible duplicate; Customer = not linked, invalid in e-conomic, ad hoc recipient; Product = trip scope; Pricing = merchant charge; Amount = amount invalid. `severity()` is a sort weight.
- **Schema deviations:**
  - `item_blockers.billable_item_id` restricts instead of cascading: MySQL refuses CASCADE on a base column of the stored `open_key`. Items are never deleted.
  - Extra CHECKs: currency format on `sources` and `invoices` too; case-sensitive enum lists; `excluded` ⇔ `excluded_at`, `resolution` ⇔ `resolved_at`, `invalidated_at` ⇔ `invalidated_reason`; bps ≤ 10000, confidence ≤ 100, `batches_received ≤ batch_count`.
  - `api_logs.service` is a backed enum (`ApiService`) with a CHECK.
- **MySQL mode:** the connection adds `TIME_TRUNCATE_FRACTIONAL`, so a date written with microseconds is never rounded up to the next day.
- **Seeding:** production seeding creates roles, the CDS source and its 48 cities, never users.

## Phase 4 outcomes (2026-12-12)
- **Leaked tokens:** the Postman collection had the live test-company tokens as variables. The unpushed commits were rewritten with the values blanked; both tokens are to be rotated in e-conomic.
- **Schema:** `economic_agreements.grant_token` is nullable (Disconnect clears it; CHECK: `connected` needs a token); `api_logs.remote_log_id` keeps e-conomic's `logId`.
- **API log:** one row per HTTP attempt (retries visible, sharing a correlation id); a fresh correlation id per web request and per queued job.
- **Connection states:** "not connected" = no `economic_agreements` row. The `.env` grant token is a fallback only outside production and only while no row exists (a revoked row does not fall back).
- **Client:** retries on connection errors, 429 (Retry-After) and 5xx only, but a POST is resent only after a 429 or a connection that never opened (a timed-out or 5xx POST may have created the draft: the draft job checks `findByReference` first). Web requests get 1 retry and short waits; jobs and commands 3. Shared rate limit (default 5 calls/second, `ECONOMIC_RATE_LIMIT_PER_SECOND`); production guard via `ECONOMIC_PRODUCTION_AGREEMENTS`.
- **Amounts:** sent as JSON numbers with two decimals built from minor units, read back as exact decimal strings (no floats either way).
- **Token for another agreement:** refused while invoices exist for the stored agreement.
- **Test company reference values:** layouts 21/22, payment terms 1–4 (1 = Netto 8 dage), VAT zones (2 = EU), products 1002/1007/1008, customer group 1.

## Hardening outcomes (2026-12-13)
- **Shared connection made explicit:** "Connect company e-conomic account", a note that the connection is shared by all users and jobs, and "Granted by" (the e-conomic user from `GET /self`, stored as `granted_by_name`/`granted_by_email`).
- **Switching agreements:** a replacement token for a different agreement (allowed only while no invoices or client links exist) needs the **new** agreement number typed. The Action enforces it; the token waits encrypted in the session for at most 10 minutes, never in the browser.
- **Step-up password confirmation** (the same 3-hour `auth.password_confirmed_at` as the two-factor screen) before connecting, replacing or disconnecting e-conomic, saving the Security settings and resetting another user's two-factor. Testing the connection needs none.
- **Who made a call:** `api_logs.user_id` is the signed-in user; null for queued jobs (even sync ones) and commands. Audit entries of actions that call e-conomic store the correlation id.
- **Settings → Logs:** sub-tabs "API calls" (with a User column and a correlation filter) and "Activity" (all audit entries; filters for user, event and date; IP addresses only on login entries), linked both ways.
- **Two-factor grace period:** `security.two_factor_grace_days`, default 7, counted from `users.created_at` (the invite time for invited users), 0–90, 0 = no grace. Admins inside it see a reminder banner; afterwards the existing redirect applies. Changing the number applies to existing accounts too: raising it lets in admins created within the new period who never set up two-factor.
- **Known limits (accepted for now):**
  - The password step-up covers only the five actions above. Inviting users, changing roles, role permissions and deactivating users are not gated yet (open question below).
  - Activity is visible with `settings.manage`, like Logs, so a `settings.manage`-only role sees login IPs and user-management history (open question below).
  - If the 3-hour confirmation runs out between opening a dialog and submitting it, the submit is refused (423) and the dialog must be opened again.
  - The API log's link back to an activity entry searches `properties->correlation_id` without an index; fine while the activity log is small.
  - Calls made by a job get the job's own correlation id, so "View API calls" on an entry doesn't list calls from jobs that action dispatched.

## Proposed (awaiting confirmation)
- **4% rounding:** to the nearest cent (half-up), per line. Build it this way.
- **Data retention (for the accountant):** accounting records 5 years from the end of the financial year; passenger data redacted after 24 months; `api_logs` 180 days.
- **CDS `invoiceID`:** stored in the raw data; optionally only import hires where it's null.

## Open
- **Step-up for user and role management?** Should inviting users, changing roles or role permissions, and deactivating users also ask for the password (the code review rated these the most damaging actions for a hijacked admin session)?
- **Who sees Activity?** Should the Activity list (login IPs, user-management history) also require `users.manage`, or is `settings.manage` enough?

- **Client reference on the invoice** (CDS `client_refs`, e.g. PO numbers): to discuss with the client. Store it in `billable_items.client_reference` either way.
- The two future source systems: names, channels, samples. Not needed for phase 1.
