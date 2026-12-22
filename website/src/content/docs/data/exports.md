---
title: Exports to Excel
description: Give a list an Export button that writes XLSX or CSV.
---

An export writes what the list shows: the open tab, the filters, the search and the order. With rows ticked, only those.

**Form messages** have it already. Run `php artisan hata:permissions-sync` and give a role the permission to export messages.

## Your own list

Write an exporter, for example `app/Hata/Exports/EquipmentExporter.php`:

```php
use Hata\Exports\ExportColumn;
use Hata\Exports\Exporter;

final class EquipmentExporter extends Exporter
{
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name')->label('Name'),
            ExportColumn::make('category.name')->label('Category'),
            ExportColumn::make('price')->label('Price'),
            ExportColumn::make('created_at')->label('Added')->enabledByDefault(false),
        ];
    }
}
```

Name it in the resource:

```php
protected static ?string $exporter = EquipmentExporter::class;
```

Then run `php artisan hata:permissions-sync` and give roles the new permission `equipment.export`.

A column without `label()` is headed as in the list, from `fields.<name>` in `lang/<locale>/hata_resources.php`.

`state()` computes a value, `formatStateUsing()` changes it:

```php
ExportColumn::make('total')->state(fn (Order $record) => $record->total()),
ExportColumn::make('status')->formatStateUsing(fn (OrderStatus $state) => $state->label()),
```

## Long lists

A hundred thousand rows download in seconds. For a list whose columns take long to compute, let a job write the file; the bell brings
the link:

```php
use Hata\Actions\ExportAction;

public function getHeaderActions(string $page): array
{
    return $page === 'index' ? ['export' => fn (ExportAction $action) => $action->queued()] : [];
}
```

This needs a queue worker and the panel's notifications. An export that takes over 80 seconds needs a greater
`retry_after` on its queue connection (`config/queue.php`). Files are deleted after seven days (`hata.exports.keep_days`).

## Which format

- **Excel (XLSX)** is right for most people.
- **CSV for Excel** opens by a double click where Excel separates lists by semicolons, as in most of Europe.
- **CSV for other programs** uses commas.

A text that looks like a formula is written as text, so a message from a stranger does not run when the file is opened.

Every export is written to the site's log: who, which list, how many rows. The data itself is not.

All options: [Exports, reference](/hata/reference/exports/).
