# Roadmap

What is built next, in this order (owner, 2026-12-22). Each item has a design of its own, written before the code. This
file and the designs are **living**: see "How the documents are kept".

| # | What | Release | Status | Design |
|---|---|---|---|---|
| 1 | Plugins: a package connects to a panel in one line | v0.34.0 | released | [plugins](superpowers/specs/2026-12-22-plugins-design.md) |
| 2 | Features: parts of the site switched on and off | v0.35.0 | released | [features](superpowers/specs/2026-12-22-features-design.md) |
| 3 | Redirects: old address → new one, in the admin | v0.36.0 | released | [redirects](superpowers/specs/2026-12-22-redirects-design.md) |
| 4 | Analytics and cookie consent | v0.37.0 | released | [analytics](superpowers/specs/2026-12-22-analytics-consent-design.md) |
| 5 | Structured data for search engines, global fields | v0.38.0 | released | [structured data](superpowers/specs/2026-12-22-structured-data-design.md) |
| 6 | Export of lists to CSV and XLSX | v0.39.0 | released | [export](superpowers/specs/2026-12-22-export-design.md) |
| 7 | Sign-in pages a site can make its own: layouts, a picture, a theme's frame | v0.40.0 | released | [sign-in pages](superpowers/specs/2026-12-23-auth-pages-design.md) |
| 8 | Rows shared by the translations: `Repeater::relationship()->sharedByTranslations()`; `unique()` in a relationship's rows | v0.41.0 | released | spec [resources](specs/resources.md), "Rows shared by the translations" |
| 9 | What the shop's catalogue needs: a list ordered by drag, a package's own public views, the trail of a flat address, `minItems()` on rows | v0.42.0 | released | spec [resources](specs/resources.md), "Order by hand" |
| 10 | What a shop's theme needs: a list's public name, menu items and links to a resource's list, a content record's fields ready to print | v0.43.0 | released | spec [themes](specs/themes.md), [blocks](specs/blocks.md) |
| 11 | Message templates: what the site writes to its team and its customers, with ready email layouts a site may add to; channels for everyone, not forms alone | v0.44.0 | done | [message templates](superpowers/specs/2026-12-24-message-templates-design.md) |
| 12 | What the shop's messages needed: a notice before a message's subject, "Send again" on a read-only record | v0.45.0 | done | [outbox](specs/outbox.md) |
| 13 | Security: limits of sign-up, confirmed emails, a pause for the mail, blocked addresses | v0.47.0 | done | [security](superpowers/specs/2026-12-28-security-design.md), spec [security](specs/security.md) |
| 14 | Security: Turnstile on the sign-in pages and public forms | v0.48.0 | done | [security](superpowers/specs/2026-12-28-security-design.md), spec [security](specs/security.md) |
| 15 | Messages of public forms tied to the record they are about | v0.49.0 | done | spec [inbox](specs/inbox.md), "A message about a record" |
| 16 | What a customers' area needs: anyone may confirm their email, a user without a panel lands where the site says, sign-in pages in the site's languages | v0.50.0 | done | hata-shop's design of 2026-12-28, spec [languages](specs/languages.md), "Service pages" |
| 17 | What the shop's filters need: the records of a record's page narrowed by the address, `Resource::filterPublicRecords()`; the field `Hidden`; own kinds of fields in a relation's rows; a Save that asks only when its closure says so; `ContainsTerm::orderFirst()` | v0.51.0 | done | hata-shop's design of 2026-12-28, spec [resources](specs/resources.md) |
| 18 | Online payments: any record or a payment made by hand, monobank, a test service, any other service as one class. Then WayForPay and LiqPay (v0.53.0), Stripe, PayPal and Paddle (v0.54.0), then the shop's checkout | v0.52.0 | in progress | [payments](superpowers/specs/2026-12-29-payments-design.md), spec [payments](specs/payments.md) |

After items 1 and 2 the shop (a separate package, `hata-shop`) may begin; items 3 to 5 are needed before the first real site
opens, item 6 when there are orders to export. Item 7 (owner, 2026-12-23) comes before the shop. Item 8 is what the shop's variants need (Part 0 of its design).

**Not planned now**, each may come later without breaking anything: a date-time field and a multiple `Select` (when
something needs them), SMS as a channel (with the shop), Viber and WhatsApp (only when a client asks), a load test of the
forms.

## How the documents are kept

- **Before the code**, a design says what and why. Its status line is `designed`, `in progress` or `released in vX`.
- **While building**, whatever turns out differently is written into the design's "Changes" at once, with the date and
  the reason, in the same commit as the code. A question answered moves from "Open questions" to "Changes".
- **What was built** is described in `docs/specs/<section>.md`, in the same commit as the code, and in the site's guide under
  `website/`. From then on the spec is the truth and the design is history.
- A decision that binds later work gets a number in [decisions](decisions.md) and a line in `CLAUDE.md`.
- This table's status changes with the release.
