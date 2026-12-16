# CDS Data Findings

_2026-12-10 · From live CDS data pulled through the CDS MCP connector (about 65 completed hires, 26 Oct – 9 Dec 2026). Sample files: `tests/Fixtures/cds/` (records.json, addresses.json)._

## 1. Where each piece of data comes from

No single CDS call gives everything. One hire needs three sources:

| Need | CDS tool | Notes |
|---|---|---|
| Which hires are complete in the window | `search_hires` (date range ≤ 31 days) | Has `status`. No prices. |
| Prices | `get_report_table` table `Hire` | Has every price field. **No status**, and it also returns **future** hires (the date filter is only a lower bound). |
| Full details: stops, booker, passengers, payment method, client refs | `get_hire` (one call per hire) | No prices. |
| Client contact details | `find_client` | Code, name, email, phone, status. No address and no VAT number. |

**Task flow:** one `search_hires` for the window → keep statuses in `importable_statuses` → drop refs we already have → one `get_report_table(Hire)` for the window (page size 500), matched on `hireNo` → `get_hire` for each new hire → `find_client` once for each client code the app has no email for (`clients_with_email` in the sync state), adding only `email` and `phone` to `raw.client` → send the raw records.

## 2. Confirmed by the data
- **`fullRevenueIncTax` is the right amount.** It equals fixed/time/distance/waiting revenue + expenses + parking + gratuity − discount + tax. Example: H1727 = 600 (time) + 300 (expenses) = 900.
- **`taxValue` is 0 on every hire seen**, which fits the VAT-exempt invoices.
- **Addresses nearly always end with a country name**, then the postcode: `…, Kastrup, Denmark, 2770`. Local spellings appear (`Danmark`, `Norge`).
- **The ad hoc client** is `client_code = "ADHOC"`.
- **Most clients are foreign B2B companies**, and much of the work is outside Denmark. International (1002) will be the most common product.

## 3. Findings and how they're handled

| # | Finding | Handling (decided) |
|---|---|---|
| F1 | **All prices can be null on a completed hire** (H1720). | `amount_invalid` blocker. |
| F2 | **No currency field** anywhere in CDS. | Source setting `default_currency = EUR`. |
| F3 | **Local times with Windows zone names** (`Romance Standard Time`, `FLE Standard Time`, `W. Europe Standard Time`, `GMT Standard Time`, `Arab Standard Time`…). | `CdsTransformer` maps Windows → IANA (CLDR) and stores UTC. Unknown zone → rejected. |
| F4 | **Hires have stops**; some addresses are `"As directed"` or `"TbC"`. | Scope checks pickup, all stops and drop-off; placeholders are ignored. |
| F5 | **Some addresses contain operator notes and no country** ("Zurich Airport, ZRH- …; Buffer time…"). | Alias list with foreign cities/airports; fallback to the CDS `city` → country table (48 cities). |
| F6 | **4-digit numbers aren't Danish by themselves** (1134 Budapest, 2060/2061 Norway). | A postcode counts only together with a matching Danish town. |
| F7 | **CDS "complete" includes** `Hire Complete`, `Client dropped`, `Cancelled`, `Cancelled - Chargeable`, `No Show`. | Import only `Hire Complete` now; per-source `importable_statuses` setting allows more later. |
| F8 | **Some hires are completed days after pickup** (H1727 still "Not Started" 3 days later). | 14-day window. |
| F9 | **Payment method `Account` / `Card`** on every hire. | Not used: no payments go through CDS. Merchant charge stays a manual decision. |
| F10 | **CDS invoice fields** `invoiceID`, `readyToInvoiceFlag` (always null/false so far). | Kept in the raw data. Optional filter later. |
| F11 | **A test client**: "TEST TESTESEN". | Excluded at setup. |
| F12 | **Partners can also be clients.** | No change: the client is always `client_code` on the hire. |
| F13 | **Client refs** (`client_refs`, e.g. "DL16691 (6+3 hours)") on some hires. | Stored in `billable_items.client_reference`. Whether it goes on the invoice is open. |
| F14 | **Personal data** (passenger names, mobiles, booker emails) in `get_hire`. | Only in the raw payload; redacted after the retention period; fixtures use placeholders. |

## 4. Client answers (2026-12-10)
1. Currency: **EUR** for all CDS hires.
2. Payment method "Card": **not used** for the merchant charge.
3. Other statuses: **only `Hire Complete` for now**, configurable later.
4. Client reference on the invoice: **open**, to discuss with the client.
5. Window: **14 days** accepted.
