# CDS sample data (test fixtures)

Captured from the live CDS system on 2026-12-10 through the CDS MCP connector.

- `records.json`: 5 real hires, each combining the CDS **hire details** (`get_hire`) and its **Hire report row** (`get_report_table`, which holds the prices). Each has a `_case` note saying what the app should do with it.
- `addresses.json`: 37 real addresses with the expected country, including deliberate traps, for testing `CountryResolver`.

Personal data (passenger, booker and chauffeur names, phones and emails) has been replaced with placeholders. Client, partner, address and price data is real.

Use them for:
- Pest tests of `CdsTransformer`, `CountryResolver`, the blocker rules and the invoice builder.
- `php artisan ingest:replay tests/Fixtures/cds/records.json` during local development.

Don't add unredacted personal data to this folder; it's committed to git.
