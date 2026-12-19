# Operations

How the app watches itself, what it keeps and for how long, and what production needs set
up. Phase 9. The business decisions behind these rules are in `docs/decisions-log.md`.

## Scheduled tasks

The scheduler (`php artisan schedule:run` every minute, from cron or the host's scheduler)
runs everything below. `php artisan schedule:list` shows the current list.

| Time (UTC) | Task | What it does |
|---|---|---|
| every minute | `scheduler-heartbeat` | Records that the scheduler is alive (`task_runs.scheduler`). |
| every minute | `QueueHeartbeatJob` on `default` and `economic` | Proves a worker picks jobs from each queue. |
| every 5 min | `alerts:check` | Opens, reminds and resolves alerts (below). |
| 02:00 | `RefreshAgreementCurrenciesJob` | e-conomic currencies. |
| 02:30 | `RecheckBlockersJob` | Nightly re-check of every open hire. |
| 02:45 | `QueueDraftsJob` | Queues drafts (when automatic drafts are on). |
| 03:00 | `duplicates:check` | Duplicate-check index. |
| 04:00 | `retention:prune` | Deletes expired logs, failed jobs and notifications. |
| 04:30 | `retention:redact` | Redacts old personal data (off by default). |
| 01:00 / 01:30 / 07:00 | `backup:clean` / `backup:run` / `backup:monitor` | Only with `BACKUP_ENABLED=true`. |

Each task's last run shows on the dashboard under **System health** (super admins and
`settings.manage`).

## Alerts

`alerts:check` compares what is wrong now with the open alerts in the `alerts` table:

- A new problem opens an alert and notifies once.
- A lasting problem reminds at most once a day (not for import errors, unexpected VAT or
  total mismatches: they stay listed on Imports and Invoices).
- A problem that is gone resolves its alert. System-level problems (missed run, e-conomic
  connection, queue, scheduler) send an "all clear".
- Hire problems are grouped: one notification per condition per check, listing up to ten
  hire refs.

| Condition | Raised when | Who hears about it | Default |
|---|---|---|---|
| Missed import run | An active source's last import is older than *Missed run alert hours* (26 h, Settings → Invoicing defaults). A source that never imported raises nothing. | `sources.manage` | in app + mail |
| Import with errors or checksum mismatch | A finished import of the last 7 days completed with errors or its checksum differs | `sources.manage` | in app + mail |
| e-conomic connection broken | The current agreement is invalid or revoked | `settings.manage` | in app + mail |
| Draft failed | A hire is `failed` (tries used up) | `invoices.retry` | in app |
| Unexpected VAT / Total mismatch | A draft is flagged | `invoices.view` | in app |
| Hire changed after its draft | `changed_after_draft_at` is set | `invoices.view` | in app |
| Possible duplicate | An open possible-duplicate blocker | `items.exclude` | in app |
| Queue stuck or failed jobs | A queue's oldest job waits over 15 min, or jobs failed in the last 24 h | `settings.manage` | in app + mail |
| Scheduler not running | No heartbeat for 10 min | `settings.manage` | in app + mail |
| Import token expiring | A source's newest import token expires within 30 days | `sources.manage` | in app + mail |

Super admins receive everything. Service users and deactivated people receive nothing. Each
person chooses Off / In app / In app and by email per condition under **Account →
Notifications**. Mail is written in the person's language.

Notifications are sent **synchronously** from the scheduled command, never through the
queue, so a stuck queue can still report itself. A failed mail is logged (without its
content) and the in-app notification is kept. If the scheduler itself stops, the health
endpoint runs the check when it is polled (at most every 5 minutes).

Thresholds are in `config/operations.php` (`OPERATIONS_*` env values).

## Health endpoint

`GET /health` with `Authorization: Bearer <HEALTH_CHECK_TOKEN>`, for an uptime monitor.

- No token configured: 404. Wrong or missing token: 401. Not throttled (the limiter needs
  the cache, which the report must be able to show as down).
- 200 with `status: ok` or `warn`, 503 with `status: fail`.
- Checks: database, cache, scheduler heartbeat, each queue (pending, oldest wait, worker
  heartbeat), failed jobs in 24 h (warn only), and the e-conomic connection
  (`connected`, `invalid`, `revoked` or `not_configured`; never calls e-conomic).
- The response has no secrets, agreement numbers or error texts.

Generate the token with `php -r 'echo bin2hex(random_bytes(32));'` and keep it only in the
server's environment and the monitor.

## Error monitoring (Sentry)

`sentry/sentry-laravel`, active only when `SENTRY_LARAVEL_DSN` is set.

- `environment` = `SENTRY_ENVIRONMENT`, else `APP_ENV`.
- `release` = `SENTRY_RELEASE` (set it at deploy time), else the commit read from `.git`.
- Traces: `SENTRY_TRACES_SAMPLE_RATE`, 0.1 in production by default. `/up` and `/health`
  are not traced.
