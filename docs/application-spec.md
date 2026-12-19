# CDS → e-conomic Integration: Application Spec

_Version 2 · 2026-12-10 · Read together with `database-schema.md` (v3) and `decisions-log.md` (which wins on any conflict)._

> **Terminology.** In this spec, "hire" is the UI word for a **billable item** (`billable_items`), and "client" means a **source client** (`source_clients`). "Hire ref" = `external_ref`. Model, class and table names follow the schema: `BillableItem`, `SourceClient`, `ItemBlocker`, `ImportBatch`, `RawRecord`, `ItemStatus`.

Contents:
1. Blocker engine
2. MCP ingest tools
3. Screens
4. Build order

---

## 1. Blocker engine

### 1.1 Principles
1. **Rules are pure.** A rule reads only our own database (the item, client, mapping, settings, country cache, merchant decisions). It never calls e-conomic or a geocoder, so a re-check is fast, safe to repeat, and testable without HTTP fakes.
2. **There are two kinds of blocker.**
   - **Computed**: produced by a rule. They clear themselves when the data is fixed, and can't be overridden.
   - **Raised**: written by a job after an external check (e-conomic rejected the customer, a possible duplicate was found). They're cleared only by a person, with a note, or by the job that raised them once it succeeds.
3. **Fix once, unblock many.** A fix triggers a re-check of *every* item it affects, not just the one on screen.
4. **Zero blockers means queue.** When a re-check leaves an item with no open blockers, the engine moves it to `queued` and dispatches the draft job **after the database commit**.

### 1.2 Structure

```
app/Blockers/
├── Contracts/BlockerRule.php      interface
├── Data/BlockerViolation.php      readonly DTO: type, field, messageKey, params, context
├── Data/EvaluationContext.php     settings, mappings, decisions, country cache, preloaded per batch
├── Rules/…                        one final class per rule
├── BlockerRegistry.php            rules registered via container tag 'blocker.rules', in order
└── BlockerEngine.php
```

```php
interface BlockerRule
{
    public function type(): BlockerType;

    /** Cheap guard, e.g. merchant rule only for clients with may_pay_by_link. */
    public function appliesTo(BillableItem $item, EvaluationContext $context): bool;

    /** @return list<BlockerViolation> empty when the rule passes */
    public function evaluate(BillableItem $item, EvaluationContext $context): array;
}
```

`BlockerType` (backed enum) carries `kind()` (computed/raised), `group()` (System, Customer, Product, Pricing, Amount), `permission()`, `severity()` and `labelKey()`.

### 1.3 `BlockerEngine::evaluate(Collection $items)`
1. Build one `EvaluationContext` for the whole batch with eager loading (no N+1).
2. For each item, in a short transaction with `lockForUpdate()`:
   - Skip it unless the status is `received`, `blocked` or `failed`.
   - Run the applicable rules and collect the violations.
   - **Diff** against the open *computed* blockers: new → insert; still present → keep (update message/context); gone → `resolved_at = now`, `resolution = auto_cleared`.
   - Open *raised* blockers are left alone.
   - Set `open_blocker_count`; status `blocked` if > 0, `queued` if 0.
3. After commit: dispatch `CreateDraftInvoiceJob` for items that became `queued`; fire `ItemBlocked` / `ItemUnblocked`.

### 1.4 Triggers (what causes a re-check)

| Event | Re-checks |
|---|---|
| `ItemIngested` / `ItemUpdatedFromSource` | that item |
| `CustomerLinked`, `CustomerCreated`, `CustomerMappingInvalidated` | all open items of that source client |
| `SourceClientUpdated` (e.g. `may_pay_by_link`, `is_adhoc` toggled) | all open items of that client |
| `MerchantChargeDecided` | the item with that `(source, external_ref)`, if imported |
| `AddressResolved` | all open items with an `item_locations` row of that address hash |
| `SettingsUpdated`, `SourceUpdated` | all open items (of that source) |
| `EconomicConnectionRestored` | all open items |
| Scheduler, nightly | all open items, as a safety net |

Bulk re-checks run as a queued `RecheckBlockersJob` in chunks of 200. A single item is re-checked synchronously so the sheet updates immediately.

### 1.5 Rules (phase 1)

