# e-conomic API findings

- **Test company:** a separate e-conomic company used for all development and testing, never the real books. It has products 1002, 1008 and 1007, customer 111 "Adhoc Clients", payment terms 1 "Netto 8 dage", VAT zone 2 "EU", and invoice layout **21** (19 doesn't exist there). The real company's numbers may differ: they're chosen in Settings.
- **Create customer without a number:** omit `customerNumber` and e-conomic assigns the next free number (it gave 112 after 111). Sending `null` is rejected (400 "Expected Integer but got Null"). The UI offers "type a number" or "let e-conomic assign".
- **Find customer by email:** `GET /customers?filter=email$eq:<email>` returns only matching customers. Used for auto-linking.
- **Draft invoice:** `POST /invoices/drafts` works with customer, recipient (name + vatZone), paymentTerms, layout, `references.other` and lines (product, description, quantity, unitNetPrice). e-conomic calculates the due date and totals; VAT zone EU gives 0 VAT. Drafts have a PDF link (`/invoices/drafts/{n}/pdf`), used for the invoice preview.
- **Find draft by our reference:** `GET /invoices/drafts?filter=references.other$eq:H1699` returns only matching drafts (an unknown reference returns an empty collection). Used to avoid duplicate drafts after a timeout: the app writes the hire ref to `references.other`.
- **Invoice filters (checked 2026-12-15 on the test company, read-only GETs):**
  - `/invoices/booked` and `/invoices/drafts` accept `references.other$eq`, `notes.heading$like`, `notes.textLine1$like` and `date$gte`.
  - `lines.description$like` is refused on both: 400 "Could not parse query string filter". Line text can't be searched remotely.
  - Invoice lists carry no `lines`; only an invoice's own GET (`/invoices/drafts/{n}`, `/invoices/booked/{n}`) returns them, each with `description`.
  - Lists report `pagination.results` (the total) and allow up to 1000 per page (`maxPageSizeAllowed`).
  - The test company has no booked invoices, so booked results were empty; the filters parsed without error.
  - Consequence: hand-made invoices put the hire ref in a line description, so the duplicate check keeps its own index of invoice texts (`economic_invoice_texts`): each invoice is fetched once with its lines and searched locally.
- **Customers by email:** the `email$eq` filter can return several customers (staff may reuse an email), so the lookup takes all of them, not only the first.
- **Amounts** are JSON numbers with 2 decimals; product numbers are strings; customer numbers are integers.
- **Security:** API tokens must never be pasted into chats, logs or files. Tokens shared by mistake on 2026-12-12 were to be replaced.
