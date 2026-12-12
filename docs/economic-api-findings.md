# e-conomic API findings

- **Test company:** a separate e-conomic company used for all development and testing, never the real books. It has products 1002, 1008 and 1007, customer 111 "Adhoc Clients", payment terms 1 "Netto 8 dage", VAT zone 2 "EU", and invoice layout **21** (19 doesn't exist there). The real company's numbers may differ: they're chosen in Settings.
- **Create customer without a number:** omit `customerNumber` and e-conomic assigns the next free number (it gave 112 after 111). Sending `null` is rejected (400 "Expected Integer but got Null"). The UI offers "type a number" or "let e-conomic assign".
- **Find customer by email:** `GET /customers?filter=email$eq:<email>` returns only matching customers. Used for auto-linking.
- **Draft invoice:** `POST /invoices/drafts` works with customer, recipient (name + vatZone), paymentTerms, layout, `references.other` and lines (product, description, quantity, unitNetPrice). e-conomic calculates the due date and totals; VAT zone EU gives 0 VAT. Drafts have a PDF link (`/invoices/drafts/{n}/pdf`), used for the invoice preview.
- **Find draft by our reference:** `GET /invoices/drafts?filter=references.other$eq:H1699` returns only matching drafts (an unknown reference returns an empty collection). Used to avoid duplicate drafts after a timeout: the app writes the hire ref to `references.other`.
- **Amounts** are JSON numbers with 2 decimals; product numbers are strings; customer numbers are integers.
- **Security:** API tokens must never be pasted into chats, logs or files. Tokens shared by mistake on 2026-12-12 were to be replaced.
