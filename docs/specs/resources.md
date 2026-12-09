# Resources

> The admin address is `config('hata.panel.path')` (env `HATA_PANEL_PATH`, default `admin`); `/admin` in this spec stands for it. Route names stay `admin.*`.

A **resource** puts one of the site's own Eloquent models into Hata's admin: a list, a create and an edit form, a menu
item and four permissions. The table, the migration and the relations are the site's. Hata draws what the resource
class describes and requires no column of its own. Resources stand beside the content types: pages, posts, taxonomies
and blocks stay on `entries`; a resource is for data with real columns and relations (a catalogue, requests sent from
a form, orders). Design: `docs/superpowers/specs/2026-12-07-resources-design.md`; the reasons are decision 89 in
`docs/decisions.md`; the site-facing names are Filament's where they mean the same (decision 94). A page that only shows data (a report, a tool) is a Hata page: [hata-pages](hata-pages.md).

Release 1 (v0.9.0) is the core described here. Translations, publishing and a trash for a resource's records come
in a later release.

## Writing a resource

```bash
php artisan hata:resource Equipment            # the model App\Models\Equipment and its existing table
php artisan hata:permissions-sync
```

The command writes `app/Hata/Resources/EquipmentResource.php`, lists it in `config/hata.php` → `resources` and adds
the labels to `lang/<locale>/hata_resources.php` and `hata_permissions.php` ("The generator", below). A resource by
hand looks like this:

```php
namespace App\Hata\Resources;

use App\Models\Equipment;
use Hata\Forms\Components\{MediaFile, Repeater, RichEditor, Section, Select, TextInput, Textarea, Toggle};
use Hata\Resources\Resource;
use Hata\Tables\Columns\{IconColumn, TextColumn};
use Hata\Tables\Filters\{SelectFilter, TernaryFilter};

class EquipmentResource extends Resource
{
    public static string $model = Equipment::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required()->searchable(),
            Select::make('category_id')->relationship('category', 'name')->required(),
            Textarea::make('summary'),
            RichEditor::make('body'),
            MediaFile::make('photo_id')->accept('image')->aside(),
            Toggle::make('featured')->aside(),
            Section::make('hata_resources.equipment.sections.specs')->schema([
                Repeater::make('specs')->relationship()->schema([
                    TextInput::make('name')->required(), TextInput::make('value')->required(), TextInput::make('unit'),
                ])->orderColumn('position'),
            ]),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('category.name'),
            IconColumn::make('featured')->boolean(),
            TextColumn::make('updated_at')->date()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [SelectFilter::make('category')->relationship('category', 'name'), TernaryFilter::make('featured')];
    }
}
```

The model needs an **auto-incrementing integer key** and, in this release, **no `SoftDeletes`**. Nothing else is
required of it. Searching needs the `Searchable` trait and a `search_index` column; media fields need two more lines
on the model (below).

## `Hata\Resources\Resource`

| Method | Meaning |
|---|---|
| `static string $model` | the Eloquent model the resource edits |
| `key()` | the address segment, the permission group and the label prefix: the kebab plural of the class name without `Resource` (`EquipmentResource` → `equipment`, `QuoteRequestResource` → `quote-requests`); lowercase letters, digits and hyphens |
| `modelLabel()`, `pluralModelLabel()` | the site's `hata_resources.<key>.label` (one record) and `.plural` (the menu item, the list's heading) |
| `navigationIcon()` | a Heroicon name for the menu item, `table-cells` by default |
| `navigationGroup()`, `navigationSort()`, `navigationParentItem()` | the menu group (`data` by default), the order (100) and the key of a parent item (none) |
| `form()` | the form's fields, each named by the model's attribute it edits, grouped in `Section`s where wanted |
| `table()` | the list's columns |
| `filters()` | the list's filters (none by default) |
| `getEloquentQuery()` | the base query of every record the resource reaches (its list, its edit page, a related list): `$model`'s query by default; a resource adds scopes, conditions and eager loads with `parent::getEloquentQuery()->where(...)` |
| `scopeFor(Builder $query, ?Model $record)` | narrows the queries that choose or check related rows for the record: a relationship `Select`'s choices, its `exists` check and `unique()`. Untouched by default |
| `defaultSort()` | the list's order while the user has chosen none: `[key, 'desc']` by default |
| `perPage()` | 25 |
| `getRecordTitle(Model $record)` | what names a record in headers, confirmations and toasts: the value of the form's first `TextInput` that is not `numeric()` (in a section too), else `#<key>` |
| `saving(Model $record, array $data)`, `saved(Model $record)`, `deleting(Model $record)` | hooks, inside the save's or the delete's transaction |
| `readOnly()` | the resource only shows its records (below); false by default |
| `can(string $action, HataUser $user, ?Model $record = null)` | whether the user may `view`, `create`, `edit` or `delete`: the permission `<key>.<action>` by default; a site narrows it here |
| `allows(...)` (final) | what Hata asks before it shows or takes an action: `can()`, and only `view` on a read-only resource, even for a super admin |
| `getPages()` | Livewire components that replace Hata's `index`, `create` or `edit` page (below) |
| `maxContentWidth()`, `contentAlignment()` | the width (`'full'`, `'3xl'` … `'7xl'`, `'screen-2xl'`) and the alignment (`'left'`, `'center'`) of the resource's list and forms, replaced ones too; null (the default) takes the panel's `hata.panel.max_content_width`/`content_alignment`, else the page's own: the list full, a form with a side column `7xl`, one without `3xl` ([admin-extensions](admin-extensions.md), "Content width and alignment") |
| `contentWidth(string $natural = 'full')` (final) | the resolved width for `<x-hata::admin.content :width>`; a replaced page passes its own width (`'7xl'`) |
| `permission(string $action)` | `"<key>.<action>"` |
| `target()` | `resources.<key>`, the resource's target in the list and form registries |

