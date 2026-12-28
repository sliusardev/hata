---
title: "Your own data: resources and pages"
description: Put your own Eloquent models into Hata's admin, and add admin pages of your own.
---

Pages, posts and blocks cover a site's content. Many sites also have data of their own: a catalogue with real columns
and relations, the requests a form sends, orders. Hata shows such data in its admin in two ways:

- a **resource**: one of your Eloquent models with a list, a form, a menu item and permissions;
- a **Hata page**: an admin page that is not a model's form, such as a report, a tool or a settings screen with a
  form of its own.

Both appear in the **Data** group of the admin menu. This guide builds a small equipment catalogue. The full
reference is [Resources](/hata/reference/resources/) and [Hata pages](/hata/reference/hata-pages/).

## 1. The tables and the models

The tables are yours: write a normal migration and a normal model. Hata needs only an auto-incrementing integer key,
and no `SoftDeletes` for now.

```php
Schema::create('equipment_categories', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->timestamps();
});

Schema::create('equipment', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->foreignId('equipment_category_id')->nullable()->index()->constrained()->nullOnDelete();
    $table->text('summary')->nullable();
    $table->unsignedBigInteger('photo_id')->nullable();
    $table->boolean('featured')->default(false);
    $table->searchable();               // the search_index column the admin's search reads
    $table->timestamps();
});

Schema::create('equipment_specs', function (Blueprint $table) {
    $table->id();
    $table->foreignId('equipment_id')->index()->constrained()->cascadeOnDelete();
    $table->string('name');
    $table->string('value');
    $table->unsignedInteger('position')->default(0);
});
```

Keep the `->index()` on a foreign key: PostgreSQL and SQLite, unlike MySQL, do not index one by themselves.

```php
use Hata\Contracts\UsesMedia;
use Hata\Resources\Concerns\{Searchable, UsesMediaAsResource};

class Equipment extends Model implements UsesMedia
{
    use Searchable, UsesMediaAsResource;   // search, and the media library's links back

    public function category(): BelongsTo
    {
        return $this->belongsTo(EquipmentCategory::class, 'equipment_category_id');
    }

    public function specs(): HasMany
    {
        return $this->hasMany(EquipmentSpec::class);
    }
}
```

## 2. Generate the resources

```bash
php artisan hata:resource EquipmentCategory
php artisan hata:resource Equipment
php artisan hata:permissions-sync
```

Each command reads the model's table and writes `app/Hata/Resources/<Name>Resource.php` with a field and a column per
column, lists it in `config/hata.php` → `resources`, and adds English labels to `lang/<locale>/hata_resources.php` and
`lang/<locale>/hata_permissions.php`. It prints the columns it left out (a date-time column, a `*_id` without a
relation, a JSON column without a cast) so you can add them by hand.

Give the new permissions (`equipment.view`, `equipment.create`, …) to roles on the Roles page. The lists are now at
`/admin/resources/equipment` and `/admin/resources/equipment-categories`.

## 3. Shape the form and the list

The generated class is a starting point. Edit it:

```php
class EquipmentResource extends Resource
{
    public static string $model = Equipment::class;

    public function navigationIcon(): string
    {
        return 'wrench-screwdriver';
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required()->searchable(),
            Select::make('equipment_category_id')->relationship('category', 'name'),
            Textarea::make('summary'),
            MediaFile::make('photo_id')->accept('image')->aside(),
            Toggle::make('featured')->aside(),
            Repeater::make('specs')->relationship()->schema([
                TextInput::make('name')->required(),
                TextInput::make('value')->required(),
            ])->orderColumn('position'),
        ];
    }

    public function table(): array
    {
        return [
            ImageColumn::make('photo_id'),
            TextColumn::make('name')->sortable()->searchable(),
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

- `Select::make('equipment_category_id')->relationship('category', 'name')` is a select of the categories (a search
  dialog when there are more than 200); the field is named by the relation's foreign key.
- `Repeater::make('specs')->relationship()` edits the specifications as rows inside the form, saved with the item; drag them to reorder.
- On a resource with translations, `->relationship()->sharedByTranslations()` keeps one set of rows for every language
  (a product's variants and prices). The relation is keyed by the group,
  `hasMany(Variant::class, 'product_group', 'translation_group')`, and the resource returns `false` from
  `allowsTranslationRegrouping()`.
- A `TextInput` in such rows may be `unique()` (a variant's `sku`): no other row of the related table may hold the value.
  A copy of the record starts with it empty.
- `aside()` puts a field in the side column; `Section::make(...)->schema([...])` groups fields in a card.
- The list's query count does not grow with its rows: `category.name` is loaded once for the page.

While the list has no records yet it says "Nothing here yet"; a resource or a page names its own empty state with
`emptyStateHeading()` and `emptyStateDescription()` (a text or a translation key) and `emptyStateIcon()`, as in
Filament: `return 'hata_resources.equipment.empty.heading';`.

Under the category's form, list its equipment in a relation manager, a table of its own with search, sort and filters.
`php artisan hata:relation-manager Category equipment` writes it and adds it to the resource (`--attach` for a
many-to-many with a pivot form, `--form` for a form and table of its own):

```php
// app/Hata/Resources/CategoryResource/RelationManagers/EquipmentRelationManager.php
class EquipmentRelationManager extends RelationManager
{
    protected static string $relationship = 'equipment';
}

// in CategoryResource
public function getRelations(): array
{
    return [EquipmentRelationManager::class];
}
```

Its columns and filters are the equipment resource's, and it comes with its actions: Create at the end of the table's
search row, Edit and
Delete on each row (Attach and Detach on a many-to-many). A plain equipment resource opens them in a slide-over,
saved through the resource's own hooks and validation, the category already set; a translatable or published one, or
one whose form has tabs, opens its own create and edit pages, which come back to the category's tab after Save. Change
the actions as on a resource, by name, one map per place: `getHeaderActions()` for the buttons over the table,
`recordActions()` for a row, `bulkActions()` for the selection bar (a closure changes how an action looks or runs; its
`authorize()` can narrow who may run it, never widen it past the action's own permission):

```php
public function getHeaderActions(): array
{
    return [
        'create' => fn (CreateAction $action) => $action->label('Add equipment'),
        Action::make('import')->action(fn (Category $category) => ...),   // gets the category
    ];
}

public function recordActions(): array
{
    return [
        'delete' => false,                                                  // no Delete on a row
        'dissociate' => true,                                               // turn an optional one on
    ];
}
```

A dialog can be left open while someone else changes the record. To compare at the submit with what it was opened over,
keep it at the mount with `$action->mergeArguments(['from' => ...])` inside `mountUsing()`, and read `$arguments['from']`
in `action()`. `mountUsing()` takes the place of `fillForm()`, so fill the form there too.

A many-to-many manager edits the pivot's columns beside the record with `pivotForm()` (each column in the relation's
`withPivot()`), and a manager without a related resource declares its own `form()` and `table()`. Their labels come
from `hata_resources.<resource>.relations.<relationship>.fields.<name>`, else the related resource's lines, else the
field's name made readable; the tab's own name, from `hata_resources.<resource>.relations.<relationship>.label`, else
the related resource's plural:

```php
class TagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    public function pivotForm(): array
    {
        return [TextInput::make('note')->rules(['max:50'])];
    }
}
```

Count it in the list with `TextColumn::make('equipment_count')->counts('equipment')->sortable()`.

### Order by hand

A list the visitors see in an order of your own, such as categories, keeps it in an integer column:

```php
public function reorderable(): ?string
{
    return 'position';
}