| # | Type | Kind | Raised when | Field highlighted | Fixed by | Permission |
|---|---|---|---|---|---|---|
| 1 | `economic_connection_failed` | computed | Agreement status ≠ `connected` | — | Reconnect in Settings | `settings.manage` |
| 2 | `settings_incomplete` | computed | A required default is missing (layout, payment terms, VAT zone, products 1002/1008/1007, source cut-over) | — | Settings | `settings.manage` |
| 3 | `before_cut_over` | computed | `service_started_at` < source cut-over | `item.service_started_at` | Exclude | `items.exclude` |
| 4 | `status_not_importable` | computed | `status_in_source` not in the source's `importable_statuses` (e.g. the list was narrowed) | `item.status_in_source` | Exclude, or change the setting | `items.exclude` |
| 5 | `amount_invalid` | computed | `amount_minor` is null or ≤ 0 (CDS can send null prices) | `pricing.full_revenue_inc_tax` | Correct in CDS (next run refreshes it) or exclude | `items.exclude` |
| 6 | `currency_not_enabled` | computed | Currency not in the agreement's currencies (cached reference data) | `pricing.currency` | Enable in e-conomic, refresh reference data | `settings.manage` |
| 7 | `customer_not_linked` | computed | No active mapping. Context holds up to 5 candidates found by the lookup job. | `client.code` | Link or create | `customers.link` / `customers.create` |
| 8 | `adhoc_recipient_missing` | computed | Client `is_adhoc` and no `recipient_name` | `invoice.recipient_name` | Enter the recipient | `items.edit` |
| 9 | `trip_scope_unresolved` | computed | `trip_scope = unresolved` (no real address resolved and no city fallback) | `locations.N.address` for each unresolved row | Choose a country (remembered for the address) | `blockers.resolve.product` |
| 10 | `merchant_charge_unanswered` | computed | Client `may_pay_by_link` and no decision for `(source, external_ref)` | `pricing.merchant_charge` | Answer Yes/No | `blockers.resolve.merchant_charge` |
| 11 | `customer_invalid_in_economic` | raised | Draft job got "customer not found / barred" | `client.code` | Relink, then clear | `customers.link` |
| 12 | `possible_duplicate_invoice` | raised | Duplicate-check job found the external ref on a recent e-conomic invoice | `item.external_ref` | Exclude, or override with a note (super admin) | `items.exclude` / super admin |
| 13 | `economic_rejected` | raised | e-conomic returned a 4xx validation error the app can't fix; text stored | depends | Fix the data, then retry | `invoices.retry` |

Clients with `is_excluded = true` get no blocker: their items are set to `excluded` at ingest with the reason "client excluded".

### 1.6 External checks (jobs, not rules)
- **`FindCustomerCandidatesJob`**: once per unmapped source client per import batch. Searches e-conomic (filtered) by email and by name. Exact name **and** email → auto-link (`auto_exact`). Otherwise candidates go in the blocker context. The `ADHOC` client is linked to customer 111 at setup (`adhoc_default`).
- **`CheckDuplicateInvoiceJob`**: once per item at ingest, only until the source's `duplicate_check_until`. Raises `possible_duplicate_invoice`.
- **`CreateDraftInvoiceJob`**: known fixable error → raised blocker + back to `blocked`; transient error → retry with backoff; retries exhausted → `failed`.

### 1.7 UI behaviour
- Everyone with `items.view` sees all blockers. A fix control is enabled only with that blocker's permission; otherwise it shows "Needs: <role>".
- Blockers are grouped and ordered by severity: System → Customer → Product → Pricing → Amount.
- After any fix, the sheet re-runs `evaluate()` for that item. At 0 it shows "Queued for draft creation".

---

## 2. MCP ingest tools

### 2.1 Server
- `routes/ai.php`: `Mcp::web('/mcp/ingest', IngestServer::class)` behind `auth:sanctum` + a throttle. Each tool checks the token has ability `ingest:<source_key>` for the `source` it's called with.
- One service user and token per source (CDS: `cds-scheduler`), created and rotated in Settings.
- **Tools only take data in.** No tool reads e-conomic data, books anything or returns personal data.
- Tools stay thin: validate → store raw → dispatch → respond. Target under 2s; transforming runs in a queued job.

### 2.2 `get_sync_state`
Input: `{ "source": "cds" }`

