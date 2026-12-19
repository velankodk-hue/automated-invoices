# CDS → e-conomic Integration: Decisions Log

_Last updated: 2026-12-14 · This file overrides every other doc where they disagree._

## Confirmed
- **Project:** Laravel app `automated-invoices`, local URL `https://automated-invoices.test` (Herd, https), database `automated_invoices`.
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

## Phase 3 outcomes (2026-12-12)
- **Built:** all v3 tables, 17 enums (incl. `BlockerGroup`, `ApiService`), final models, Money/PayloadHash/AddressHash/TextNormalizer helpers, `InvoicingSettings`, seeders (CDS source + 48 cities). Production seeding never creates users.
- **Deviations from the schema:**
  - `item_blockers.billable_item_id` is RESTRICT, not CASCADE (MySQL forbids cascade on a generated column's base column). Items are never deleted.
  - Extra CHECKs: exact-case enum values, currency format on sources and invoices, paired columns (`excluded` ⇔ `excluded_at`, `resolution` ⇔ `resolved_at`, `invalidated_at` ⇔ `invalidated_reason`), and ranges.
  - The MySQL connection truncates fractional seconds instead of rounding.
  - `status` isn't mass-assignable; `transitionTo()` writes related columns atomically.
- **ItemStatus lifecycle:** received → blocked/queued/excluded; blocked → queued/excluded; queued → creating_draft/excluded; creating_draft → draft_created/failed/blocked; failed → queued/blocked/excluded; excluded → received (un-exclude); draft_created is final.
- **BlockerType groups:** System (connection, settings, currency, e-conomic rejected, before cut-over, status not importable, possible duplicate) → Customer → Product → Pricing → Amount.
- **For later phases:**
  - **Phase 5:** same-source consistency (an item's client and batch from the same source) isn't DB-enforced; validate it in the pipeline. Add composite FKs when the second source arrives.
  - **Phase 5/7:** upper-case ULIDs in URLs must resolve (normalise case in route binding).
  - **Phase 7:** never request a transition to the same status (re-checking a blocked item, retrying a draft already in `creating_draft`). Un-exclude must not apply to items excluded automatically (before cut-over, excluded client).

## Phase 4 outcomes (2026-12-12)
- **Built:**
  - `EconomicClient` with resources: Self, Customers (find, findByEmail, searchByName, create), reference data with a 60-minute cache, and DraftInvoices (create, find, findByReference, pdf).
  - Typed exceptions, the production-agreement guard, and Settings tabs for Connection, Invoicing defaults and Logs.
  - `economic:ping` and `economic:reference`.
- **Schema additions:** `api_logs.remote_log_id` (e-conomic's logId); `economic_agreements.grant_token` nullable, with a CHECK that a connected agreement has one.
- **Logging and retries:**
  - One `api_logs` row per HTTP attempt, sharing a correlation id.
  - **A POST is never re-sent after a timeout or 5xx**, only after a 429 or a connection that never opened. **Phase 8's draft job must call `findByReference` before any retry.**
  - Web requests get 1 retry with waits of at most 5 s; jobs and commands get 3 retries. The rate limit defaults to 5 calls/s (configurable).
- **Test company reference values:** layout 21 "DK. std. m. bankoplys", payment terms 1 "Netto 8 dage", VAT zones 1 Domestic / 2 EU / 3 Abroad / 4 Domestic exempt, products 1002/1007/1008, customer group 1, ad hoc customer 111.
- **VAT zone rule (for phases 7–8):**
  - VAT zone belongs to the **customer**: a draft uses the linked customer's own VAT zone.
  - `default_vat_zone_number` is only the default when **creating** a new customer (EU clients → EU, non-EU → Abroad, Danish → Domestic). The accountant confirms this for production.
- **Open for phase 5:** `api_logs` must be written on a separate database connection so rows survive when a surrounding transaction rolls back.
- **Local data:** phase 3's `migrate:fresh --seed` recreated the local database, so the earlier local super admin (and its 2FA) is gone. Recreate it with `php artisan app:create-super-admin`.
- **Pending:** rotate the e-conomic app secret and grant token, then use Settings → Replace grant token.

## e-conomic API findings (tested in Postman on our test company, 2026-12-12)
- **Test company:** a separate e-conomic company used for all development and testing, never the real books. It has products 1002, 1008 and 1007, customer 111 "Adhoc Clients", payment terms 1 "Netto 8 dage", VAT zone 2 "EU", and invoice layout **21** (19 doesn't exist there). The real company's numbers may differ: they're chosen in Settings.
- **Create customer without a number:** omit `customerNumber` and e-conomic assigns the next free number (it gave 112 after 111). Sending `null` is rejected (400 "Expected Integer but got Null"). The UI offers "type a number" or "let e-conomic assign".
- **Find customer by email:** `GET /customers?filter=email$eq:<email>` returns only matching customers. Used for auto-linking.
- **Draft invoice:** `POST /invoices/drafts` works with customer, recipient (name + vatZone), paymentTerms, layout, `references.other` and lines (product, description, quantity, unitNetPrice). e-conomic calculates the due date and totals; VAT zone EU gives 0 VAT. Drafts have a PDF link (`/invoices/drafts/{n}/pdf`), used for the invoice preview.
- **Find draft by our reference:** `GET /invoices/drafts?filter=references.other$eq:H1699` returns only matching drafts (an unknown reference returns an empty collection). Used to avoid duplicate drafts after a timeout: the app writes the hire ref to `references.other`.
- **Amounts** are JSON numbers with 2 decimals; product numbers are strings; customer numbers are integers.
- **Security:** API tokens must never be pasted into chats, logs or files. Tokens shared by mistake on 2026-12-12 were to be replaced.

## SPA navigation and Settings performance (2026-12-13/14)
- **SPA:** Livewire `wire:navigate` (no Inertia/Vue). Internal links go through the x-ui `navigate` prop; the sidebar is `@persist`ed with `wire:current`; preloads are left out of navigate responses. Not used for logout, downloads, external links, Horizon or guest/auth pages.
- **Local URL is https:** `APP_URL=https://automated-invoices.test` (Herd serves https). The http APP_URL caused the "preloaded but not used" warnings.
- **perf-settings (merged dde0c7f, 781 tests):**
  - The Invoicing defaults tab no longer calls e-conomic in `mount()`. The ad hoc customer check runs after render, is cached 60 min per agreement (cleared by Refresh), and Save always checks live. Warm cache → 0 e-conomic calls on opening the tab.
  - `EconomicAgreement::current()` is memoised per request/job.
  - Invoicing LCP: cold 2.7–4.4 s → 0.5 s; warm 0.9 s → 0.7 s.
  - Real DOM size is 113–376 elements per page (about 1,000 on the API log). Chrome's "DOM nodes" counter (~20,000) included old documents from full reloads; no leak (60 navigations: listeners 93 → 97).
  - Products stay plain selects (the test company has 3). A searchable combobox comes in phase 7 for customers.
- **Rule for every new screen:** no external calls or slow queries in `mount()`/`render()`; every field has an id and name; no `wire:model.live` on text inputs; large lists paginated; sensitive actions use the password step-up and are audited.
- **Measuring locally:** sign the measurement browser in with a throwaway local session (deleted afterwards), never with an exported TOTP secret.

## Phase 5 outcomes (2026-12-14)
- **Built:**
  - Source-agnostic ingestion (`app/Ingestion`): contracts, readonly DTOs, `SourceRegistry`, `CanonicalValidator`, `IngestPipeline` (stage 1 stores raw in the MCP request; stage 2 `TransformBatchJob` transforms each record in its own transaction), and `McpPushChannel`.
  - `CdsTransformer` (`cds-1`) and `WindowsTimeZoneMap` (CLDR territory-001; FLE Standard Time → `Europe/Kyiv`, the current IANA name).
  - MCP server `/mcp/ingest` with `get_sync_state`, `submit_records` and `finish_run`.
  - One service user per source (`cds-scheduler`) with Sanctum tokens; Settings → Sources; the Imports screen; `ingest:replay`; `docs/scheduled-task-prompt.md`.
- **Spec §2.2 amended:** `known_refs` is a list of `{external_ref, amount}`, where `amount` is a decimal string (`"85.00"`) or null. The task re-sends a known hire only when CDS's `fullRevenueIncTax` differs, so a later price change does reach the app.
- **Dates:** the window, `known_refs` and the cut-over check all use the **service date in the display time zone** (Europe/Copenhagen). A hire at 00:30 Copenhagen time on the cut-over day is in; 23:30 the day before is out.
- **Batch status:** `completed_with_errors` when the checksum doesn't match, parts are missing, or any record was rejected for a **data** reason (`invalid_record`, `transform_error`, `invalid_data`, `source_mismatch`, `configuration_error`). Records filtered out by the rules (`status_not_importable`, `before_cut_over`) are counted and listed but alone give `completed`. `raw_records.reason_code` stores which it was.
- **Bad records:** a malformed record inside a valid call is stored as `rejected` / `invalid_record` (with `external_ref` null when it has none). It never dedupes and can only be inspected, not transformed again. The whole call is refused, with nothing stored, for an invalid envelope: unknown or inactive source, missing run fields, 0 or more than 50 records, over 2 MB, or a token without `ingest:<source>`.
- **Changes while a draft is in progress:**
  - Item `queued` → `updated` (fields and locations refreshed). **Phase 7:** a queued item needs a queued → blocked/received transition after `ItemUpdatedFromSource`; the lifecycle is unchanged for now.
  - Item `creating_draft` → the item is left alone; the raw record is stored as `deferred` and `billable_items.pending_update_at` is set. **Phase 8:** when the draft job ends, call `ApplyPendingUpdate` (draft created → `changed_after_draft`; failed/blocked → the latest pending record is applied before any retry; older ones become `superseded`). Also store on the invoice the data hash the draft was built from.
- **Security:**
  - `sanctum.guard = []`: only bearer tokens authenticate on `/mcp/ingest`, never a browser session (nothing else uses Sanctum).
  - Service users can't sign in, aren't listed or managed in Users, never count as the last super admin and aren't asked for 2FA. Their tokens carry exactly `ingest:<key>`, never `*`. Creating and revoking tokens, deactivating a source and moving the cut-over earlier need the password step-up and are audited.
  - Tokens expire after 365 days by default (max 730) and are shown once.
- **Schema additions:** `users.service_source_id`; `raw_records.batch_index`, `reason_code` and status `deferred`; `billable_items.service_time_tbc` and `pending_update_at`; `import_batches.deferred_count` and `checksum_match` (stored when the run finishes, so Imports doesn't re-sum payloads).
- **What the source sent last** (`billable_items.latest_data_hash` / `latest_amount_minor`): the item's own hash and amount stay frozen under a draft, so these record the latest data. A change sent again after the draft is a `duplicate` (not another `changed_after_draft`), and `known_refs` reports the amount last sent, so the task doesn't re-send it every run.
- **Change detection uses the transformed data** (decided after the first live run): `duplicate` / `updated` / `changed_after_draft` / `deferred` compare `billable_items.data_hash`, a hash of the canonical `BillableItemData` (amount in minor units, currency, service times, TBC flag, status, client code, client reference, ordered locations; `CanonicalItemHash`). Number formatting in the source (`180.0000`, `180.0`, `180`, `"180.00"`) and raw fields outside that list (e.g. CDS `revision_no`) no longer count as a change. A change to other fields only (chauffeur, vehicle, cost…) stays a `duplicate`, but those fields are still taken over while the item has no draft, so a correction is never lost. `raw_records.payload_hash` stays the raw hash, for idempotency and inspection only. `known_refs` and the checksum were already compared in minor units. Existing items were rehashed in the migration (`RehashBillableItems`); after any change to `CanonicalItemHash`, a transformer or a source's currency, pause Horizon and run `php artisan ingest:rehash`. **Phase 8:** when the source reverts to the item's data while a change is deferred (or flagged changed after draft), the stale deferred record is still applied by `ApplyPendingUpdate` and the flag stays; decide whether a revert should supersede it.
- **Robustness (code review):** `finish_run` re-checks pending records under the batch lock; `TransformBatchJob` has a 10-minute unique lock and 3 tries, and a deadlock or lost connection leaves the record pending for the retry instead of rejecting it; a failed record is logged without the exception message (query bindings hold personal data); superseded records can't be transformed again; every part must repeat the run's declared values; the endpoint is also throttled by IP before authentication.
- **Transform again** fixes the record and the batch counters, but not the finished batch's status or checksum: those record what the run delivered.
- **api_logs:** written on a separate `logs` connection (same database) so rows survive a rolled-back transaction. Its only foreign key (`user_id`) was dropped and the index kept, because a cross-connection insert would otherwise wait on the user row's lock; `loggable` is a morph without a key.
- **ULIDs** in URLs are accepted in upper or lower case (`HasUlidRouteKeys`).
- **Assumptions (confirm if wrong):**
  - CDS gives no end time, so `service_ended_at` and `completed_at` stay null.
  - A client's email or phone is never cleared by a later record without one.
  - A value longer than its column is rejected (`invalid_data`), never cut short.
  - Once set, the cut-over date can't be cleared.
  - A checksum mismatch is shown as the batch status and in Imports only; notifications come in phase 9.
  - Stored error messages are in English (they come from the pipeline, not the UI).
- **Every run leaves a trace:** a run with nothing new calls `finish_run` with `batch_count: 0` (no `submit_records`). That creates an empty batch for its `run_id` (status `completed`, 0 received, shown as "0 records" in Imports) and sets `sources.last_import_at`; repeating the call changes nothing. Refused for an inactive source or a `run_id` that already has parts. **Phase 9:** the missed-run alert can rely on `sources.last_import_at`.

## Phase 6 outcomes (2026-12-14)
- **Built:** `CountryResolver`, `TripScopeResolver`, `ResolveItemCountries` (+ `ResolveItemCountriesJob` after `ItemIngested` / `ItemUpdatedFromSource`, synchronous in `ingest:replay`), `geo:resolve`, `geo:fetch-danish-postcodes`, `geo:generate-country-names`, Settings → Addresses, and a Scope column in the Imports batch sheet. Resolving reads only our database (arch test).
- **Resolver order:**
  1. placeholder: unresolved, never cached;
  2. manual cache row (100);
  3. country name: comma segments right to left (95; 70 when another segment names a different country);
  4. Danish postcode + town in the same address (90);
  5. place alias (75; 50 when aliases disagree);
  6. otherwise unresolved. "Not found" never means foreign.
- **Weak country names (50):** a postcode + town or an alias wins over them. A country name is weak when:
  - only the first of 3+ segments names it (a venue: "Hotel Danmark, Vesterbrogade 1, Oslo"), or
  - (code review) it shares its segment with other words except postcodes, as in "Grønland 2, 2100 København", "Jordan Road 5, 2770 Kastrup" or "Hotel Sverige, Copenhagen". These are all Danish.
  - "1134 Hungary" and "Ireland, D03 E5Y8" stay strong.
- **Three-letter aliases** (cph, osl, hel…) count only in capitals or in brackets. In an address written all in capitals they count only in brackets ("HEL DAG" stays unresolved).
- **Postcodes:** from GeoNames (CC BY 4.0), 1,159 postcode/town pairs, committed as `database/data/danish-postcodes.csv` and loaded by `DanishPostcodeSeeder`. The source sits behind `DanishPostcodeSource`, so a Dataforsyningen source (token in `.env`) can replace it. A town also matches without its district ("København K" as "København").
- **Country names:** generated from ext-intl in English + 15 languages + extras (UK, USA, Holland, Türkiye…). Names under 4 letters are skipped except the extras. "inde" is ignored.
- **Cache:** rule results carry `resolver_version` (the code version + a hash of the country names, the active aliases and the postcode content) and are recomputed lazily when it changes. Manual rows are never overwritten, also when saved mid-resolve. After a resolver change, run `php artisan geo:resolve --all`.
- **Trip scope:**
  - any non-DK → international; all DK → domestic; DK + unresolved → unresolved;
  - no address resolved → `city_countries` for the source's city (item scope only; the locations stay null); an unknown city → unresolved.
  - Hires in `creating_draft` / `draft_created` keep their scope. Excluded hires are resolved too.
  - `TripScopeChanged` fires after commit. **Phase 7:** the blocker engine listens to it.
- **Addresses screen:**
  - Access: `blockers.resolve.product` sees the country cache and the unresolved list; aliases, cities and postcodes need `settings.manage`.
  - Each change is audited and queues only the affected hires again (address hash; alias words incl. weak country-name locations; city fallback hires of that city).
  - Aliases are switched off, never deleted. The seeder never switches them back on or overwrites them.
  - Alias uniqueness ignores punctuation.
  - The unresolved list shows only hires whose scope can still change.
- **Schema additions:**
  - `address_country_cache.method`, `evidence` and `resolver_version` (manual ⇔ null);
  - `item_locations.country_method` and `country_confidence`;
  - `billable_items.trip_scope_method` and `trip_scope_resolved_at`;
  - `danish_postcodes.imported_at` and `place_aliases.is_active`.
- **Also:** a corrected `source_city` (not in the data hash) queues the hire to be resolved again.

## Phase 7a outcomes (2026-12-15)
- **Engine:** checks hires in `received`, `blocked`, `failed` and `queued`, one short locked transaction each. It diffs the open computed blockers on (type, field); raised blockers are left alone but count as open. `ItemBlocked`, `ItemUnblocked` and `ItemQueued` fire after commit. Hires whose route isn't resolved yet are skipped: resolving checks them when it finishes.
- **Failed hires** are never requeued by an automatic check (nightly, bulk, settings change). With blockers they become `blocked`; with none they stay `failed`. Only a person's fix on that hire requeues it (a fix in the sheet now; Retry in phase 8).
  - `billable_items.retry_required_at` remembers the failure. It is set on → `failed`, kept through `blocked`, `excluded` and `received`, and cleared only on → `queued`. Without a person's fix, a marked hire with no blockers goes back to `failed` (`blocked → failed` and `received → failed` were added for this).
  - Including a hire or a client again and changing client flags are no retry: they never requeue a failed hire.
- **Phase 8 requirement:** the draft job must take only hires with `trip_scope_resolved_at` set and run the engine under its own lock first. A source update of a `queued` hire clears its scope, and the hire stays `queued` until the resolve job checks it. The engine skips a hire whose data or route changed after the rules ran.
- **Excluding a client** needs `items.exclude` as well as `customers.link`, and its audit entry names the hires it excluded or included.
- **Lifecycle:** `queued → blocked` added. A status is only written when it changes.
- **Exclusions** carry `exclusion_kind`: `manual` (a person) or `client_excluded` (the client flag). Un-flagging a client re-includes only `client_excluded` hires; "Include again" on a hire works only for `manual`.
- **Country for one hire:** "Remember for this address" off pins the location (`country_pinned`, method manual, 100). Resolving never overwrites a pinned location; a changed route from the source (`replaceLocations`) resets it.
- **Payment link answers** are keyed by (source, hire ref), can be recorded before import, and are linked when the hire arrives. They can change until the hire is `creating_draft`; each change is audited (old → new, note).
- **Currencies:** stored on `economic_agreements` (`currencies`, `currencies_refreshed_at`), refreshed on connect, on "Refresh from e-conomic" and daily at 02:00. Switching to another agreement clears them until the refresh. Never refreshed → rule 6 doesn't block and logs one warning per worker process.
- **Connection test:** re-checks hires only when the status changes (connected ↔ invalid), not on every successful test.
- **Country "Remember for this address"** on a location pinned earlier drops the pin, so the hire takes the address's country.
- **Triggers:** resolve finished (covers ingest, `TripScopeChanged` and address/alias/city changes); invoicing settings; source update; e-conomic connected/replaced/disconnected/tested/currencies changed; payment link answer; client flags; nightly re-check at 02:30 (`RecheckBlockersJob`, chunks of 200, unique per scope). `php artisan blockers:recheck` runs it now and reports per hire.
- **ADHOC:** a client created with code `ADHOC` gets `is_adhoc`; later imports never reset it.
- **Assumptions:** no agreement counts as rule 1; settings-wide blockers (1, 2, 6) show on every open hire; rule 7 uses the current agreement's active mappings; the ad hoc recipient address is optional; Re-check needs only `items.view`; excluding a client records the person as `excluded_by`.

## Phase 7b outcomes (2026-12-15)
- **Mappings** belong to (client, agreement). `LinkCustomer` first checks the customer with `GET /customers/{n}`: it must exist and not be barred. Linking a linked client is a relink: the old mapping is invalidated ("Relinked to customer N") and kept. Several clients may share one customer. Every link and unlink is audited and re-checks the client's open hires. A link clears rule 11 (`customer_invalid_in_economic`) on the client's hires.
- **Ad hoc:** an `is_adhoc` client gets an `adhoc_default` link to the ad hoc customer setting. It is re-made when the setting or the agreement changes; a link a person chose is left alone; un-flagging removes only the automatic link.
- **Customer lookup** (`FindCustomerCandidatesJob`, economic queue, unique per client): after each import batch for the clients it brought, on "Search again", and for all unlinked clients from go-live matching. It searches by email (`$eq`, all matches) and by name (`$like`, 5). One exact name + email match that isn't barred is linked (`auto_exact`) when `auto_link_customers` is on; otherwise up to 5 candidates are stored on the client (`customer_candidates`) and shown in rule 7. Excluded and ad hoc clients get no lookup. "Link all exact matches" links only clients with exactly one exact, unbarred candidate.
- **Create customer:** currency from the source, payment terms, layout and the new `customer_group_number` setting (default 1) from the invoicing defaults, VAT zone chosen (default `default_vat_zone_number`). Number omitted ("Let e-conomic assign") or typed and checked free first. The POST is sent once; a 400 shows e-conomic's message, a timeout or 5xx asks the person to check e-conomic first.
- **Agreement switch:** one row per agreement; the current one is the last connected (`verified_at`). Switching needs the password step-up and the typed agreement number, and the modal states the consequences. The old row keeps its invoices and client links and loses its token (status revoked); every client is unlinked on the new agreement, and the lookup's candidates are cleared. Switching back reuses the old row. Audited as `agreement_switched`.
- **Phase 10 note:** hires that got a draft on the test agreement stay `draft_created`. Go-live dry runs therefore run on a staging copy, and production starts from a database that never had drafts on the test company.
- **Duplicate check (rule 12):** hand-made invoices carry the hire ref in a line description, which e-conomic can't filter on. So the app keeps an index of invoice texts (`economic_invoice_texts`: number, kind, date, customer number and name, net amount, currency, the other reference + heading + line texts). It holds booked invoices from 90 days before the earliest cut-over (each fetched once) and all drafts (refreshed each run, gone ones dropped). An index run is queued in steps of 20 invoices (inside the job's 50 s timeout; a run whose steps stop for 15 minutes is planned again), with progress on the Imports screen, never inside a web request; run time and count are logged. A check searches the hire ref and the booking ref as whole words and ignores invoices whose number is in our `invoices` table.
  - A hire inside its source's window (service date ≤ `duplicate_check_until`) waits in `received` until its check ran; the check runs the engine when done. A match raises the blocker (context: kind, number, date, customer, amount, matched ref); a later check without a match clears it. Cleared by Exclude or a super admin override. "Check again" only before a draft exists. The nightly `duplicates:check` (03:00) refreshes the index and queues any check still pending.
  - A queued hire that a window covers later (date set or moved) goes back to `received` until its check ran (`queued → received` added).
  - **Data retention:** the index is deleted once every source's `duplicate_check_until` has passed and no hire it covers still waits for its check (booked invoices older than the window are pruned).
  - A manual "Check again" after an override opens a new blocker if the match is still there.
- **Client emails from CDS:** `get_hire` carries no client email, so no stored payload had one and the exact name + email auto-link could never fire. The daily task now calls `find_client` for each client code it sends that isn't in the sync state's new `clients_with_email` (schema version 3), and adds only `email` and `phone` to `raw.client`; the transformer already read them, and a later payload without them never clears a stored email. Existing clients get theirs with their next hire.
- **Automatic links never replace a person's:** the lookup links only a client still unlinked, the ad hoc link replaces only an earlier ad hoc link, and un-flagging ad hoc removes only that link (then a lookup is queued); each is checked under the client's lock. "Link all exact matches" queues one job per client, and each fetches the customer again and links only if it is still an exact, unbarred match. A lookup that finishes after an agreement switch drops its results.
- **Create customer** runs once per client at a time (lock), refuses when the client was linked meanwhile, and names the created number if linking it fails afterwards.
- **Assumptions:** a source without a cut-over indexes 365 days back; manual "Check again" runs even outside the window; "Search again" needs `customers.link`; the system (no user) links `auto_exact` and `adhoc_default`; "Link all exact matches" records `auto_exact` with the person as `linked_by`; reasons the system writes on a mapping (relinked, no longer ad hoc) are stored in the worker's language.

## Phase 8 outcomes (2026-12-16)
- **Queue timeouts:** `retry_after` is 180 on every connection; Horizon kills default-queue jobs at 60 s and economic-queue jobs at 150 s. Every job declares a timeout below `retry_after` (`tests/Arch/QueueTimeoutTest.php`). Long work is split: `TransformBatchJob` transforms 100 records and re-queues itself, and `RecheckBlockersJob` fans out in chunks of 200.
- **Safety switch:** `auto_create_drafts` (Invoicing defaults, audited) starts **off**. Off: queued hires read "Queued (drafts paused)" and wait for "Create drafts now" (`invoices.retry`, selected or all queued, audited as `drafts_requested`). On: `ItemQueued` queues the draft job, and turning it on queues every hire already queued.
- **One draft per hire** (`CreateDraftInvoiceJob`, economic queue, unique per hire, 4 tries with 30/120/300 s backoff for transient errors only, a cache lock on top):
  1. The rules run again and the hire is locked; it must be queued with no blockers, its route resolved and its duplicate check done (or outside the window).
  2. The invoice snapshot is written (lines, `expected_net_minor`, `data_hash`, heading, invoice date = today in Copenhagen) and the hire goes `creating_draft`.
  3. A fresh `GET /customers/{n}` gives the VAT zone, payment terms and layout (the defaults when the customer has none) and, for a linked client, the recipient name and address. Missing or barred → rule 11, hire blocked.
  4. `findByReference` runs before **every** POST. A found draft is adopted only if its reference, customer, currency and net all equal ours; otherwise `economic_rejected` ("a draft with this reference already exists with different data"), hire blocked, no POST.
  5. `attempts` and `last_attempt_at` are committed, then exactly one POST is sent. A timeout or 5xx is never re-sent: the next try starts at step 4 and adopts the draft.
- **Outcomes:** 201 → `draft_created` (e-conomic's totals stored; a net that differs from ours sets `total_mismatch_at`, VAT ≠ 0 sets `vat_unexpected_at`; the draft is kept either way). 400 → `economic_rejected` with e-conomic's message, hire blocked. 401/403 → the agreement is marked invalid, the hire goes back to queued (the attempt isn't counted) and rule 1 blocks it. Tries used up → hire `failed` with `retry_required_at`. Every call is logged with the invoice as its target.
- **Retry** (`invoices.retry`, bulk on Hires and Invoices, and in the sheets): for failed hires and hires blocked by `economic_rejected`; clears that blocker, re-runs the rules and queues a manual draft job. Audited per hire.
- **Pending updates and reverts:** a deferred record whose data equals the invoice's `data_hash` is closed as a duplicate (reason `reverted`) and nothing is flagged. A revert after the draft clears `changed_after_draft_at` only when the data equals the invoice's current `data_hash`, and writes "Change reverted in CDS, data matches the draft again" in the hire's History.
- **Changed after draft:** the sheet shows the diff. "Update draft in e-conomic" PUTs the changed lines once and re-snapshots (only when the route, client and currency are unchanged: a new route would need a new trip scope); otherwise the person fixes the draft in e-conomic. "Mark reviewed" needs a note. Both are audited.
- **Heading:** `heading_template` (Invoicing defaults, audited), default `Hire {hire_ref}`. Placeholders `{hire_ref}`, `{booking_ref}`, `{client_reference}`, `{service_date}` (dd.mm.yyyy, Copenhagen time). A `[ … ]` group is dropped when a placeholder in it is empty. At most 250 characters after filling; unknown placeholders are refused on save. The invoice stores the filled heading.
- **Ad hoc address:** street (required if any part is given), postcode, city and country (from `CountryNames`) as separate columns, with e-conomic's limits; the old free-text address moved into street. The country goes to e-conomic as its English name.
- **Payment terms and layout** come from the customer (same fresh GET as the VAT zone), else the invoicing defaults; the invoice stores each value and its source, and the sheet shows it.
- **Invoice date** is the creation day in Europe/Copenhagen; e-conomic computes the due date.
- **Adopting after a lost response (2026-12-19):** a draft found by our reference is adopted when its customer and currency are ours and either its net equals ours or, once we have posted (`attempts` > 0), its lines (product, quantity, unit price, from the draft's own GET) equal ours. A net that differs is then flagged as on a normal create. Other lines or another customer block the hire as before. On a retry the lookup comes before the customer check, and a booked invoice with our reference blocks the hire.
- **Reference prefix (2026-12-19):** `sources.reference_prefix` (nullable, unique, `A-Z0-9`, up to 10). The invoice reference is `{prefix}-{external_ref}`, or the plain hire ref without a prefix (CDS). The draft's `references.other`, `findByReference` and the duplicate check all use it.
- **Stored errors (2026-12-19):** an invoice's error is stored as a translation key with its values (`last_error_key`, `last_error_params`) and shown in the reader's language; `last_error` keeps the English text or the original error for logs.
- **VAT setup before go-live (2026-12-19):** the product and VAT setup in the **real** e-conomic company must be confirmed by the accountant before go-live (client-questions A1). The app never decides VAT: it flags any draft whose VAT isn't 0 (`vat_unexpected_at`, Invoices → Unexpected VAT) and keeps it.
- **Agreement switch mid-draft:** a draft being created, updated or downloaded under an agreement that is no longer current is refused (a resumed draft fails with a message to look in the old company).
- **Assumptions:** a linked customer's recipient is the customer's own name and address from e-conomic; invoice `attempts` count across retries; the nightly 02:45 run also resumes hires stuck in `creating_draft` for over 30 minutes (they resume at `findByReference`).

## Phase 9 outcomes (2026-12-19)
- **Line text:** e-conomic's PDF can't print "→", so the draft line reads `01.12.2026 10:05 Hotel Kämp - Keilaranta 13, Espoo · Business Sedan · H1723` (plain hyphen, dd.mm.yyyy). The screens keep the arrow. Adoption compares product, quantity and price, so existing drafts are unaffected. Checked on the TEST company (agreement 2477189, `GET /self` first): a throwaway draft 9 printed the line exactly so in its PDF and was deleted (GET then 404).
- **Dashboard:** open to every signed-in user; the tiles, imports and blockers need `items.view`, system health needs `settings.manage`. Counts are cached 60 s, health 30 s; no e-conomic call on render. "Drafts created today" uses the Copenhagen day. The next expected import is the last import + 24 h.
- **Alerts:** de-duplicated in an `alerts` table (one open row per condition and subject), daily reminders at most, an all clear only for system-level conditions; hire alerts grouped per check. Sent synchronously by `alerts:check` (scheduler, every 5 min), never queued; a failed mail is logged and the in-app notification kept. Recipients by permission, with per-person delivery (Off / In app / In app and by email). Hire alerts default to in app, system alerts to in app + mail. Full table in `docs/operations.md`.
- **Scheduler watchdog:** a heartbeat every minute; when it is older than 10 minutes, `GET /health` runs the alert check itself.
- **Retention:** Settings → Data retention, defaults from client-questions A4 (still to be confirmed by the accountant): API logs 180 days, failed jobs 30, notifications 90, log files 14 (`LOG_DAILY_DAYS`). Redaction after 24 months is built but **off**; switching it on needs the password. Invoices, invoice lines, hires, customer mappings, merchant charge decisions and the activity log are never deleted.
- **Redaction** covers passenger, booker and chauffeur names, phones and emails in the stored payloads and `billable_items.chauffeur_name`; `payload_hash` keeps the original's hash.
- **Monitoring:** Sentry only with a DSN, with no personal data collected and every event scrubbed; logs scrubbed the same way. Laravel Pulse is **skipped** for now (Horizon, Sentry and the dashboard are enough); a possible later addition.
- **Backups:** spatie/laravel-backup configured with the destination disk from env; the provider is decided before phase 10.
- **Assumptions:** a source that never imported raises no missed-run alert; the e-conomic "last test" comes from the audit log; `ImportHadErrors`, `UnexpectedVat` and `TotalMismatch` don't remind (they stay listed on their screens).

## Proposed (awaiting confirmation)
- **4% rounding:** to the nearest cent (half-up), per line. Built this way in phase 7a (`BuildInvoiceLines`).
- **Data retention (for the accountant):** accounting records 5 years from the end of the financial year; passenger data redacted after 24 months; `api_logs` 180 days. Built as editable settings in phase 9 (redaction off until confirmed); see client-questions A4.
- **CDS `invoiceID`:** stored in the raw data; optionally only import hires where it's null.

## Open
- **Client reference on the invoice** (CDS `client_refs`, e.g. PO numbers): to discuss with the client. Store it in `billable_items.client_reference` either way.
- The two future source systems: names, channels, samples. Not needed for phase 1.
- **Currency:** CDS has no currency; EUR is assumed for all hires incl. UK (e.g. H1506 London). Confirm with the client whether any CDS prices are in GBP or other currencies.