public function defaultSort(): array
{
    return ['position', 'asc'];
}
```

"Order" then stands over the list. It opens the records of one language to be dragged, or moved with the arrows, and saves each
move at once, for the translations too. It takes up to 200 records.

### Tabs over the list

A list has tabs above it: All, and Published, Drafts and Scheduled when the resource publishes, and Trash when its
model is soft-deleted. `getTabs()` changes them by key, as one map: `false` drops a tab, a closure changes it, a `Tab`
adds one (before Trash). `badge()` with no argument shows the tab's count, read in the list's one count query:

```php
public function getTabs(): array
{
    return [
        'scheduled' => false,
        'published' => fn (Tab $tab) => $tab->icon('check-circle'),
        'featured' => Tab::make('Featured')
            ->modifyQueryUsing(fn (Builder $query) => $query->where('featured', true))
            ->badge(),
    ];
}
```

The open tab is `?tab=` in the address; `getDefaultActiveTab()` opens another one first, and
`protected static bool $automaticTabs = false;` drops the built-in tabs so the map is the whole list. A relation
manager and a Hata page with a table take the same `getTabs()`.

The names are Filament's (decision 94): fields come from `Hata\Forms\Components`, columns from `Hata\Tables\Columns`
and filters from `Hata\Tables\Filters`. The form's fields, sections and validation are walked through in
[Forms and fields](/hata/data/forms/); every field kind is in the [reference](/hata/reference/forms/).

Labels live in `lang/<locale>/hata_resources.php` → `equipment.fields.<name>`, one file per interface language.

### Before and after a save

A resource has Filament's lifecycle hooks as methods you override. They are the resource's, so they take the record
and the data:

```php
public function mutateFormDataBeforeCreate(array $data): array
{
    $data['position'] ??= (int) Equipment::query()->max('position') + 1;

    return $data;
}

public function afterCommit(Model $record, string $operation): void
{
    // Runs only after the save or delete is committed: send mail, clear a cache, call an API.
}
```

The others: `beforeFill`/`afterFill`, `mutateFormDataBeforeFill`/`mutateFormDataBeforeSave`,
`beforeValidate`/`afterValidate`, `beforeCreate`/`afterCreate`, `beforeSave`/`afterSave` and
`beforeDelete`/`afterDelete`. All but `afterCommit` run inside the save's transaction, so an exception rolls the
whole save back. The order and arguments are in the
[reference](/hata/reference/resources/).

## 4. A report page

A report is a Hata page: declared like a resource, with a route, a menu item and a permission of its own.

```bash
php artisan hata:page EquipmentReport
php artisan hata:permissions-sync
```

```php
class EquipmentReportPage extends Page
{
    public static string $model = Equipment::class;

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable(),
            TextColumn::make('category.name'),
            TextColumn::make('specs_count')->counts('specs')->sortable(),
        ];
    }

    public function filters(): array
    {
        return [SelectFilter::make('category')->relationship('category', 'name')];
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('featured', true);
    }
}
```

It opens at `/admin/equipment-report` with the same header and table as a resource's list. A page that needs more
than a table overrides `render()` and uses `<x-hata::admin.page-header>` and `<x-hata::admin.table>` in its own view.

A page may also hold a form, with the same fields as a resource, and store the values where it likes (a settings row,
one model, an API): see [A form on a Hata page](/hata/data/forms/#a-form-on-a-hata-page).

## 5. Extend without editing

A resource's list and form take the same extensions as the rest of the admin, aimed at `resources.<key>`. In
`app/Providers/HataProvider.php`:

```php
use Hata\Actions\Action;

Hata::recordActions('resources.equipment')->add(
    Action::make('openOnSite')->label('Open on site')->icon('arrow-top-right-on-square')
        ->url(fn ($record) => url('/equipment/'.$record->id))->openUrlInNewTab(),
);
Hata::recordActions('resources.equipment')->modify('delete', fn (Action $action) => $action->modalHeading('Scrap it?'));