- Logs: warnings and errors go to Sentry Logs when `sentry_logs` is in `LOG_STACK`.
- Nothing personal is collected: `send_default_pii` is off, and `data_collection` turns off
  user details, cookies, request and response bodies, query values and call arguments.
- `App\Support\Monitoring\SentryScrubber` cleans every event, transaction, breadcrumb and
  log before it leaves: it drops the Authorization, Cookie and CSRF headers, replaces
  sensitive keys (token, password, secret, grant, passenger, booker, chauffeur, phone,
  email, payload …) with `[scrubbed]`, and masks bearer tokens, emails, phone numbers and
  SQL values inside messages.

Horizon (`/horizon`) stays open to super admins only. Laravel Pulse is not installed.

## Logs

- `LOG_STACK=daily,sentry_logs`: one file a day in `storage/logs`, kept
  `LOG_DAILY_DAYS` days (**14**).
- Every channel runs through the same scrubber as Sentry
  (`App\Support\Monitoring\ScrubLogRecords`): context keys holding tokens, payloads or
  personal data are replaced, and exceptions are logged with their class, scrubbed message,
  place and a trace without arguments (a query exception keeps its SQL with `?`).
- The app's own log calls write ids and counts, never payloads or names.

## Data retention

Settings → **Data retention** (`settings.manage`; audited). The defaults follow the
proposal in `docs/client-questions.md` (A4) and still need the accountant's confirmation.

| What | Default | How |
|---|---|---|
| API logs (`api_logs`) | 180 days | `retention:prune` |
| Failed background jobs (`failed_jobs`) | 30 days | `retention:prune` |
| In-app notifications | 90 days | `retention:prune` |
| Personal data in imported records | redacted after 24 months, **off** | `retention:redact` |
| Log files | 14 days | `LOG_DAILY_DAYS`, by the daily log channel |
| Backups | see Backups | `backup:clean` |

**Redaction** replaces the names, phones and emails of passengers, bookers and chauffeurs
with `[redacted]` in `raw_records.payload` and `billable_items.payload` (by the source's
transformer: `RedactsPersonalData`), and `billable_items.chauffeur_name`. Rows are chosen
by `raw_records.received_at` and `billable_items.service_started_at`, done in batches of
500, marked `redacted_at`, logged and audited. Amounts, refs, routes, partner and client
data stay. `payload_hash` keeps the original's hash, so a later re-send of the same record
is still recognised. It can't be undone; switching it on asks for the password.

Both commands take `--dry-run` (counts only); `retention:redact --dry-run --months=N`
previews another period. Results show on the dashboard.

**Never deleted by the app:** invoices, invoice lines, hires (`billable_items`), customer
mappings, merchant charge decisions and the activity log (`activitylog:clean` is not
scheduled). They are accounting records (5 years from the end of the financial year).

## Backups

`spatie/laravel-backup`, configured but **not yet pointed at a provider**: that is decided
before go-live.

- **Contents:** a MySQL dump (`--single-transaction`, no table locks) and `storage/app`.
  The code is in git.
- **Destination:** the filesystem disks in `BACKUP_DISKS` (comma-separated; default
  `backups`). The `backups` disk (`config/filesystems.php`) is set by env:
  - `BACKUP_DISK_DRIVER=s3` with `BACKUP_S3_KEY`, `BACKUP_S3_SECRET`, `BACKUP_S3_REGION`,
    `BACKUP_S3_BUCKET`, `BACKUP_S3_ENDPOINT` (and `BACKUP_S3_PATH_STYLE`) for any
    S3-compatible store, or
  - `BACKUP_DISK_DRIVER=local` with `BACKUP_DISK_ROOT` on another volume.
  The default (local, `storage/app/backups`) keeps them on the same server and is not a
  real backup.
- **Encryption:** AES-256 with `BACKUP_ARCHIVE_PASSWORD`. Keep the password outside the
  server too: without it the backups can't be opened.
- **Kept:** every backup for 7 days, then one a day for 30 days, one a week for 12 weeks,
  one a month for 12 months and one a year for 5 years; the oldest go first above
  `BACKUP_MAX_STORAGE_MB`.
- **Monitor:** `backup:monitor` mails `BACKUP_NOTIFICATION_EMAIL` when the newest backup
  is older than a day or the storage limit is passed. Failures are mailed too; successes
  only show on the dashboard.
- **Schedule:** only with `BACKUP_ENABLED=true` (off on developer machines and in CI).
- **Restore test:** before go-live and then every quarter, restore a backup into a scratch
  database and open the app against it.

## Environment

See `.env.example` for every value. Production needs at least:
`HEALTH_CHECK_TOKEN`, `SENTRY_LARAVEL_DSN`, `SENTRY_RELEASE`, `LOG_STACK=daily,sentry_logs`,
`LOG_DAILY_DAYS=14`, a real `MAIL_MAILER`, and the `BACKUP_*` values once the provider is
chosen. Locally, `MAIL_MAILER=log` writes alert mails to the log.