Output:
```json
{
  "schema_version": "2",
  "source": "cds",
  "window_start": "2026-11-26",
  "window_end": "2026-12-09",
  "cut_over_date": "2027-01-01",
  "importable_statuses": ["Hire Complete"],
  "max_records_per_call": 50,
  "known_refs": [{ "external_ref": "H1690", "amount": "85.00" }, { "external_ref": "H1695", "amount": null }]
}
```
`window_start` = the later of (today − `import_window_days`) and the cut-over date, as local dates in the display time zone. `known_refs` = items already stored with a service date in the window, with their amount; the task skips hires whose `fullRevenueIncTax` is the same (amended in phase 5, see the decisions log).

### 2.3 `submit_records`
Input:
```json
{
  "source": "cds",
  "run": {
    "run_id": "0b6c…-uuid",
    "batch_index": 1,
    "batch_count": 2,
    "window_start": "2026-11-26",
    "window_end": "2026-12-09",
    "declared_row_count": 63,
    "declared_total": "18450.00"
  },
  "records": [
    {
      "external_ref": "H1699",
      "raw": {
        "client": { "client_code": "DCP", "client_name": "DCP Solutions GmbH" },
        "hire": { "…": "get_hire output, unchanged" },
        "report_row": { "…": "get_report_table(Hire) row, unchanged" }
      }
    }
  ]
}
```
See `tests/Fixtures/cds/records.json` for real examples of `raw`.

Rules:
- The task sends CDS records **raw and unchanged**. It does no mapping, no country/product/customer decisions. `CdsTransformer` does everything.
- `declared_total` is a decimal string (sum of `fullRevenueIncTax`, nulls as 0).
- Max 50 records per call; request max 2 MB.
- Envelope validation in the tool (source exists and is active, token ability, run fields, `external_ref` present). Content validation happens in the transformer.
- Free text is data: escaped in the UI, never executed or used as instructions.

Per record (raw stored first, then transformed in a job):

| Situation | Result |
|---|---|
| New `external_ref` | `accepted` |
| Known, same data hash (transformed data, not raw formatting) | `duplicate` |
| Known, different hash, not yet `draft_created` | `updated` (fields refreshed, blockers re-checked) |
| Known, different hash, draft created | `changed_after_draft` (stored, item flagged, draft untouched) |
| Envelope invalid | `rejected` + errors |

The tool returns `received` per record immediately; final per-record results appear in `finish_run` and in Imports.

### 2.4 `finish_run`
Input: `{ "source": "cds", "run_id": "…" }`. Called at the end of every run: a run with nothing to send calls it with `"batch_count": 0` (plus `window_start`/`window_end`) and no `submit_records`, which records an empty completed batch and sets `last_import_at` (phase 5). Waits briefly for transforming to finish, closes the batch, compares declared count and total with what was received. Mismatch → `completed_with_errors` + alert. Output: totals, `checksum_match`, rejected refs with errors.

### 2.5 The scheduled task (outline for its prompt)
1. `get_sync_state(source: "cds")`.
2. CDS `search_hires` for the window (max 31 days per call); keep hires whose status is in `importable_statuses`; drop `known_refs`.
3. One `get_report_table(table: Hire, modifiedFrom: window_start, pageSize: 500)`; match rows on `hireNo`; ignore rows outside the window.
4. `get_hire` for each remaining hire.
5. Build each record `{ external_ref, raw: { client, hire, report_row } }` without changing anything. Send in batches of 50 with `submit_records`.
6. `finish_run`; report the summary and any rejected refs.
7. Never change anything in CDS. Never send anything except CDS data.

Alerting: no finished import for 26 hours → red banner on the dashboard + email to admins.

---

## 3. Screens

Layout everywhere follows `docs/design/design-direction.md` ("Fjord"):
- A **dark sidebar** with the main sections, count badges, Settings, the language toggle EN/DA and the user block.
- Each page: Space Grotesk title and description with actions (search ⌘K, primary teal button) → status filter pills with counts → optional blocker summary cards → content.
- Sub-sections use tabs with the accent underline.
- Tables: checkbox column, hairline rows, hover state, tabular amounts, a footnote, scroll inside their container.
- Amounts in Danish format (`1.234,56`); dates `dd.mm.yy`.
- Detail views open in the **bottom sheet**.

