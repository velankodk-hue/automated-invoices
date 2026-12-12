# e-conomic fixtures

Real responses from the **test company** (agreement 2477189), never the real books.

- From `docs/economic-samples/economic.postman_collection.json` (2026-12-12): `customer-created.json`, `customers-by-email.json`, `draft-created.json`, `draft-create-request.json` (layout 19 → 21, the test company's layout), `drafts-by-reference.json`, `product-created.json`.
- Captured with `php artisan economic:ping` / the client on 2026-12-12, read back from `api_logs` (so key order follows MySQL's JSON column and whole amounts lost their `.00`): `self.json`, `layouts.json`, `payment-terms.json`, `vat-zones.json`, `products.json`, `currencies.json`, `customer-groups.json`, `draft.json`, `drafts-empty.json`, `customer-not-found.json` (404), `error-schema-validation.json` (400, `errors` as a list of strings), `error-validation.json` (400, `errors` per property).

Anonymised: the names, emails, phone and address in `self.json`, and the customer email in `customers-by-email.json`. No tokens: `application.appPublicToken` was already redacted by the API logger.
