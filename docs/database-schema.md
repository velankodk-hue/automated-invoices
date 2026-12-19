# CDS → e-conomic Integration: Database Schema

_Version 3 · 2026-12-10 · **MySQL 8.4 LTS** (InnoDB) · Laravel · Single company · **Multi-source**_

Changes in v3:
- Source-agnostic names: `hires` → `billable_items`, `cds_clients` → `source_clients`, `import_runs` → `import_batches`, `hire_payload_revisions` → `raw_records`, `hire_blockers` → `item_blockers`.
- New: `sources`, `item_locations` (pickup, stops, drop-off), `city_countries`.
- Per-source settings moved onto `sources`.
- CDS findings applied (stops, time zones, currency, 14-day window, importable statuses).

## 1. Conventions (apply to every table)

| Topic | Rule |
|---|---|
| Engine / charset | InnoDB, `utf8mb4`, collation `utf8mb4_0900_ai_ci`. Refs, codes and hashes: `ascii` + `ascii_bin`. |
| Primary keys | `id bigint unsigned` auto-increment. Tables shown in URLs also get a `ulid char(26)` unique column used as the route key. |
| Money | `bigint` in **minor units** (cents) + `currency char(3)`. Never float or decimal. |
| Rates | Integer **basis points** (4% = `400`). Rounding is half-up to the cent, per line. |
| Timestamps | `datetime(6)` in **UTC**. App and DB connection both in UTC (`'timezone' => '+00:00'`). The UI shows Europe/Copenhagen. Avoids MySQL `timestamp`'s 2038 limit. |
| Status / type columns | `varchar(32)` + PHP backed enum + `CHECK` constraint. No MySQL `ENUM`. |
| Raw data | `json`. `payload_hash` is computed **in PHP** from a canonical form (keys sorted recursively, `JSON_UNESCAPED_UNICODE \| JSON_UNESCAPED_SLASHES`) before saving, because MySQL reorders stored JSON. |
| "Only one active row" | MySQL has no partial indexes. Use a **stored generated column** that holds the key while the row is active and `NULL` otherwise, with a `UNIQUE` index on it (NULLs don't collide). |
| CHECK constraints | Added with `DB::statement('ALTER TABLE … ADD CONSTRAINT … CHECK (…)')` in the same migration. |
| Foreign keys | Always declared. `restrictOnDelete` for financial data; `cascadeOnDelete` only for pure child rows. |
| Deletes | No soft deletes on financial records. Rows are *excluded* or *invalidated* with a reason, who and when. |
| Who did it | `*_by` (FK users) + `*_at`. Full change history in the activity log. |
| Naming | snake_case, plural tables, `_id` FKs, `_at` timestamps, `_minor` money, `is_`/`has_` booleans. Never name a table `jobs` (Laravel's queue table). |
| Server | MySQL 8.4 (min 8.0.16). **Not MariaDB.** `strict => true`. |

## 2. Entity overview

```mermaid
erDiagram
    sources ||--o{ import_batches : receives
    sources ||--o{ source_clients : has
    sources ||--o{ billable_items : supplies
    import_batches ||--o{ raw_records : contains
    raw_records }o--o| billable_items : "becomes"
    source_clients ||--o{ billable_items : "billed to"
    source_clients ||--o{ customer_mappings : "linked via"
    billable_items ||--o{ item_locations : has
    billable_items ||--o{ item_blockers : has
    billable_items ||--o| merchant_charge_decisions : has
    billable_items ||--o| invoices : produces
    invoices ||--|{ invoice_lines : contains
    economic_agreements ||--o{ invoices : "created in"
    economic_agreements ||--o{ customer_mappings : "in"
```

## 3. Tables

### 3.1 Users and access
**`users`**: Laravel default + `locale varchar(5) default 'en'`, `is_active boolean default true`, `last_login_at datetime(6) null`, plus the 2FA columns from the starter kit/Fortify.

**Roles and permissions:** `spatie/laravel-permission`.
- `super-admin` gets everything via `Gate::before`.
- Permissions: `items.view`, `items.edit`, `items.exclude`, `blockers.resolve.product`, `blockers.resolve.merchant_charge`, `customers.link`, `customers.create`, `invoices.view`, `invoices.retry`, `sources.manage`, `settings.manage`, `users.manage`.

**MCP tokens:** Sanctum `personal_access_tokens`. One service user per source (e.g. `cds-scheduler`), with ability `ingest:<source_key>` only.

### 3.2 Sources

**`sources`**: one row per external system. CDS is seeded.

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| key | varchar(32) ascii_bin unique | `cds` |
| reference_prefix | varchar(10) ascii null unique | CHECK `^[A-Z0-9]{1,10}$`. Invoice reference `{prefix}-{external_ref}`; null (CDS) = the plain hire ref |
| name | varchar(255) | "CDS" |
| channel | varchar(32) | CHECK: `mcp_push`, `api_pull`, `file_upload`, `webhook` |
| transformer | varchar(255) | Class name, e.g. `App\Ingestion\Transformers\CdsTransformer`, or `mapping_profile` |
| default_currency | char(3) | `EUR` |
| importable_statuses | json | `["Hire Complete"]`. Editable in Settings. |
| import_window_days | smallint unsigned | `14` |
| cut_over_date | date | |
| product_strategy | varchar(32) | CHECK: `trip_scope`, `service_type_map`, `fixed`, `from_source`. CDS: `trip_scope`. |
| product_config | json null | e.g. a service-type map, for future sources |
| config | text null | **Encrypted** json: credentials, cursors, schedule for API-pull sources |
| duplicate_check_until | date null | |
| is_active | boolean default true | |
| last_import_at | datetime(6) null | For the missed-run alert |
| timestamps | | |

### 3.3 e-conomic connection and global settings

**`economic_agreements`**: one row per agreement ever connected; the current one is the last connected (`verified_at`), and only it holds a token. Its token is shared by every user and by background jobs. A switch keeps the old row (token cleared, status `revoked`) with its invoices and client links.

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| name | varchar(255) | From `GET /self` |
| agreement_number | int unsigned unique | |
| grant_token | text null | **Encrypted cast**. The AppSecretToken stays in `.env`. Null after "Disconnect"; CHECK: `connected` needs a token |
| granted_by_name | varchar(255) null | The e-conomic user the token was granted under (`GET /self` → `user.name`), shown as "Granted by" |
| granted_by_email | varchar(255) null | `user.email` from `GET /self` |
| status | varchar(32) | CHECK: `connected`, `invalid`, `revoked` |
| verified_at | datetime(6) null | |
| last_error | text null | |
| timestamps | | |

**`settings`** (`spatie/laravel-settings`), `InvoicingSettings`:

| Setting | Example |
|---|---|
| default_layout_number | from e-conomic |
| default_payment_terms_number | Net 8 days |
| default_vat_zone_number | VAT exempt |
| product_international | `"1002"` |
| product_domestic | `"1008"` |
| product_merchant_charge | `"1007"` |
| merchant_charge_rate_bps | 400 |
| adhoc_customer_number | 111 |
| auto_link_customers | true |
| customer_group_number | 1 (for customers created from the app) |
| missed_run_alert_hours | 26 |

### 3.4 Ingest

**`import_batches`**

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| ulid | char(26) unique | |
| source_id | FK sources | |
| channel | varchar(32) | CHECK as `sources.channel` |
| client_run_id | char(36) null | The task's `run_id`. Unique `(source_id, client_run_id)`. |
| status | varchar(32) | CHECK: `processing`, `completed`, `completed_with_errors`, `failed` |
| window_start, window_end | date null | |
| batch_count, batches_received | smallint unsigned | For MCP runs sent in parts |
| declared_row_count | int unsigned null | |
| declared_total_minor | bigint null | |
| received_count, accepted_count, duplicate_count, updated_count, changed_after_draft_count, rejected_count | int unsigned default 0 | |
| file_path, original_filename | varchar null | File uploads (later) |
| file_checksum | char(64) ascii_bin null | Unique `(source_id, file_checksum)` |
| is_dry_run | boolean default false | |
| created_by | FK users | Service user or uploader |
| started_at, finished_at | datetime(6) | finished_at null |

**`raw_records`**: every record exactly as received, before transforming.

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| import_batch_id | FK import_batches | |
| source_id | FK sources | |
| row_number | int unsigned null | For files |
| external_ref | varchar(64) ascii_bin null | Read from the payload if possible |
| payload | json | |
| payload_hash | char(64) ascii_bin | |
| status | varchar(32) | CHECK: `pending`, `transformed`, `duplicate`, `updated`, `changed_after_draft`, `rejected` |
| errors | json null | |
| transformer_version | varchar(32) null | |
| billable_item_id | FK billable_items null | |
| received_at | datetime(6) | |

Indexes: `(source_id, external_ref)`, `(import_batch_id, status)`.

**`source_clients`**

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| source_id | FK sources | |
| external_code | varchar(64) ascii_bin | CDS `client_code`. Unique `(source_id, external_code)`. |
| name | varchar(255) | |
| email | varchar(255) null | index |
| phone | varchar(64) null | |
| address | text null | CDS has none |
| registration_no | varchar(64) null | CDS has none |
| is_adhoc | boolean default false | CDS `ADHOC` → customer 111 |
| may_pay_by_link | boolean default false | |
| is_excluded | boolean default false | e.g. "TEST TESTESEN" |
| raw_payload | json null | |
| first_seen_at, last_seen_at | datetime(6) | |
| timestamps | | |

**`billable_items`**: the central table (UI label "Hires").

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| ulid | char(26) unique | Route key |
| source_id | FK sources | |
| external_ref | varchar(64) ascii_bin | CDS hire ref, e.g. `H1699`. **Unique `(source_id, external_ref)`.** |
| booking_ref | varchar(64) ascii_bin null | index |
| import_batch_id | FK import_batches | First batch that brought it in |
| source_client_id | FK source_clients | |
| status | varchar(32) | CHECK, see §4 |
| status_in_source | varchar(64) | e.g. `Hire Complete` |
| service_type | varchar(64) null | CDS `booking_type`: Transfer, Hourly, Airport Drop-off… |
| service_started_at | datetime(6) | Pickup, converted to UTC |
| service_ended_at, completed_at | datetime(6) null | |
| source_time_zone | varchar(64) null | IANA zone after conversion (e.g. `Europe/Copenhagen`) |
| source_city | varchar(128) null | CDS `city`; fallback for the country |
| pickup_address, dropoff_address | text null | For display |
| description | text null | For sources without addresses |
| trip_scope | varchar(32) | CHECK: `domestic`, `international`, `unresolved` |
| vehicle_type | varchar(64) null | |
| chauffeur_name, partner_name | varchar(255) null | |
| client_reference | varchar(255) null | CDS `client_refs` (whether it goes on the invoice is open) |
| recipient_name | varchar(255) null | Ad hoc invoices |
| recipient_street | varchar(250) null | Ad hoc address (phase 8; replaced `recipient_address`, whose text moved here). Required when any address part is given. |
| recipient_zip, recipient_city | varchar(50) null, varchar(250) null | e-conomic's limits |
| recipient_country_code | char(2) null | ISO code from `CountryNames`; sent to e-conomic as the English name |
| currency | char(3) | From the source default when the source has none. CHECK regex. |
| amount_minor | bigint null | CDS `fullRevenueIncTax`. Null allowed (CDS can send none; it's a blocker). CHECK `amount_minor IS NULL OR amount_minor >= 0`. |
| revenue_ex_tax_minor, cost_minor | bigint null | |
| payload | json | Latest raw record |
| data_hash | char(64) ascii_bin | Hash of the transformed data (`CanonicalItemHash`), not of the raw payload; decides duplicate / updated |
| latest_data_hash | char(64) ascii_bin null | Data hash of what the source sent last (the item's own stays frozen under a draft) |
| open_blocker_count | smallint unsigned default 0 | |
| duplicate_checked_at | datetime(6) null | Phase 7b: set when the duplicate check ran; inside the source's window the engine waits for it |
| changed_after_draft_at | datetime(6) null | |
| excluded_at | datetime(6) null | |
| excluded_by | FK users null | |
| excluded_reason | varchar(500) null | |
| timestamps | | |

Indexes: `(status, open_blocker_count)`, `(source_client_id, status)`, `service_started_at`, `booking_ref`.

**`item_locations`**: pickup, every stop and drop-off, so country detection covers the whole route.

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| billable_item_id | FK billable_items, cascade | |
| sequence | smallint unsigned | 0 = pickup … last = drop-off. Unique `(billable_item_id, sequence)`. |
| role | varchar(16) | CHECK: `pickup`, `stop`, `dropoff` |
| address | text | As received |
| address_hash | char(64) ascii_bin | index; links to `address_country_cache` |
| is_placeholder | boolean | "As directed", "TbC"… ignored for scope |
| country_code | char(2) null | Resolved |

### 3.5 Blockers

**`item_blockers`**

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| billable_item_id | FK billable_items, cascade | |
| type | varchar(48) | CHECK against `BlockerType` |
| kind | varchar(16) | CHECK: `computed`, `raised` |
| field | varchar(128) null | Dot path, e.g. `client.email`, `locations.2.address` |
| message_key | varchar(191) | Translation key |
| message_params, context | json null | |
| detected_at | datetime(6) | |
| resolved_at | datetime(6) null | |
| resolved_by | FK users null | |
| resolution | varchar(32) null | CHECK: `fixed`, `auto_cleared`, `overridden` |
| resolution_note | text null | |
| open_key | varchar(200) **stored generated** | `IF(resolved_at IS NULL, CONCAT(billable_item_id,':',type,':',IFNULL(field,'')), NULL)`. **Unique.** |

Indexes: `(resolved_at, type)`, `(billable_item_id, resolved_at)`.

### 3.6 Customers

**`customer_mappings`**

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| source_client_id | FK source_clients | |
| economic_agreement_id | FK economic_agreements | |
| economic_customer_number | int unsigned | Several source clients may share one |
| economic_customer_name | varchar(255) | Display only |
| match_method | varchar(32) | CHECK: `auto_exact`, `admin_selected`, `admin_created`, `adhoc_default` |
| linked_by | FK users null | |
| linked_at | datetime(6) | |
| invalidated_at | datetime(6) null | |
| invalidated_reason | text null | |
| active_key | varchar(64) **stored generated** | `IF(invalidated_at IS NULL, CONCAT(source_client_id,':',economic_agreement_id), NULL)`. **Unique.** |

Also on `source_clients` (phase 7b): `customer_candidates json null` (up to 5 `{number, name, email, barred, matched_on, exact}` from the lookup), `candidates_checked_at`, `candidates_requested_at` (datetime(6) null).

**`economic_invoice_texts`** (duplicate-check index, phase 7b; pruned once every source's `duplicate_check_until` has passed)

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| economic_agreement_id | FK economic_agreements | cascade |
| kind | varchar(16) | CHECK: `draft`, `booked` |
| invoice_number | bigint unsigned | Unique with agreement and kind |
| invoice_date | date | Indexed with agreement |
| customer_number | bigint unsigned null | |
| customer_name | varchar(255) null | The recipient's name |
| net_amount_minor | bigint | |
| currency | char(3) | CHECK |
| search_text | text | Other reference, heading, text lines and line descriptions, upper-case |
| indexed_at | datetime(6) | |

### 3.7 Pricing rules and country data

**`merchant_charge_decisions`**

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| source_id | FK sources | |
| external_ref | varchar(64) ascii_bin | Unique `(source_id, external_ref)`. Can be recorded before import. |
| billable_item_id | FK billable_items null | |
| applies | boolean | Client pays by payment link → 1007 line |
| rate_bps | int unsigned | Copied from settings |
| payment_link_sent_at | datetime(6) null | |
| provider, provider_reference | varchar null | Future |
| decided_by | FK users | |
| decided_at | datetime(6) | |
| note | text null | |

**`address_country_cache`**: `address_hash` unique, `normalized_address`, `country_code char(2)`, `source` (CHECK `rule`, `city_fallback`, `geocoder`, `manual`), `confidence tinyint`, `provider`, `resolved_by` FK null, timestamps.

**`danish_postcodes`**: `postcode char(4)`, `town`, `town_normalized`; unique `(postcode, town_normalized)`.

**`place_aliases`**: `alias_normalized` unique (e.g. `kastrup`, `cph`, `kobenhavn`, `zurich`, `zrh`, `arlanda`), `country_code`, `note`, timestamps.

**`city_countries`**: maps a source's operating city to a country, as the fallback.

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| source_id | FK sources | |
| city_normalized | varchar(128) | Unique `(source_id, city_normalized)` |
| country_code | char(2) | Seeded for CDS's 48 cities (Copenhagen DK, Aarhus DK, Billund DK, Oslo NO, Helsinki FI, Doha QA, …) |

### 3.8 Invoices

**`invoices`**: one per billable item, a snapshot of what was sent.

| Column | Type | Notes |
|---|---|---|
| id | bigint unsigned PK | |
| ulid | char(26) unique | |
| billable_item_id | FK billable_items **unique** | |
| economic_agreement_id | FK economic_agreements | |
| economic_customer_number | int unsigned | |
| status | varchar(32) | CHECK: `pending`, `creating`, `draft_created`, `failed` (later `booked`, `sent`) |
| economic_draft_number | int unsigned null | Unique `(economic_agreement_id, economic_draft_number)` |
| economic_booked_number | int unsigned null | Same pattern |
| reference | varchar(64) ascii_bin | External ref, also written on the draft |
| invoice_date | date | |
| due_date | date null | |
| currency | char(3) | |
| payment_terms_number, vat_zone_number, layout_number | int unsigned | From the customer's fresh GET, else the invoicing defaults |
| payment_terms_source, vat_zone_source, layout_source | varchar(16) | CHECK `customer`, `default` (`ConfigSource`): where the value came from |
| customer_name | varchar(255) null | The e-conomic customer's name at creation |
| recipient_name | varchar(255) | |
| recipient_street, recipient_zip, recipient_city, recipient_country_code | as on `billable_items` | The ad hoc recipient, or the linked customer's own address |
| heading | varchar(255) null | Filled from `heading_template`, at most 250 characters |
| data_hash | char(64) ascii null | The item's `data_hash` the draft was built from; a later record with the same hash is no change (revert) |
| expected_net_minor | bigint default 0 | Sum of our lines; compared with e-conomic's net |
| net_minor, vat_minor, gross_minor | bigint | e-conomic's totals. CHECK `gross_minor = net_minor + vat_minor` |
| total_mismatch_at, vat_unexpected_at | datetime(6) null | Flags: e-conomic's net ≠ ours; e-conomic added VAT. The draft is kept either way. |
| change_reviewed_at, change_reviewed_by, change_review_note | datetime(6) null, FK users null, text null | "Mark reviewed" for a change after the draft (or "Draft updated in e-conomic"). CHECK: set together. |
| attempts | smallint unsigned default 0 | |
| last_error | text null | English text or the original error, for logs |
| last_error_key, last_error_params | varchar(500) null, json null | The error a person sees, translated when shown |
| last_attempt_at, draft_created_at | datetime(6) null | `attempts` and `last_attempt_at` are committed before each POST |
| timestamps | | |

Index `(status, created_at)` for the Invoices screen.

**`invoice_lines`**: `invoice_id` FK cascade, `line_number` (unique with invoice), `kind` (CHECK `item`, `merchant_charge`), `product_number varchar(32)`, `description text`, `quantity decimal(12,2)`, `unit_net_price_minor bigint`, `discount_bps int unsigned default 0`, `total_net_minor bigint`.

### 3.9 Logs and audit
**`api_logs`**: `service` (`economic`, `geocoder`, later source APIs), `method`, `endpoint` (no tokens), `status_code`, `duration_ms`, `request_body` json (sanitised), `response_body` json (truncated), `error`, `correlation_id char(36)`, `remote_log_id varchar(64)` (e-conomic's `logId`), `user_id` FK users null (restrict; the signed-in user whose request made the call, null for jobs and commands), morph `loggable`, `created_at`. Pruned after 180 days.

**`activity_log`**: `spatie/laravel-activitylog`, log name `security`, index `(log_name, created_at)` for Settings → Logs → Activity. Entries of actions that call e-conomic carry `properties.correlation_id`, linking them to their `api_logs` rows.

**Framework:** `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `sessions`, `password_reset_tokens`.

### 3.10 Deferred (created when the first non-CDS source needs them)
- `file_mapping_profiles` (see `ingestion-architecture.md` §7)
- `billable_item_lines` (multi-line items)

## 4. Status lifecycles

**Billable item (`billable_items.status`)**
```
received ──► blocked ◄──► (blockers resolved) ──► queued ──► creating_draft ──► draft_created
    │                                                           │
    └──► excluded (human, excluded client, cut-over)            └──► failed ──► (retry) ──► queued
```
Transitions only through `ItemStatus::canTransitionTo()`. "Changed after draft" is a flag, not a status.

**Invoice:** `pending → creating → draft_created | failed` (later `booked`, `sent`).

## 5. Integrity guarantees

| Risk | Guard |
|---|---|
| Same item imported twice | unique `(source_id, external_ref)` |
| Same MCP batch twice | unique `(source_id, client_run_id)` |
| Same file twice | unique `(source_id, file_checksum)` |
| Two invoices for one item | `invoices.billable_item_id` unique |
| Same draft linked twice | unique `(economic_agreement_id, economic_draft_number)` |
| Two active customer links | unique generated `active_key` |
| Duplicate open blockers | unique generated `open_key` |
| Invalid status values | `CHECK` constraints |
| Broken amounts | `CHECK amount_minor >= 0`, `gross = net + vat` |
| Two jobs on one item | `UPDATE … SET status='creating_draft' WHERE id=? AND status='queued'` (affected rows = 1) + `ShouldBeUnique` |

## 6. Data retention (to confirm with the accountant)
- Accounting records: 5 years from the end of the financial year.
- Personal data in `billable_items.payload` and `raw_records.payload`: redacted after 24 months.
- `api_logs`: 180 days.