### 3.1 Dashboard
- Tiles: **Blocked**, **Queued / processing**, **Drafts created today**, **Failed**, **Changed after draft**.
- Last import per source: time, counts, checksum status. Red banner if none in 26h.
- "Your blockers": counts per blocker type the current user can resolve, linking to a filtered Hires list.

### 3.2 Hires (the main work screen)
- **Tabs:** All · Blocked (n) · Queued · Draft created · Failed · Excluded · Changed after draft.
- **Filters:** source, pickup date range, client, blocker type, trip scope, status. Search by hire ref, booking ref or client.
- **Columns:** ☐ · Hire ref (preview icon) · Source · Pickup date · Client · Route (pickup → drop-off, shortened; "+N stops") · Scope pill (DK / Intl / ?) · Amount · Blockers (red badge) · Status pill.
- **Bulk actions:** Re-check, Exclude (with reason), Retry failed.

**Hire bottom sheet:**
- **Header:** hire ref, status pill, client, amount; **Retry**, **Exclude**, **Open draft**.
- **Blocker panel** at the top: one card per open blocker with its fix button; green "No blockers" when clear.
- **Sub-tabs** (blocking fields highlighted red with an explanation):
  1. **Hire**: refs, service type, times (local + zone), route with every location and its resolved country, vehicle, source status.
  2. **Client**: source client data, linked e-conomic customer, client flags.
  3. **Chauffeur & partner**
  4. **Pricing**: every source price component, the invoiced amount, the merchant charge decision.
  5. **Invoice preview**: exactly the lines and totals the draft will have, or has.
  6. **History**: activity log, blocker history, raw record revisions, related API calls.

**Fix modals:** Link customer · Create customer (admin enters the number; synchronous) · Resolve country (per unresolved location, "Remember for this address" on by default) · Merchant charge ("Paying by payment link?" Yes/No, date, note; shows the 1007 line on Yes) · Ad hoc recipient · Exclude (reason required) · Override raised blocker (super admin, note required).

### 3.3 Payment links (merchant charge register)
- All decisions: source, hire ref, client, applies, date, recorded by, imported yet?
- **Record** form: source + hire ref (works before import), Yes/No, date, note.

### 3.4 Invoices
- **Tabs:** Draft created · Failed · Changed after draft · Total mismatch · Unexpected VAT, each with a count (later Booked · Sent).
- **Columns:** Draft no. · Hire ref · Customer · Invoice date · Amount · Currency · Status · Created. Search by hire ref, draft no. or customer; filters for invoice date range and currency; 50 per page. Bulk Retry on the Failed tab (`invoices.retry`).
- **Invoice sheet** laid out like an e-conomic invoice: customer block left (recipient and structured address); settings right (draft no., date, due date, currency, payment terms, VAT zone, layout, each tagged "from the customer" or "invoicing default"); heading; lines (product no., text, qty, unit price, amount); totals, ours next to e-conomic's, with banners for a total mismatch or unexpected VAT. "Open in e-conomic" is an external link in a new tab (`economic.web_draft_url`); "Download PDF" goes through `GET /invoices/{invoice}/pdf` (`invoices.view`), which fetches the draft's PDF from e-conomic and logs the call.
- **Changed after draft:** the sheet shows old → new for amount, route, pickup and client. "Update draft in e-conomic" (PUT, sent once) when only the amount or other non-route data changed; otherwise the person fixes the draft by hand. "Mark reviewed" needs a note. Both are audited and clear the flag.
- **Hires:** queued hires read "Queued (drafts paused)" while automatic drafts are off; "Create drafts now" (selected or all queued) and Retry work in bulk and in the hire sheet; "Open draft" opens the invoice sheet.

### 3.5 Customers
- **Tabs:** Linked · Unlinked · Excluded.
- **Columns:** Source · Client code · Name · Email · e-conomic no. · Match method · Flags (Ad hoc · Pays by link · Excluded) · Open hires.
- **Client sheet:** mapping history; flags as switches (trigger re-checks); Relink / Unlink.
- **Go-live matching:** every unlinked client next to suggested e-conomic candidates.

### 3.6 Addresses
- Country cache: address, country, source (rule / city fallback / manual / geocoder), confidence, resolved by. Editable; edits trigger re-checks.
- Danish postcode list import status; alias list (editable); city → country list per source (editable).

