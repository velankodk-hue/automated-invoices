# Multi-Source Ingestion Architecture

_Version 2 · 2026-12-10 · Works with `database-schema.md` v3 (MySQL) and `application-spec.md` v2._

## 1. Goal
CDS is the first source, not the only one. Other systems may supply billable work through:
- **MCP push**: a Claude task or another MCP client sends records (CDS today).
- **API pull**: Laravel fetches from a system's REST API on a schedule.
- **File upload**: a user uploads CSV / XLSX / JSON.
- **Webhook push** (later): a system calls our endpoint when a job completes.

Everything after the data arrives is **identical for every source**: customer matching, blockers, invoice building, draft creation, screens. Only getting the data and transforming it differ per source.

**Phase 1 builds only:** the contracts, `IngestPipeline`, the MCP push channel and `CdsTransformer`. API pull, file upload and webhooks are added when a real source needs them.

## 2. The pipeline

```
 CHANNEL (per source)          RAW (all sources)         TRANSFORM (per source)        CANONICAL (shared)
 ─────────────────────         ─────────────────         ──────────────────────        ─────────────────────────────
 MCP push   ─┐                                                                         validate canonical rules
 API pull   ─┼─► import_batch ──► raw_records ──► Transformer (code or mapping) ──► BillableItemData DTO
 File upload─┤   (who, when,      (payload stored     (versioned, testable,             │
 Webhook    ─┘    file, cursor)    exactly, hashed)    errors → raw record rejected)    ▼
                                                                                  upsert billable_item
                                                                              (unique per source + external_ref)
                                                                                         │
                                                                                         ▼
                                                     customer match → blockers → queue → e-conomic draft
```

### Stage rules
1. **Acquire.** The channel creates an `import_batch` and stores every incoming record as a `raw_record` **before anything else**.
2. **Transform.** The source's transformer turns one raw record into one `BillableItemData`, or a list of errors.
   - Errors mark the raw record `rejected`; it's shown in Imports and can be re-transformed after a fix.
   - The transformer version is stored on every record, so a fixed transformer can be re-run over stored raw data.
3. **Validate.** The same canonical rules for every source: required fields, currency, amount ≥ 0 or null, valid dates, status in the source's `importable_statuses`, not before the source's cut-over.
4. **Upsert.** Dedupe on `(source_id, external_ref)`: new → created; same hash → duplicate; changed before draft → updated; changed after draft → flagged.
5. **Everything after this is source-agnostic**, except per-source settings (product strategy, currency, statuses, window, cut-over).

## 3. Code structure

```
app/Ingestion/
├── Contracts/
│   ├── Channel.php            acquire(): ImportBatch
│   ├── Transformer.php        version(): string; transform(RawRecord): TransformResult
│   └── SourceConnector.php    API pull only: fetch(Cursor): iterable<array>, nextCursor()
├── Channels/
│   └── McpPushChannel.php     (ApiPullChannel, FileUploadChannel, WebhookChannel later)
├── Transformers/
│   └── CdsTransformer.php     (MappingProfileTransformer later)
├── Connectors/                (one per API source, later)
├── Data/
│   ├── BillableItemData.php
│   ├── LocationData.php
│   └── TransformResult.php
├── Support/
│   └── WindowsTimeZoneMap.php Windows zone ID → IANA (CLDR windowsZones)
├── SourceRegistry.php         resolves channel + transformer from the sources table
└── IngestPipeline.php         store raw → transform → validate → upsert → fire events
```

**Adding a new source** = one row in `sources` + a transformer class (and a connector for API pull), or a mapping profile in the UI (files). Nothing else changes.

| Source type | Transformer | Why |
|---|---|---|
| Structured API or MCP (CDS) | **Code class**, unit-tested on real samples | Nested data and price logic are safer in tested code |
| Files from people | **Mapping profile** in the DB, edited in the UI | Columns change; admins adjust without a deploy |

## 4. Canonical model: `BillableItemData`

| Field | Notes |
|---|---|
| source_key, external_ref | e.g. `cds`, `H1699` |
| booking_ref | optional |
| status_in_source | e.g. `Hire Complete` |
| service_type | e.g. Transfer, Hourly, Airport Drop-off |
| service_started_at, service_ended_at, completed_at | `CarbonImmutable` in UTC |
| source_time_zone | IANA zone |
| source_city | e.g. Copenhagen |
| client: external_code, name, email, phone, address, registration_no | address and registration number optional (CDS has neither) |
| locations | ordered list of `LocationData` (role pickup/stop/dropoff, address, is_placeholder) |
| description | for sources without addresses |
| vehicle_type, chauffeur_name, partner_name, client_reference | optional |
| currency, amount_minor | amount may be null (becomes a blocker) |
| revenue_ex_tax_minor, cost_minor | optional |

## 5. `CdsTransformer` rules (from real CDS data, see `cds-data-findings.md`)
- `raw` = `{ client, hire, report_row }` (examples in `tests/Fixtures/cds/records.json`).
- `external_ref` = `hire.hire_ref`; must equal `report_row.hireNo`.
- `status_in_source` = `hire.hire_status`.
- Times: `hire.pickup_at` is local with no offset; zone from `hire.pickup_time_zone` (Windows ID, e.g. "Romance Standard Time" → Europe/Paris, "FLE Standard Time" → Europe/Helsinki). Unknown zone → rejected.
- Locations: pickup = `hire.pickup_address`; stops = `hire.stops[*].address` in `stop_no` order; drop-off = `hire.dropoff_address`. Placeholders (case-insensitive, trimmed): "as directed", "tbc", "tba", "n/a", empty → `is_placeholder = true`.
- Amount: `report_row.fullRevenueIncTax` (decimal → minor units with brick/money, half-up). Null stays null.
- `revenue_ex_tax_minor` = `fullRevenue`; `cost_minor` = `fullCost`.
- Currency: the source's `default_currency` (CDS has no currency field).
- Client: `client.client_code` / `client.client_name`; booker email and phone are not the client's.
- `client_reference`: `hire.client_refs` values joined with " / ".
- Passenger, booker and chauffeur personal data stays only in the raw payload.

## 6. Channel details

### MCP push (phase 1)
- Tools: `get_sync_state(source)`, `submit_records(source, run, records[])`, `finish_run(source, run_id)` (see `application-spec.md` §2).
- **A token per source** with Sanctum ability `ingest:<source_key>`. The CDS token can't submit as another source.

### API pull (later)
- A scheduled `PullSourceJob` per active source; the connector fetches pages from the last cursor.
- The cursor is saved **only after** the raw records are committed.
- Same HTTP rules as the e-conomic client: timeouts, retries with backoff, rate limits, `api_logs`.

### File upload (later)
1. Upload (CSV, XLSX, JSON). Stored privately with its checksum; the same file twice is rejected.
2. Choose or create a mapping profile in a UI that shows the headers and first rows.
3. **Dry run**: transform and validate, show the counts and every error. Nothing saved as billable items.
4. Confirm to import; large files run in a queued, chunked job.
- `spatie/simple-excel`. Security: extension + MIME check, size limit, private storage, formulas never evaluated.

### Webhook (later)
Signed requests (HMAC per source), 202 immediately, then the same raw → transform pipeline.

## 7. Schema
All tables for this architecture are in `database-schema.md` v3. Deferred tables (`file_mapping_profiles`, `billable_item_lines`) are created when the first non-CDS source needs them.
