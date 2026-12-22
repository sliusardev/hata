# Exports

A list as a file: what the screen shows, in its tab, filters, search and order, or the ticked rows alone. Decision 133. Code:
`src/Exports`, `Hata\Actions\ExportAction`, `ExportBulkAction`.

## Switching it on

A resource (a content type too) names its exporter:

```php
class OrderResource extends Resource
{
    protected static ?string $exporter = OrderExporter::class;
}

final class OrderExporter extends Exporter
{
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('number'),
            ExportColumn::make('customer.name')->label('Customer'),
            ExportColumn::make('status')->formatStateUsing(fn (OrderStatus $state): string => $state->label()),
            ExportColumn::make('total')->state(fn (Order $record): float => $record->total()),
            ExportColumn::make('created_at'),
            ExportColumn::make('comment')->enabledByDefault(false),
        ];
    }
}
```

That adds the built-in actions `export` in the list's title row and in the selection bar, and the permission `<key>.export`:
run `php artisan hata:permissions-sync` and give it to roles. It is apart from `view`, since a file leaves the site. Its label is
"Export" until the site writes one in `hata_permissions.php`. A site's subclass of a core resource (`UserResource`) gets it the same way. A read-only resource may have an export. Without an exporter nothing
changes and nothing is asked. A group of resources (`ResourceGroup`) and a relation manager's list have no export.

The actions are changed as any built-in: `getHeaderActions('index')` and `bulkActions()` with
`'export' => fn (ExportAction $action) => $action->queued()`, or `'export' => false`.

| `ExportAction`, `ExportBulkAction` | |
|---|---|
| `queued()` | a job writes the file and the bell brings a Download button |
| `formats([ExportFormat::Csv])` | the formats offered, the first one chosen; by default XLSX, CSV for Excel, CSV for other programs |
| `columnMapping(false)` | no choice of columns: all of them |

| `ExportColumn` | |
|---|---|
| `make('maker.name')` | the attribute, or a relation's through a dot (one query per chunk of rows) |
| `label()` | the heading; else the resource's `fields.<name>` line, as in the list (`maker.name` is headed by `fields.maker`), else the name in words; `label($text, translate: false)` prints a text from data as it is |
| `state(fn (Order $record) => …)` | the value itself. Load what it reads in `modifyQuery()`, or each row costs a query |
| `formatStateUsing(fn ($state, $record) => …)` | changes the value; not called for null |
| `enabledByDefault(false)` | not ticked when the dialog opens |
| `columnsUsing(fn (Builder $query) => [...])` | several columns known only from the records, in place of this one |

A narrower list belongs in the resource's `getEloquentQuery()`: what a site's own list page adds in `recordQuery()` the export does not see.

`Exporter::modifyQuery($query)` narrows the list's query or loads relations; `getFileName($resource)` names the file.

## The file

- **CSV for Excel** is UTF-8 with a byte order mark and `;` between values, which Excel opens by a double click where its list
  separator is a semicolon; **for other programs**, commas and no mark.
- An XLSX has a bold heading and columns 20 characters wide, so a date is not shown as `#####`.
- Dates are in the site's timezone (`Y-m-d H:i`; real dates in XLSX); an attribute with a `date` cast is a day, never shifted
  (`state()` that returns one formats it itself). Decimals are numbers, with a comma in CSV for Excel. Yes and no in words, a list of values as "a, b", an enum as its
  value. A whole number of 16 digits or more is text in XLSX: a spreadsheet would round it.
- **Formulas:** a text starting with `=`, `+`, `-`, `@`, a tab or a carriage return stays text: a text cell in XLSX, an apostrophe
  before it in CSV, inside a text too after a separator or a line break (the file may be opened with the other separator). Phones and numbers (`+380 44 123-45-67`, `-5`) stay as they are.

## How it runs

The action keeps an `ExportRequest` (the panel, the resource, the user, the list's state, the columns, the format, the ticked keys)
on the server.

- **At once** (the default): in the cache for 5 minutes under a random token, and the browser goes to the signed address
  `/exports/{token}` (`exports.show`). A CSV is written as it downloads; an XLSX through a temporary file.
- **`queued()`**: the job `Hata\Jobs\ExportRecords` runs as the user, in their language, writes to `hata-exports/<ulid>` on
  `hata.exports.disk` and notifies them, of a failure too. The link (`exports.file`) is signed and opens for that user alone. Files
  are deleted after `hata.exports.keep_days` by `hata:exports-prune`, daily. The job is stopped 10 seconds before the connection's
  `retry_after` (90 on a stock site), or a second worker would take it and report a failure: for longer exports raise it, or name a
  connection of their own in `hata.exports.connection`.

`Exports::authorize()` asks everything again in both: the user, the panel, the resource in it, the list's permission and `export`;
a queued file asks again at each download. The panel's `authMiddleware()` runs on both addresses, and `verified`.
The rows come from `ResourceListQuery`, which shares the list page's own code (`QueriesResourceList`), so a filter, a scope or a tab
narrows the file as it does the screen. The list is fixed by its keys at the start: a record added stays
out, one that leaves the tab meanwhile (a message read) stays in, one deleted for good is left out. Every export is logged, at its start
(a download broken off has given rows away too) and at its end: the user, the list, the format, the number of rows, never the data.
Files are built in `storage/framework/hata-exports` and deleted; the prune clears what a killed process left there.

**Cost:** nothing on a list, but the button. An export reads the keys, then chunks of 500 records, one query per relation each: 100,000 rows took 6
to 8 seconds and about 5 MB over the request's own memory (the keys and a chunk).

## Form messages

`Hata\Inbox\MessageExporter`, permission `form-messages.export`. When the exported messages are of one form, each of its fields has a
column (the names are gathered from the messages first; past 100 the rest share the column "Other fields"); of several forms, one
column holds all the fields as text. Spam is exported from its own tab only.

## Config

`hata.exports`: `disk` (`local`; keep it private), `connection` and `queue` (null: the default ones), `keep_days` (7).

## Tests

`tests/Feature/Exports/ExportTest.php`.
