# Design direction: "Fjord" (approved 2026-12-10)

Our own identity, not a copy of e-conomic. Reference canvas (two screens: Hires list, H1723 detail sheet):
https://claude.ai/artifact/QX1MrCKAjbhMzmyrprb8kS

The exact markup of both screens is in `docs/design/reference/` (`hires-list.dc.html`, `hire-sheet.dc.html`). Read them for spacing, sizes and structure, and rebuild them with Blade components and Tailwind tokens. Don't copy the files into the app: they use a design-canvas format, not Blade.

## Principles
- **Calm work surface, one accent.** White content on a light grey ground; colour is used only to mean something.
- **Colour = meaning:** teal = done / primary action, amber = needs a person, red = failed or wrong, blue = queued / in progress, grey = neutral. Colours also differ in lightness, so they work for colour-blind staff.
- **Blockers are a to-do list:** the default Hires view is "Needs attention", with summary cards that say what one fix unblocks.
- **Show the outcome:** every hire shows the invoice preview exactly as it will reach e-conomic.
- Desktop-first (1280–1440 px), usable down to 1024 px; tables scroll horizontally inside their box.

## Tokens

| Token | Value | Use |
|---|---|---|
| `ink` | `#0C1F24` | Sidebar background, selected filter pill |
| `ink-raised` | `#17363C` | Active sidebar item |
| `ink-line` | `#1E3B41` | Dividers inside the sidebar |
| `ink-text` | `#C9D6D8` | Sidebar text |
| `ink-text-muted` | `#8FA5A9` | Secondary sidebar text |
| `ground` | `#F4F5F7` | Page background |
| `surface` | `#FFFFFF` | Cards, tables, sheet |
| `surface-muted` | `#F9FAFB` | Table header, invoice preview panel |
| `row-hover` | `#F6FAF9` | Table row hover |
| `border` | `#EAECF0` | Hairlines, card borders |
| `border-strong` | `#D0D5DD` | Inputs, secondary buttons |
| `text` | `#101828` | Body text |
| `text-secondary` | `#344054` | Table cells |
| `text-muted` | `#5B6474` | Labels, hints |
| `accent` | `#0F766E` | Primary buttons, links, active tab underline, focus ring |
| `accent-hover` | `#115E59` | Hover |
| `done-bg` / `done-text` | `#E6F4F1` / `#0B5E57` | "Draft created", DK chip |
| `attention-bg` / `attention-text` | `#FEF0C7` / `#93370D` | Blocker pills |
| `attention-panel` / `attention-border` / `attention-title` | `#FFFAEB` / `#FEDF89` / `#7A2E0E` | Blocker banner |
| `attention-badge` / `attention-badge-text` | `#F59E0B` / `#1F1300` | Count badges |
| `danger` / `danger-border` | `#B42318` / `#F04438` | Failed, blocking field |
| `queued-bg` / `queued-text` | `#E8EEFB` / `#2547A0` | "Queued" |
| `neutral-bg` / `neutral-text` | `#EEF0F4` / `#344054` | Intl chip, neutral pills |
| `scrim` | `#3A474D` | Behind the bottom sheet |

**Added in phase 1 (approved 2026-12-10):** `danger-bg` `#FEF3F2` (failed pills, danger alerts and toasts), `attention-icon` `#B54708` (blocker-banner icon, as in the reference) and `ink-avatar` `#2C4A50` (user avatar, as in the reference). Info alerts reuse the `queued` tokens. Tokens live in `resources/css/app.css`; Tailwind's default palette is switched off.

**Type:** Inter 400/500/600 (body 14px, small 12–13px); Space Grotesk 500/600 for page titles (28px), the sheet title (26px), card numbers (24px) and section headings. Table headers: 12px, uppercase, 0.04em letter-spacing, `text-muted`.

**Radius:** 6px chips and pills, 8px buttons and inputs, 12px cards and tables, 16px top corners of the bottom sheet, 17px filter pills.

**Sizes:** buttons and inputs 40px high; filter pills 34px; sidebar 232px; content padding 28px × 36px; card padding 14–18px; table cell padding 12px × 14px.

**Shadow:** only the bottom sheet: `0 -12px 40px rgba(12,31,36,.25)`.

## Screens
- **Hires list:** sidebar → header (title, description, search ⌘K, "Re-check all", primary "Record payment link") → status filter pills (All, Needs attention [default], Queued, Draft created, Failed, Excluded) → blocker cards (Client not linked, Payment link?, Amount missing, Country unresolved) → table (select, Hire, Client, Pickup, Route with "· N stops", Scope chip, Amount right-aligned in tabular numbers, Status pill) → footnote with the last import.
- **Detail sheet:** scrim over the page; white sheet with a drag handle → header (hire ref, status pill with blocker count, client · service · local time and city, amount, Exclude, Close) → amber blocker banner(s) with actions → tabs (Overview, Client, Chauffeur & partner, Pricing, History) → Overview: route with a country chip per stop and the resulting product; key facts in a 2-column grid, blocking field outlined in `danger`; invoice preview panel with the e-conomic line(s), total, currency, terms and VAT.
