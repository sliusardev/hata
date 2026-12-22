# Export of lists to CSV and XLSX

Date: 2026-12-22. Target: v0.39.0, with the shop's orders. Status: **in progress**. Roadmap item 6.

The design was approved by the owner on 2026-12-18 and put off: [actions](2026-12-18-actions-design.md), "Part 5" and "Streamed
export". It stands. This document repeats its outline, and adds what the forms and the shop have taught since. Where the two
differ, this one wins.

## Intent

Whoever works with messages or orders wants them in Excel: for accounting, for a mailing, to count.

**Goals**
- "Export" over a list gives a file of exactly what the list shows: its tab, filters, search and order; or only the ticked rows.
- The file opens in Excel with Cyrillic intact, by a double click.
- A long list neither fills the memory nor hangs the page.

**Non-goals:** import (another task); scheduled exports; a history of exports.

**Anti-goals:** exporting a record the user cannot see in the list; a personal-data export anybody with "view" can make unnoticed.

## Outline (approved 2026-12-18)

- `ExportAction` and `ExportBulkAction` with an `Exporter` class and `ExportColumn`s (Filament's names), off until a resource switches
  it on.
- The dialog offers the format (XLSX, CSV) and the columns.
- **Streamed** by default: the action stores a description of the export for 5 minutes under a random token and sends the browser to a
  signed address, where the same query is built again and streamed row by row.
- `->queued()`: a job writes the file and the bell brings a Download button; files are pruned after 7 days.
- The list's query moves out of the Livewire pages into a class that the page, the address and the job share. **This is the main
  piece of work and the main risk.**
- `openspout/openspout` for writing.

## Added now

- **CSV for Excel:** UTF-8 with a byte order mark and `;` between values, which is what Excel expects in Ukrainian settings. The dialog
  offers "for other programs" with a comma.
- **Formulas:** a value starting with `=`, `+`, `-` or `@` may run as a formula when opened, and a message comes from a stranger.
  Such a value gets a leading apostrophe in CSV; in XLSX it is written as text. **Phones (`+380…`) and numbers are recognised and left
  as they are.**
- **Permission:** `<key>.export`, separate from `view`, registered only for resources with an export. Who exported what and when goes to
  the log (the list and the number of rows, never the data).
- **Form messages** have no fixed columns: the exporter first gathers the names of the fields in the chosen messages, then writes.
  Exported per form; without a form chosen there are the common columns and the fields as one text. Spam is left out unless its tab is open.
- **Orders** (in the shop): a row per order, or a row per item; the shop's own exporter.

## Cost per request

A list with the action: nothing. An export: chunks of 500, one row in memory at a time.

## Tasks

1. The list's query as a class of its own, with no change in behaviour: the existing suites prove it.
2. `Exporter`, columns, the streamed address, CSV and XLSX.
3. The queued way, the notification, pruning.
4. Messages, permissions, the spec (`docs/specs/admin-extensions.md`, `inbox.md`), the guide, the decision.

## Done when

- 100,000 rows are streamed with memory that does not grow with their number.
- Someone else's signed address gives 403; filters and tabs give the same rows in the file as on the screen.
- A file with Cyrillic, quotes, line breaks and `=1+1` opens correctly in Excel, LibreOffice and Google Sheets (by hand).

## Open questions

- Is XLSX needed at once, or is CSV enough? XLSX costs a dependency. Call: both, as approved.

## Changes

- 2026-12-22: written, on the design of 2026-12-18.
- 2026-12-23: task 1 done another way: the list's query is not a class the page calls, but the page's own code in traits without
  Livewire (`QueriesList`, `KnowsListTabs`, `QueriesResourceList`), which the page and `Hata\Support\Resources\ResourceListQuery` share.
  One code for the screen and the file, and nothing rewritten: the existing suites pass unchanged.
- 2026-12-23: a resource names its exporter in `$exporter`, which adds both actions and the permission, instead of listing the action by
  hand: the permission must be known before any list is drawn.
- 2026-12-23: `lazyById` would lose the list's order, and pages by offset drop rows when others leave the list (found by the review), so
  the keys are read first, in order, and the records by chunks of them.
- 2026-12-23: messages get a column per field when all of them are of one form, whether by the filter, the search or the ticks.
- 2026-12-23: **relation managers' lists have no export yet**: whose permission it is (the parent's or the related resource's) is not
  settled, and nothing needs it. Opening the related resource's own list and filtering it gives the same file.
- 2026-12-23: measured on SQLite: 100,000 rows, CSV 6.5 s, XLSX 8.2 s, 4.8 MB over the request's memory in both (with the keys read first).
- 2026-12-23: after the review: exports are logged at the start too, days are not shifted by the timezone, a queued file asks for the
  permission at each download, formulas are caught after separators inside a text, and the job ends before `retry_after`.