Hata::formCards('resources.equipment')->add(FormCard::info('stock', 'admin.cards.stock', area: 'side'));
```

The same `Action` runs everywhere in the admin, as Filament's: on a row (`recordActions()` of the resource or of a
page, or `Hata::recordActions()`), in the selection bar (`bulkActions()` with `BulkAction`), beside the search
(`toolbarActions()`), in a page's title row (`getHeaderActions()`) and beside Save under a form (`getFormActions()`,
over Hata's `save` and, on a record form, `cancel`). It links (`url()`) or runs (`action()`), asks
first with `requiresConfirmation()`, and opens a form in its modal with `schema([...])` (or `steps([...])`); the
closure gets the record, the selected records or the form's `$data`. In a resource's own `recordActions()` a key
names one of Hata's built-ins (`edit`, `view`, `viewOnSite`, `publish`, `unpublish`, `replicate`, `delete`, `restore`,
`forceDelete`) to drop it (`false`), change it (a closure) or turn on one that starts off (`true`):

```php
public function recordActions(): array
{
    return [
        Action::make('duplicate')->icon('document-duplicate')
            ->schema([TextInput::make('name')->required()])
            ->action(fn (Equipment $record, array $data) => $record->replicate()->fill($data)->save()),
        'viewOnSite' => false,
    ];
}
```

**Replicate** copies a record to start a similar one (Filament's `ReplicateAction`). It is off until you turn it on,
on the rows and on the edit page's header, each map on its own. The copy takes the form's values (fields disabled or
hidden on the create form too) and the other columns, gets a new address from its title, starts as a draft and without
translations, is authored by you, never takes the model's hidden attributes (a password, a remember token), and opens
in its edit page. A copy the save refuses (a unique field, a language switched off) shows why in a message. Relations
the form does not hold come along only when you list them (`relationships()`, Hata's own):

```php
public function recordActions(): array
{
    return ['replicate' => fn (ReplicateAction $action) => $action->relationships(['tags'])];
}

public function getHeaderActions(string $page): array
{
    return $page === 'edit' ? ['replicate' => true] : [];
}
```

**Export** writes the list, or its ticked rows, to an Excel or CSV file. It appears once the resource names an exporter:
`protected static ?string $exporter = EquipmentExporter::class;`. How to write one: [Exports to Excel](/hata/data/exports/).

**Button or "⋮" in the page header.** Too many buttons in a page's header look cluttered, so each header action
chooses: `inMenu()` always puts it in the header's "⋮" menu, `inMenu(false)` keeps it a button, and without either it
is a button on a wide screen and an item of "⋮" on a phone (a `primary` one and Save stay buttons). On a record's edit
page Hata's View on site, Replicate, Delete and Delete for good are in "⋮" from the start; bring one back:

```php
public function getHeaderActions(string $page): array
{
    return $page === 'edit' ? ['delete' => fn (DeleteAction $action) => $action->inMenu(false)] : [];
}
```

Save under a form is enforced like any action: drop it (`'save' => false`), hide it, `authorize()` it or disable it
and the form no longer saves at all (the server refuses with a 403, Enter and Ctrl/Cmd+S do nothing). Give it
`requiresConfirmation()` or `before()`/`after()` hooks and the form's submit asks first and runs the hooks around the
save, as in Filament:

```php
public function getFormActions(): array
{
    return [
        'save' => fn (Action $action) => $action->requiresConfirmation()
            ->after(fn () => Log::info('Equipment saved')),
    ];
}
```

To ask only when there is something to ask about, give `requiresConfirmation()` a closure; the question's own words
(`modalHeading()`, `modalDescription()`) open nothing by themselves.

A form field in an action's modal works as in a page's form, a `Select` that searches on the server
(`getSearchResultsUsing()`) and a `CheckboxList` with "Select all" (`bulkToggleable()`) included; `disableOptionWhen()`
stays a page form's only.

An action used in more than one place is a class of its own: `php artisan hata:action ChangeStatus` writes
`app/Hata/Actions/ChangeStatusAction.php` (`--bulk` for a `BulkAction`), configured in its `setUp()` and named by
`getDefaultName()`, so `ChangeStatusAction::make()` goes into any of the lists above and is changed there with the same
methods.

Test them with `->callAction('duplicate', record: $item, data: ['name' => 'Copy'])` and
`->assertActionHidden('delete', record: $item)`.

An information card draws a view of your own beside the form's fields, given the record (`$record`, null on a new
one). Inside the form itself, `Placeholder::make('hint')->content('...')` shows a note among the fields.

### Resources in clusters

A cluster (`php artisan hata:cluster Catalogue`) is one menu entry with a bar of tabs. Pages join it with `cluster()`,
and so can a resource, as in Filament:

```php
public function cluster(): ?string
{
    return \App\Hata\Clusters\CatalogueCluster::class;
}
```

The resource's list and forms then live under the cluster (`/admin/catalogue/equipment`, the route
`admin.catalogue.equipment.index`), its list is a tab beside the cluster's pages, and the cluster's menu entry stands
for it. `slug()` changes its segment. Hata's own Blocks screen is built this way: All blocks is a resource, Positions a
page.

### One list of several resources

When several resources share one table (kinds of records told apart by a column), a `ResourceGroup` lists them all in
one list, each record still edited, authorized and deleted through its own resource. Hata's All blocks is one: every
block type in one list, with a Type filter. A group declares its `members()`, `memberFor($record)` (from the record's
column, no query) and `scopeToMembers()` (one `whereIn`); it owns no permissions or form of its own. The details are
in the [resources reference](/hata/reference/resources/#resource-groups).

## 6. Public pages, also at the site's root

A resource gets pages on the public site when its class says so, in code. The theme draws them; Hata does the
addresses, redirects after a rename, `hreflang`, previews and the sitemap. The table needs a slug and a path, and the
model the `HasPublicAddress` trait:

```php
Schema::table('equipment', fn (Blueprint $table) => $table->sluggable());   // slug, path and a unique index