## Registering

- A site lists its resources in `config/hata.php` → `resources` (a list of classes). `ResourcesServiceProvider`
  registers them in that order on the first use of the registry, `Hata\Resources\Resources` (a singleton:
  `register()`, `all()`, `find()`, `get()`, `searchable()`, `pattern()`, `forModel()`).
- A module registers its own with `Hata::resources()->register(new GearResource)` **in its provider's `boot()`**,
  never in `register()`. The resource routes are registered once every provider has booted, so a resource registered
  in any `boot()` gets its pages, menu item and permissions.
- `register()` refuses, with a `ResourceRegistrationException` that names the resource:
  - a key that is not lowercase letters, digits and hyphens;
  - a model that does not exist or is not an Eloquent model;
  - a model whose key is not an auto-incrementing integer (ULID and UUID keys are a known limit), or that uses
    `SoftDeletes`;
  - a key another resource has, or that is already a permission group (a content type's, a page's, Hata's own such
    as `users`);
  - a searchable column or field on a model without `Searchable` (the message names the migration line);
  - a sortable column that reads a related row (`category.name`);
  - a `Link` or `MenuItems` field (their editors resolve content records);
  - a relationship `Repeater` whose rows hold a kind that is not a scalar one, or a `Placeholder`;
  - a `Placeholder` with neither `content()` nor `blade()` (an `InvalidArgumentException`);
  - a `getPages()` entry other than `index`, `create` and `edit`, or one without a component.
- A related list (`Repeater::make('machines')->relationship()->asList()`) is checked when its resource is first used, not at registration: its relation
  must be a `hasMany` of the model, and the related model must have a resource. So the related resource may register
  later, from another provider.
- Each resource registers its permissions (`view`, `create`, `edit`, `delete`; `view` alone for a read-only one) with
  `PermissionRegistry` under its key, labelled by the site's `hata_permissions.php`. Run
  `php artisan hata:permissions-sync`, then give them to roles.

## Labels

A resource's own texts are the site's, in `lang/<locale>/hata_resources.php`:

```php
return [
    'equipment' => [
        'label' => 'Equipment',
        'plural' => 'Equipment',
        'fields' => ['name' => 'Name', 'category' => 'Category', 'specs' => 'Specifications'],
        'rows' => ['specs' => ['name' => 'Name', 'value' => 'Value', 'unit' => 'Unit']],
        'sections' => ['specs' => 'Specifications'],
    ],
];
```

- A field's label is `hata_resources.<key>.fields.<name>` unless the field sets one with `label()`. A relationship
  `Select` and a relationship `Repeater` are labelled by their relation (`category`, not `category_id`).