### 3.7 Imports
- Batches per source: started, finished, window, received, accepted, duplicate, updated, changed after draft, rejected, checksum ✓/✗, status.
- Batch sheet: every raw record with its result and errors; "Re-transform" for rejected records.

### 3.8 Settings (`settings.manage` / `sources.manage`)
- **e-conomic connection:** status, agreement, "Test connection", rotate grant token.
- **Invoicing defaults:** layout, payment terms, VAT zone (e-conomic dropdowns + Refresh); products 1002/1008/1007; merchant rate; ad hoc customer number.
- **Sources:** per source: active, default currency, importable statuses (multi-select), window days, cut-over date (date picker + "1st of this/next month"; moving earlier warns), duplicate-check period, product strategy; MCP token (create, show once, revoke, last used).

### 3.9 Users & roles (`users.manage`)
Users list (invite, deactivate, reset 2FA); roles with a permission matrix.

### 3.10 Logs
API log (filter by service, status, date; sanitised request/response) and activity log.

### 3.11 Account
Profile, password, two-factor authentication, language.

---

## 4. Build order

Each phase is **one Claude Code session**. In every phase: plan mode → review → implement → `/check` → `code-reviewer` subagent → fix → commit. Don't start a phase until the previous one passes.

| Phase | Scope | Acceptance criteria |
|---|---|---|
| **0. Foundation** | MySQL 8.4 config, quality kit wired, packages (sanctum, laravel/mcp, spatie permission/settings/activitylog, horizon, brick/money), strict defaults, folder skeleton, `.env.example`, GitHub Actions CI | `/check` passes; CI valid; README has setup steps |
| **1. Design system + shell** | Tokens sampled from the e-conomic screenshots; `x-ui.*` components; app layout; auth screens restyled; EN/DA | Dev-only gallery shows every component; layout matches the screenshots |
| **2. Users & access** | Roles, permissions, super-admin `Gate::before`, seeders, Users & roles screens, policies, 2FA | A user without a permission gets 403 on every protected action |
| **3. Data layer** | All v3 migrations with CHECK constraints and generated-column uniques; models, casts, enums (`ItemStatus::canTransitionTo`), factories, money handling; seed the CDS source + city → country list | Constraint tests (duplicate `(source, external_ref)` fails, bad status fails, second open blocker fails); arch tests pass |
| **4. e-conomic client** | `EconomicClient` + resources (self, customers search/create, currencies, VAT zones, payment terms, layouts, products, draft create/get), DTOs, exceptions, retries, rate limiting, `api_logs`, reference cache; Settings → connection + defaults; `economic:ping`; production guard in local | `Http::fake` tests (200, 400, 404, 429, timeout); `economic:ping` works on the **test agreement**. *Needs the Postman samples first.* |
| **5. Ingestion + MCP** | Contracts, `IngestPipeline`, `CdsTransformer` (Windows→IANA zones, stops, null prices, currency from source), import batches, raw records, MCP server + 3 tools, tokens, Imports screen, `ingest:replay` command | Transformer tests on `tests/Fixtures/cds/records.json`; every result type tested; end-to-end via Claude Code locally |
| **6. Country resolver** | Danish postcode import, aliases, city fallback, `CountryResolver`, `item_locations`, trip scope, Addresses screen | All 37 cases in `tests/Fixtures/cds/addresses.json` pass |
| **7. Blocker engine + Hires** | Engine, rules 1–13, triggers, re-check jobs, `FindCustomerCandidatesJob`, Hires list + sheet + fix modals, Customers + go-live matching, Payment links | Each rule pass/fail tested; "fix once, unblock many"; zero blockers → queued |
| **8. Draft invoices** | `BuildInvoice` (1002/1008, 1007 at 4% half-up, ad hoc recipient), `CreateDraftInvoiceJob` (lock, unique, timeout check via reference), `CheckDuplicateInvoiceJob`, Invoices screens | 100.00 + merchant → 104.00; no double draft on retry; drafts created on the test agreement |
| **9. Operations** | Dashboard, missed-run alert, notifications, retention/prune, logs screens, Horizon/Pulse access, backups, Sentry | Prune tests; alert fires after 26h without a run |
| **10. Go-live** | Scheduled task prompt, MCP connector, dry runs on the test agreement, production agreement, cut-over, parallel run | Checklist signed off |