class Equipment extends Model
{
    use \Hata\Resources\Concerns\HasPublicAddress;
}
```

```php
use Hata\Resources\PublicAddress;

// app/Hata/Resources/EquipmentResource.php
public function publicAddress(): ?PublicAddress
{
    return PublicAddress::base(['uk' => 'obladnannia', 'en' => 'equipment'])
        ->fields(['summary'])
        ->description('summary')
        ->image('photo_id');
}
```

The records then live at `/equipment/<slug>` (`/uk/obladnannia/<slug>`), with a list at `/equipment`. A record may
also live at the site's root, beside the pages: `PublicAddress::root()` gives `/<slug>`, and
`base(['uk' => '', 'en' => 'blog'])` puts it at the root in Ukrainian only. The root is one address space: a path
there belongs to one record, a page or yours, and the form refuses a slug another one already holds. A resource at the
root must be translatable and has no list there.

A record's page lists the records filed under it. `filterPublicRecords()` narrows and orders that list by what the
address asks for; the count and the pages follow:

```php
public function filterPublicRecords(Builder $query, Model $record): Builder
{
    return $query->when(request()->boolean('new'), fn (Builder $query) => $query->where('is_new', true));
}
```

Read the address as text a stranger typed: a value it should not hold is left out, never an error. Tell search engines
not to keep such pages in the resource's `publicMeta()`.

After adding `publicAddress()` to a resource that already has records, run `php artisan hata:resources-paths` once to
give them their addresses. The full rules are "Public pages" in [Resources](/hata/reference/resources/).

## Good to know

- The search finds a record by the text the form saved. Records written elsewhere (an import, a public form) are found
  after `php artisan hata:resources-reindex-search`, or Admin → Maintenance → "Rebuild the data search index".
- A resource can be read-only (`readOnly()` returns true), for data you only show. Data that is not in your database
  at all (a JSON file, an API) is shown through a model on an in-memory SQLite table: see "Data that is not in the
  database" in the reference.
- A form that opens for viewing only says "You can view this record but not change it." above it. Where a read-only
  resource changes its records by actions of its own, `getReadOnlyNotice()` returns another line, or null for none.
- An action that is shown only while a record is in some state can go stale: the record moves on after the page was
  drawn. Name `->staleNotificationTitle('The order has already changed')` on it, and the press shows a warning and reads
  the record again instead of answering 403. An action the user may not take is still refused.
- There is no date-time field yet: the generator leaves such columns out and says so.