- A sub-field of a relationship `Repeater`'s row is `hata_resources.<key>.rows.<relation>.<name>`.
- A column's and a filter's label is `hata_resources.<key>.fields.<name>` (a related column or a count: the
  relation's name), unless it sets one.
- A `Section` is labelled by the key it is made with.
- A `Placeholder`'s heading is its `label()`, else `hata_resources.<key>.fields.<name>` when that line exists, else none.

The file is `hata_resources.php`, not `resources.php`: Laravel reads a key without a dot (`__('Resources')`) as a whole
group file, so a site file named like a plain label would turn that label into an array. Hata draws its labels through
`VendorTranslations::label()`, which falls back to the text when `__()` returns an array.

## Fields

The field kinds of the content types (`Hata\Forms\Components`, named as Filament's form components) work in a
resource's form as they are, with their views: `TextInput` (with `numeric()` or `integer()` a number), `Textarea`,
`DatePicker`, `Toggle`, `Select`, `ColorPicker`, `RichEditor`, `MediaFile`, `Gallery`, `Repeater` and `Placeholder`
([content](content.md), "Fields"). A field's name is the model's attribute. `Gallery` and `Repeater` hold a list, so
their column is JSON with an `array` cast on the model. `Link` and `MenuItems` are refused.

What a resource's form adds to every field:

| Method | Meaning |
|---|---|
| `aside()` | the field is drawn in the side column (a content type's form ignores it; inside a `Section` it is ignored too: send the section aside instead) |
| `rules([...])` | rules checked after the field's own (`['max:5']`, `['integer']`, a rule object) |
| `helperText($key)` | a translation key for a short hint under the field's label |
| `unique()` (`TextInput`) | no other record of the model may hold the value (the record itself excepted), through `scopeFor()` |
| `label($key)` | the field's own label key, instead of the `hata_resources` line |

**`RichEditor` buttons** (Filament's names; `Hata\Support\Content\EditorButtons::ALL`, every one by default):
`bold`, `italic`, `underline`, `strike`, `subscript`, `superscript`, `code`, `link`, `h2`, `h3`, `h4`, `alignStart`,
`alignCenter`, `alignEnd`, `alignJustify`, `bulletList`, `orderedList`, `blockquote`, `codeBlock`, `horizontalRule`,
`table`, `attachFiles`, `details`, `clearFormatting`, `undo`, `redo`, and Hata's own `video`, `source` (HTML mode) and
`fullscreen`.

| Method | Meaning |
|---|---|
| `toolbarButtons([...])` | only these buttons (Hata's fixed toolbar layout, `EditorButtons::GROUPS`, decides where they go; Filament 4's nested groups, `[['bold', 'italic'], ['h2', 'h3']]`, are accepted and read as one list, one level deep; an unknown name still throws, naming it) |
| `disableToolbarButtons([...])` | every button the field has but these |
| `wordCount(false)` | no word and character count under the editor (on by default) |
| `allowedButtons()` / `hasWordCount()` | what the field has, the buttons in the order of `EditorButtons::ALL` |

An unknown name is an `InvalidArgumentException` at once, listing the valid names. The buttons also decide what the
field stores: `toStorage()` cleans with a sanitizer built for them, so markup of a button the field lacks (a table
pasted or typed in HTML mode) is stripped on save ([content](content.md), "Body"). In HTML mode (`source`) the field's text is
written to the form as typed and saved as such (cleaned the same way); going back to the editor lists the tags the
field cannot hold first ([content](content.md), "Editor").

**A site's own field kind.** A `Field` subclass whose `view()` names a view with a namespace or a dot
(`admin.fields.rating`, `shop::fields.price`) is drawn with that view; any other name is one of Hata's partials under
`hata::partials.admin.content.fields`. The view gets `$field`, `$model` (`data.<name>`), `$readOnly`, `$images`,
`$locale`, `$fieldLabel`, `$record` (null on the create page) and `$context` (the form's `FormContext`).

**`Section::make($labelKey)->schema([...])`** groups fields in a card with a heading; `->aside()` sends the card to the
side column. A section only arranges the form: its fields are the resource's fields as if they were listed one by one.

**`Placeholder::make('notice')->content('key')` or `->blade('view')`** draws information among the fields: a content in
a callout (a translation key or a plain string, an `HtmlString` printed as it is, or a
`Closure(?Model $record, ?FormContext $context)` returning either), or a Blade view given `$record` and `$context`.
It holds no value: it is never validated, written or searched. `blade()` is not Filament's `view()`: every field's
`view()` already names its input's view.

### A relationship `Select`

`Select::make('category_id')->relationship('category', 'name')` sets the model's `belongsTo` relation `category`: the
field is named by the relation's foreign key, which the form checks the first time it is drawn or saved (an
`InvalidArgumentException` names the right one), and `name` is the related attribute that names a record in the
choices (`name` by default). The field is nullable unless `required()`. `Select::relationship()` returns an internal
`Hata\Forms\Components\Relationships\BelongsToSelect` carrying what was set on the select before it.

Both relationship fields (`Field::onlyInResources()` true) read a resource's model, so only a resource's form holds
them: a content type with one is refused when it registers, a theme's settings with one mark the manifest broken, and a
repeater's rows refuse them.

- `modifyQueryUsing(fn (Builder $query, ?Model $record) => ...)`: narrows the related records that may be chosen. The
  record being edited is given (null on the create page). The resource's `scopeFor()` applies too.
- Up to **200** related records (`BelongsToSelect::SELECT_LIMIT`): a native select ordered by the title attribute. With more,
  a button opens a dialog with a search field: one query per search, 20 rows at most (`SEARCH_LIMIT`). The search
  answers without drawing the form again. Which of the two a field is gets decided once, when the page opens (one query
  of up to 201 rows), and kept locked in the page's state (`relatedSearch`): a later render of a select reads its
  choices again (one query), a dialog's reads only the chosen record's name (one query, none while it holds nothing).
- The value is checked on save with an `exists` rule under the same scopes, and a record never belongs to itself.
- The create page takes its first value from the query string (`?category_id=5`) when that record is one of the
  choices. A related list's Add button uses this.

### A relationship `Repeater`: rows

`Repeater::make('specs')->relationship()->schema([...])` edits the rows of the `hasMany` relation `specs` inside the
parent's form (`relationship('specs')` names the relation when the field is named otherwise), with the look of the
repeater. `Repeater::relationship()` returns an internal `Hata\Forms\Components\Relationships\HasManyRepeater`
carrying what was set on the repeater before it. The rows are saved with the parent, in the same transaction: new rows inserted, changed ones updated,
removed ones deleted.

- Sub-fields are the scalar kinds: `TextInput`, `Textarea`, `DatePicker`, `Toggle`, `Select` (not a relationship
  one), `ColorPicker` (`HasManyRepeater::SUB_FIELDS`).
- `orderColumn('position')`: the child's column that keeps the rows' order (`sort` when none is named); a drag
  rewrites it.
- `maxItems(n)`: the most rows the form takes (100 unless set).
- A row's id only finds a child of the record being saved; the foreign key and the order column are set by Hata.
- A removed row that other rows still point at (a foreign key refuses the delete) is kept, and the save stops with
  the error `rows_in_use` under the rows. Nothing is saved.
- **Removing a row deletes it with a query**, not through the child model: the child's model events and a
  `deleting()` hook do not run.

### A relationship `Repeater`: a list

`Repeater::make('equipment')->relationship()->asList()` (Hata's own: Filament shows such records in a relation manager)
shows the related records as a card on the parent's **edit** page, for children
that have a form of their own (a resource). The card shows the first three columns of the related resource's table,
10 rows a page under the page name `<relation>_page` (so turning its pages keeps the form's unsaved values), each row
linked to its edit page, and an Add button to the related resource's create page with the parent chosen
(`?<foreign key>=<id>`). Nothing is saved through it. It shows only to a user who may view the related resource. The
related model must have a resource.

## The list

`/admin/resources/<key>`, `hata::admin.resources.index` (`Hata\Livewire\Admin\ResourceListPage`). It opens for a user
with any of `view`, `edit` and `create`. The address keeps the search (`q`), the sort (`sort`, `dir`), the filters
(`filter[...]`) and the page.

**Columns.** `TextColumn::make('name')` is compiled to a `TableColumn` under `resources.<key>` (orders 10, 20, … in the
order of `table()`), so a module's columns sit beside the resource's own and any of them can be reordered, changed or
removed by key.

| Column | Meaning |
|---|---|
| `TextColumn::make('name')` | an attribute, drawn as text |
| `TextColumn::make('category.name')` | a related attribute: the relation is eager-loaded once for the page; it cannot be sortable |
| `TextColumn::make('equipment_count')->counts('equipment')` | the number of related rows (`withCount`); the column is named `<relation>_count` (another name is refused); `->sortable()` sorts by it; no query per row |
| `->label($key)` | a translation key or a plain string |
| `->sortable()` | sortable by its value (own attributes and counts only) |
| `->searchable()` | part of the record's search text (the model needs `Searchable`) |
| `IconColumn::make('featured')->boolean()` | a yes or no mark |
| `->date()` | the date in the admin's timezone; a date without a time as it is; a value that is not a date as it is stored |
| `->badge(['new' => 'sky', 'done' => 'green'])` | the value in a badge, coloured by value (zinc for the others) |
| `->formatStateUsing(fn ($state, Order $order) => …)` | the text drawn for the value (Filament's name): the closure receives the stored value and the record; text, badge and count columns |
| `->labels(['in_work' => 'hata_resources.orders.statuses.in_work'])` | the text drawn per stored value, a translation key or a plain string; a value without one is drawn as stored |
| `ImageColumn::make('photo_id')` | a media id column, drawn as the file's thumbnail; the page's files are read in one query |
| `ViewColumn::make('stock')->view('admin.cells.stock')` | a Blade view draws the cell, with `record` and `context` |
| `->visibleFrom('md'\|'lg')` | shown from that breakpoint up, hidden on narrower screens (every kind) |
| `->limit(40)` | the text cut to 40 characters (multibyte-safe, `Str::limit`) and `…` added (`->limit(40, ' →')` for another end) |
| `->words(8)` | the text cut to 8 words (`Str::words`) and `…` added |
| `->lineClamp(2)` | at most 2 lines of the whole text, the rest hidden by CSS; the cell wraps |
| `->wrap()` | the text wraps inside the cell |
| `->tooltip('hata_resources.equipment.hints.model')` or `->tooltip(fn (Equipment $item) => $item->model)` | the text shown on hover: a translation key or a plain string, or a `Closure` that receives the record |

**Long text.** A table's cells stay on one line by default: a long value widens its column and the table scrolls
sideways. `limit()` and `words()` cut the drawn text on the server (both may be set: words first, then characters);
when they did cut it and the column has no `tooltip()`, the whole value is the tooltip. `lineClamp()` keeps the whole
text in the cell and shows its first lines, so it gets a tooltip only when one is given. `wrap()` and `lineClamp()`
make the cell wrap (at least 12rem wide). The tooltip is the native `title` attribute, escaped, with no script per row;
a `Closure` tooltip runs over the records the page already loaded, so it reads what the columns eager-load and adds no
query. Search and sort read the whole value. These five are `TextColumn`'s alone (`IconColumn`, `ImageColumn` and
`ViewColumn` have no such methods), and Hata refuses them (an `InvalidArgumentException` when the column is compiled)
on a `badge()` and a `counts()` column, and refuses `limit()` and `words()` on `date()`; a date may wrap, clamp and carry a tooltip. The
same methods work in a page's table and in a related list's card, which draw their cells with the same partial.

```php
TextColumn::make('name')->searchable()->limit(40),
TextColumn::make('summary')->words(12),
TextColumn::make('notes')->lineClamp(2)->tooltip('hata_resources.equipment.hints.notes'),
TextColumn::make('address')->wrap(),
TextColumn::make('code')->tooltip(fn (Equipment $item): ?string => $item->model), // an attribute of the row, no query
```

**Formatted values and labels.** A text, badge or count column (`counts()`) draws its value through `formatStateUsing()`, else through
`labels()`, else, on a resource's list (and its related-list card), through the option labels of the form's `Select`
of the same name: with `Select::make('status')->options(['in_work' => 'hata_resources.orders.statuses.in_work', …])`
in the form, `TextColumn::make('status')->badge(['in_work' => 'amber'])` reads "У роботі" with no further setup. A page's
table has no form, so only `formatStateUsing()` and `labels()` apply there. A badge keeps its colour by the stored
value. The drawn text is then shortened by `limit()` and `words()`, and the whole formatted text is the tooltip. Search
and sort read the stored value (a sort by `status` orders by `in_work`, not by its label). The closure runs over the
records the page already loaded and adds no query; the labels are read from the form as declared, once per resource.
Both are `TextColumn`'s alone, and Hata refuses them (an `InvalidArgumentException` when the column is compiled) on a
`date()` column. A text column draws only a scalar (or an enum, a `Stringable`): a value stored as an array (an `array` or
`json` cast, a list of ids) leaves the cell empty, labels or not, unless the column turns it into text with
`formatStateUsing(fn (?array $ids): string => …)`.

```php
TextColumn::make('status')->badge(['new' => 'sky', 'in_work' => 'amber', 'done' => 'green']), // the form's Select labels
TextColumn::make('total')->formatStateUsing(fn ($state): string => number_format((float) $state, 2).' ₴'),
TextColumn::make('priority')->labels(['1' => 'hata_resources.orders.priorities.high', '2' => 'hata_resources.orders.priorities.low']),
```

The first column links to the record's edit page, for a user that page opens for (`view`).

**Filters.** Each is compiled to a `TableFilter` (a native select) under the same target:

| Filter | Meaning |
|---|---|
| `SelectFilter::make('status')->options(['new' => 'New', 'done' => 'Done'])` | the attribute equal to one of the values (labels: translation keys or plain strings) |
| `TernaryFilter::make('featured')` | a boolean attribute, yes or no |
| `SelectFilter::make('category')->relationship('category', 'name')` | a `belongsTo` relation's records by their title attribute, at most **200** options |
| `DateFilter::make('created_at')` | today, the last 7 days, the last 30 days or this year, in the admin's timezone (Hata's own: Filament has no preset range filter) |

Only a value that is one of a filter's options narrows the list; anything else in the address is ignored.

**Search.** The search box shows when the model uses `Searchable`. The match is one `LIKE` on the `search_index`
column, which holds the lowercased text of the fields and columns marked `searchable()`. So it ignores case the same
way on SQLite, MySQL and PostgreSQL, Cyrillic included (decisions 20 and 84). See "The search index" below.

**Sorting.** Only a sortable column of the table sorts; anything else in the address falls back to `defaultSort()`.

**Actions.** Hata's own, registered on `resources.*` (so a site removes or changes them by key):

| Registry | Key | Order | What |
|---|---|---|---|
| row actions | `edit` | 10 | the edit page, for a user who may `view` and `edit` (on a read-only resource: "View", for `view`) |
| row actions | `delete` | 20 | confirmed in a dialog that names the record |
| bulk actions | `delete` | 10 | deletes each selected record the user may delete and that is free; the toast counts the deleted and the kept ones |

A record that other rows still point at is kept, and the toast says it is in use. A site adds its own actions with
`Hata::rowActions('resources.<key>')` and `Hata::bulkActions(...)` ([admin-extensions](admin-extensions.md)).

**Cost.** The page query, the count, and one query per eager-loaded relation, whatever the number of rows; a
relation filter's options add one query, an image column one query for the page's files. Hata's own tests assert it
with `AssertsListQueries`.

## The form

`/admin/resources/<key>/create` and `/admin/resources/<key>/<id>/edit`, `hata::admin.resources.create|edit`
(`Hata\Livewire\Admin\ResourceFormPage`).

- **Layout.** The shared page header (the record's title, a link back to the list, Save), then two columns, like the
  entry form. The main column: the form cards of the area `top`, the fields in order (in their sections), the related
  lists (edit page only), then the form cards of the area `main`. The side column, drawn only when it has something:
  the fields and sections sent there with `aside()`, the form cards of the area `side`, and Delete.
- **Saving.** Save in the header and in a sticky bar at the bottom (which marks unsaved changes), Ctrl/Cmd+S, a
  warning before leaving with unsaved changes, and "Save and go" from that warning, as on the entry form. A new
  record opens on its edit page after Save; a saved one stays.
- **`SaveRecord::handle(HataUser $actor, Resource $resource, ?Model $record, array $data, ?Closure $alsoSave = null, array $children = [])`**
  (`Hata\Actions\Resources`) is the only way the form writes. It authorizes `create` or `edit`, validates the data
  and the rows again on the server (so a forged request is a field error), then in one transaction: `saving()`, the
  declared fields written with `forceFill` (nothing else from the request reaches the model), the search index,
  `save()`, the relationship `Repeater`'s rows, the media usages, the form cards (`$alsoSave`) and `saved()`. Anything thrown rolls
  the whole save back. The transaction is the model's own connection's, so a model on another database is written
  atomically too; Hata's media usages (on the default connection) then run in a transaction of their own nested inside
  it (`RecordTransaction`).
- **A `DatePicker` on the record's day keeps the stored value.** When a `DatePicker` submits the day the record already
  holds, the attribute is left as it is, so a time it holds is not cut to midnight.
- **`DeleteRecord::handle(HataUser $actor, Resource $resource, Model $record)`** authorizes `delete`, then in one
  transaction on the model's connection (as the save's): `deleting()`, the record's media usages, the row. A foreign key that refuses the delete keeps the record
  and the refusal says it is in use. Delete on the edit page goes through the list's `delete` row action.
- **Read-only form.** A user with `view` but not `edit` sees the record read-only, as with content, and every write
  of a read-only form is a 403 (row actions of a relationship `Repeater` too).

**Media fields** (`MediaFile`, `Gallery`, `RichEditor`). Their usages are recorded on save and forgotten on delete. The
model should also implement `Hata\Contracts\UsesMedia` and use `Hata\Resources\Concerns\UsesMediaAsResource`.
Without them the usages are still recorded, but the media library cannot name the record or link to its edit page,
and deleting a file does not take it out of the field.

```php
class Equipment extends Model implements UsesMedia
{
    use Searchable, UsesMediaAsResource;
}
```

## Permissions, menu and routes

- **Permissions.** `<key>.view|create|edit|delete`. The list opens with any of `view`, `edit`, `create`; the create
  page with `create`; the edit page with `view` on the record (read-only without `edit`); a delete needs `delete`.
  A super admin passes every check except on a read-only resource.
- **Menu.** The group `data` (label "Data", order 700, collapsible, shown only when it has items) and one lazy item per
  resource, key `resources.<key>`, with the resource's `navigationIcon()`, `navigationGroup()`, `navigationSort()` and
  `navigationParentItem()`. It shows to a user who may open
  the admin and the list. No query: the labels and permissions come from code.
- **Routes** (`routes/admin.php`, registered once every provider has booted): `resources/{resource}`,
  `resources/{resource}/create` and `resources/{resource}/{record}/edit`, named `admin.resources.index|create|edit`,
  `{resource}` constrained by `Resources::pattern()`. `resources` is one of the admin's own first segments.
- **Replacing a page.** `getPages()` names a Livewire component for `index`, `create` or `edit`:

  ```php
  public function getPages(): array
  {
      return ['index' => 'equipment-board'];
  }
  ```

  The component gets a route at the same address, before the generic ones, named
  **`admin.resources.pages.<key>.<page>`**, so the menu marks the resource's item as current;
  `route('admin.resources.index', $key)` still builds the address. The middleware `AuthorizeResourcePage` checks the
  resource's permissions on it as Hata's page does, on the first load and on every Livewire update, whatever the
  component extends: `index` with any of `view`, `edit`, `create`; `create` with `create`; `edit` with `view` on the
  record (read within `getEloquentQuery()`, 404 when it is not there; one more query). A replaced page that extends
  `ResourceFormPage` reads the record twice.
- **A host route can shadow them.** A site's own catch-all route with several segments under the admin path,
  registered before the resource routes, answers their addresses first.

## Read-only resources

`readOnly()` returning true makes a resource that only shows its records: no Add, no Delete, no bulk actions, the
form opens for viewing only, and `SaveRecord`/`DeleteRecord` refuse every write whatever the user's permissions
(`allows()`). Only `<key>.view` is registered. Hata's `edit` row action reads "View" (with the eye icon) for a user who
may view; a site's own row action with the key `edit` is relabelled too. Delete stays registered but allows nothing, so
a forged row delete is a 403; a forged bulk delete is a 404, because the bulk bar names only the actions it shows. A
site that removed Hata's `edit` sees the relabel as an unmatched `modify()` in `hata:admin`.

## Data that is not in the database

A resource always stands on an Eloquent model, because the filters, the sort and the search are query rules. Data from
a JSON file, an API or a spreadsheet is shown through a model whose rows are loaded into a table of an in-memory
SQLite connection when the model is first used. For Hata it is an ordinary model: the list, the search, the sort and
the filters work as they do for any table. Make the resource read-only.

**By hand.** A few lines: an in-memory connection of the model's own, whose table is made and filled from the source
the first time the model asks for its connection. Not when the model is merely made: Hata makes one when the resource
registers, on every request, and that must cost nothing.

```php
namespace App\Models;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

class Dealer extends Model
{
    public $timestamps = false;

    protected $connection = 'dealers';

    private static ?Connection $loaded = null;

    public function getConnection()
    {
        config(['database.connections.dealers' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $connection = DB::connection('dealers');

        if (self::$loaded !== $connection) {
            $connection->getSchemaBuilder()->create('dealers', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('city')->nullable();
            });

            $rows = json_decode(file_get_contents(storage_path('app/dealers.json')), true);
            $connection->table('dealers')->insert(array_map(fn (array $row) => ['name' => $row['name'], 'city' => $row['city'] ?? null], $rows));
            self::$loaded = $connection;
        }

        return $connection;
    }
}
```

```php
class DealerResource extends Resource
{
    public static string $model = Dealer::class;

    public function readOnly(): bool
    {
        return true;
    }

    public function form(): array
    {
        return [TextInput::make('name'), TextInput::make('city')];
    }

    public function table(): array
    {
        return [TextColumn::make('name')->sortable(), TextColumn::make('city')->sortable()];
    }

    public function filters(): array
    {
        return [SelectFilter::make('city')->options(['Kyiv' => 'Kyiv', 'Lviv' => 'Lviv'])];
    }
}
```

The table is made once per connection object, so once per request under PHP-FPM, and once per worker under a
long-running one (which then keeps the rows it read until it restarts). The cost is reading the source on the
requests that use the model. Hata's own suite tests this technique (`tests/fixtures/Resources/Office.php`). To search such data,
add `$table->searchable()` and the `Searchable` trait, and fill `search_index` yourself when the rows are inserted
(`Searchable::searchableText([...])`), because nothing is saved through the form.

**With a package.** The Sushi package (`calebporzio/sushi`) does the same with a `$rows` array or a `getRows()`
method. Its version 2.5.4 supports Laravel 13 (checked on Packagist on 2026-12-08: `illuminate/database ^13.0`) and
needs the `pdo_sqlite` and `sqlite3` PHP extensions. Hata does not depend on it.

A source that is not Eloquent at all (an interface returning a page of rows) is not built yet.

## The generator: `hata:resource`

`php artisan hata:resource {name} {--model=} {--migration}` (`Hata\Console\Commands\MakeResource` over
`Hata\Support\Resources\ResourceGenerator`) writes:

- `app/Hata/Resources/<Name>Resource.php` (namespace `App\Hata\Resources`);
- the class in the site's `config/hata.php` → `resources` (the file is published first when the site has none);
- the lines in `lang/<locale>/hata_resources.php` (label, plural, a label per field) and `hata_permissions.php` (the
  group and its four actions) for every interface language, in English, to be translated; a missing file is created.

`--model=` names the model class (by default the name in `App\Models`). With an existing table the form and the list
are filled from its columns, read through the `Schema` facade and the model's casts, so the result is the same on
SQLite, MySQL and PostgreSQL:

| Column | Field and column |
|---|---|
| a string, an enum, a UUID or ULID | `TextInput`, a `TextColumn` |
| a long text | `Textarea`, **no list column** (a long text in every row makes the list unreadable) |
| a whole number (or an `int` cast) | `TextInput::make(...)->integer()`, a `TextColumn` |
| a decimal or float | `TextInput::make(...)->numeric()`, a `TextColumn` |
| a boolean | `Toggle`, an `IconColumn::make(...)->boolean()` |
| a date | `DatePicker`, a `TextColumn::make(...)->date()` |
| `<relation>_id` with a matching `belongsTo` on the model | `Select::make('<relation>_id')->relationship('<relation>', '<title>')`, a related `TextColumn` (`<relation>.<title>`) |

Left out, and named in the command's output:

- the key, the timestamps and `search_index`;
- **a date-time column** (`datetime`, `timestamp`, or a `datetime` cast): there is no date-time field yet, and a
  `DatePicker` would drop the time;
- a `*_id` column without a matching relation;
- a JSON column without a cast (it is text on SQLite and is left out on MySQL and PostgreSQL), and any column whose
  cast is not a plain one (an array, an enum, a class).

With `--migration` it writes the model (with `Searchable`) and a migration of its table instead, and the resource
edits its name. It refuses on a cached config, changes nothing when a step fails (every written file is put back),
and ends by naming `php artisan hata:permissions-sync`. A config or language file of another shape is left alone and
its lines are printed to add by hand.

## The search index

`$table->searchable()` in a migration adds `search_index` (text, nullable); the trait
`Hata\Resources\Concerns\Searchable` marks the model. The text of the fields and columns marked `searchable()` (own
attributes only) is written there, lowercased, **when the form saves the record**.

- **Only the form and the reindex command fill it.** A record written elsewhere (a seeder, an import, the site's own
  code, the public form that sends a request) has no index until it is saved in the admin or reindexed.
- **A related column is not indexed** (`category.name`): search by the record's own attributes.
- `php artisan hata:resources-reindex-search {resource?}` rebuilds the index of every row of one resource or of all of
  them, through the model (neither `getEloquentQuery()` nor global scopes narrow it), 500 rows at a time, leaving dates and
  events alone and writing only rows whose index changed. Run it after a field or column becomes searchable. Admin →
  Maintenance has the same action ("Rebuild the data search index"), shown when a resource is searchable.

## Extending a resource

A site or module extends a resource's list and form through the registries that exist, with the targets
`resources.*` (every resource) and `resources.<key>` (one): `Hata::columns()`, `filters()`, `rowActions()`,
`bulkActions()` and `formCards()` ([admin-extensions](admin-extensions.md)). A form card's context has the resource.
An information card (`FormCard::info()`) draws a view of its own in the area `top`, `main` or `side`:

```php
Hata::formCards('resources.equipment')->add(FormCard::info('stock', 'admin.cards.stock', area: 'side'));
```

There are three levels: describe the resource; replace a part (a column, a card, a field's view); replace a page
with `getPages()`, while the permissions, the routes and the menu stay the resource's.

## Cost per request

Every resource listed in the config is instantiated, and its columns and filters are compiled, on every request that
builds the registry (every admin request, and any that reads permissions). It is code only: no query, no file read.
A list costs the queries above; a form the record, one query per relationship `Select` (its choices for a select; for a
search dialog the chosen record's name, the choices being read only once, when the page opens), one per relationship
`Repeater` and one for the media files. A `SelectFilter`'s options are built on every list request (the
array the resource returns, or the `Closure` called); options read from the database cost their query each time, so a
long or computed list is better cached by the site. The content width reads two config values and two methods, no
query.

## Known limits

- The model needs an auto-incrementing integer key; no `SoftDeletes`.
- No date-time field: a date-time column is left out by the generator, and a `DatePicker` written by hand on a
  date-time attribute keeps the time while the day is unchanged. Such a `date()` column shows the day in the admin's
  timezone in the list, and the form shows the stored day.
- A relation filter lists at most 200 records; a relationship `Select` with more opens the search dialog.
- A `modifyQueryUsing()` or `scopeFor()` that hides the record's current related value makes the save fail on that field, since
  the value is no longer one of the choices.
- A relationship `Repeater`'s row deletes skip the child model's events and `deleting()`.
- The search index is filled by the form and the reindex command only; related columns are not indexed.
- No `BelongsToMany` field, no sorting by a related column, no inline editing, no import or export.
- A host catch-all route under the admin path, registered first, shadows the resource routes.

## Tests

The fixture resources (`MakerResource`, `MachineResource`, a read-only `OfficeResource`) and their models live in
`tests/fixtures/Resources`, their tables in `workbench/database/migrations`, their labels in
`workbench/lang/{en,uk}/hata_resources.php`. Tests are in `tests/Feature/Resources`: registration, the list (columns,
search with Cyrillic, the sort whitelist, filters, the query count), the form (every field kind through a real column,
a relationship `Select` over 200 records, a relationship `Repeater`'s add, change, remove and reorder, forged ids and attributes, `unique()`), the
permissions per action, read-only resources, media usages, a site's column, filter, action and card on
`resources.<key>`, replaced pages, the generator and the reindex command. The suite runs on SQLite, MySQL and
PostgreSQL.
