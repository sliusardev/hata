# Resources

> The admin address is `config('hata.panel.path')` (env `HATA_PANEL_PATH`, default `admin`); `/admin` in this spec stands for it. Route names stay `admin.*`.

A **resource** puts one of the site's own Eloquent models into Hata's admin: a list, a create and an edit form, a menu
item and four permissions. The table, the migration and the relations are the site's. Hata draws what the resource
class describes and requires no column of its own. Resources stand beside the content types: pages, posts, taxonomies
and blocks stay on `entries`; a resource is for data with real columns and relations (a catalogue, requests sent from
a form, orders). Design: `docs/superpowers/specs/2026-12-07-resources-design.md`; the reasons are decision 89 in
`docs/decisions.md`; the site-facing names are Filament's where they mean the same (decision 94). A page that only shows data (a report, a tool) is a Hata page: [hata-pages](hata-pages.md).

Release 1 (v0.9.0) is the core. Translations, publishing and a trash for a resource's records came in v0.12.0
("Translations, publishing and trash"; design `docs/superpowers/specs/2026-12-10-resource-translations-design.md`,
decision 99). Public pages of resources came in v0.13.0 ("Public pages: declaring" and the sections after it;
design `docs/superpowers/specs/2026-12-11-resource-public-pages-design.md`, decision 100).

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

The model needs an **auto-incrementing integer key**. Nothing else is required of it; translations, publishing and a
trash are switched on by its traits (below). Searching needs the `Searchable` trait and a `search_index` column; media fields need two more lines
on the model (below).

## `Hata\Resources\Resource`

| Method | Meaning |
|---|---|
| `static string $model` | the Eloquent model the resource edits |
| `getModel()` | the model's class (Filament's name): `$model` by default; Hata reads the model only through it, so a resource may resolve it when asked (Hata's `UserResource` returns `Hata::userModel()`) |
| `getUrl(string $name = 'index', array $parameters = [], ?Panel $panel = null)` | the address of one of the resource's pages in a panel: `getUrl()`, `getUrl('create')`, `getUrl('edit', ['record' => $record])` (a model or its key); other parameters go into the query string. A replaced page is at the same address. The panel: the given one, else the current panel when the resource appears in it, else the first panel it appears in ([panels](panels.md)); throws for a resource that is not registered |
| `hasPage(string $page)`, `routeName(string $page)` | whether the page's route is registered, and its name (`admin.resources.<page>`, `admin.<key>.<page>` for a core resource, `admin.content.<page>` for a content type); `routeName()` and `getUrl()` are one `match` on `kind()` (a content type's address takes the key as `resource`) |
| `kind()` | what kind of resource it is (`Hata\Resources\ResourceKind`): `Site` (a site's own, the default), `Core` (one of Hata's own, below) or `Content` (a content type: routed, labelled and given its permissions by content) |
| `key()` | the address segment, the permission group and the label prefix: the kebab plural of the class name without `Resource` (`EquipmentResource` → `equipment`, `QuoteRequestResource` → `quote-requests`); lowercase letters, digits and hyphens |
| `modelLabel()`, `pluralModelLabel()` | the site's `hata_resources.<key>.label` (one record) and `.plural` (the menu item, the list's heading) |
| `navigationIcon()` | a Heroicon name for the menu item, `table-cells` by default |
| `navigationGroup()`, `navigationSort()`, `navigationParentItem()` | the menu group (`data` by default), the order (100) and the key of a parent item (none) |
| `form()` | the form's fields, each named by the model's attribute it edits, grouped in `Section`s where wanted |
| `table()` | the list's columns |
| `filters()` | the list's filters (none by default) |
| `getEloquentQuery()` | the base query of every record the resource reaches (its list, its edit page, a relation manager's table): `$model`'s query by default; a resource adds scopes, conditions and eager loads with `parent::getEloquentQuery()->where(...)` |
| `scopeFor(Builder $query, ?Model $record)` | narrows the queries that choose or check related rows for the record: a relationship `Select`'s choices, its `exists` check and `unique()`. Untouched by default |
| `defaultSort()` | the list's order while the user has chosen none: `[key, 'desc']` by default |
| `perPage()` | 25 |
| `getRecordTitle(Model $record)` | what names a record in headers, confirmations and toasts: the value of `recordTitleAttribute()`, else `#<key>` |
| `recordTitleAttribute()` | the column of a record's title (Filament's `$recordTitleAttribute`): the form's first `TextInput` that is not `numeric()` (in a section too), else null; what the translation chips and the language card read of the other translations, and what the translation picker searches without a search index |
| `saving(Model $record, array $data)`, `saved(Model $record)`, `deleting(Model $record)` | hooks, inside the save's or the delete's transaction |
| `deletionDenial(Model $record, HataUser $user): ?string` | why Delete, although offered (`can('delete')`), cannot go through: a translated text, or null (default). The delete dialog (the list's row Delete and the edit page's) shows it with no confirm button, and `DeleteRecord` and `ForceDeleteRecord` refuse with it (`ProtectedActionException`; Empty trash and the prune do not ask it). Asked only for the record whose dialog is open and on the delete, so it may run a query: `RoleResource` counts the role's users |
| `readOnly()` | the resource only shows its records (below); false by default |
| `getReadOnlyNotice()` | the line over a form that opens for viewing only, or null for none; "You can view this record but not change it." by default |
| `can(string $action, HataUser $user, ?Model $record = null)` | whether the user may `view`, `create`, `edit` or `delete`: the permission `<key>.<action>` by default; a site narrows it here |
| `allows(...)` (final) | what Hata asks before it shows or takes an action: `can()`, and only `view` on a read-only resource, even for a super admin |
| `getPages()` | Livewire components that replace Hata's `index`, `create` or `edit` page, or `false` to do without `create` or `edit` (below) |
| `getTabs()`, `getDefaultActiveTab()`, `$automaticTabs` | the list's tabs: an override map over the built-in ones, the tab it opens on, and whether the built-in ones are there (true); "The list", "Tabs" |
| `getHeaderWidgets()`, `getFooterWidgets()` | widgets over and under the list (Filament's names), each told the list's active filters as `$tableFilters`; none by default ("Header and footer widgets") |
| `getCreateHeaderWidgets()`, `getCreateFooterWidgets()` | widgets over and under the create page; they get no record |
| `getRecordHeaderWidgets()`, `getRecordFooterWidgets()` | widgets over and under the edit page, each given the record as `$record` (Hata's names: Filament has them on its own edit page class) |
| `getHeaderWidgetsColumns()`, `getFooterWidgetsColumns()` | the columns of the header and footer grids of all three pages: 2, a number (from `lg`) or per breakpoint |
| `cluster()`, `slug()` | the cluster the resource is a tab of (a `Cluster` class, null by default) and its segment there (`key()` by default): "Resources in clusters" |
| `activatesClusterMenu(Request $request)` | whether its cluster's menu entry is current on a page beyond its own routes (false; must not query): "Resources in clusters" |
| `createLabel()` | the label of a control that leads to its create page beside others (a group's create control): "Add" by default |
| `recordResource(Model $record)` | the resource that owns the record's rules: `$this`; a group's member ("Resource groups") |
| `isGroup()` (final) | whether it is a `ResourceGroup`, which the consumers acting on data skip |
| `maxContentWidth()`, `contentAlignment()` | the width (`'full'`, `'3xl'` … `'7xl'`, `'screen-2xl'`) and the alignment (`'left'`, `'center'`) of the resource's list and forms, replaced ones too; null (the default) takes the panel's `hata.panel.max_content_width`/`content_alignment`, else the page's own: the list full, a form with a side column `7xl`, one without `3xl` ([admin-extensions](admin-extensions.md), "Content width and alignment") |
| `contentWidth(string $natural = 'full')` (final) | the resolved width for `<x-hata::admin.content :width>`; a replaced page passes its own width (`'7xl'`) |
| `isTranslatable()`, `publishes()`, `trashes()` (final) | whether the model uses `Translatable`, `Publishable`, `SoftDeletes` (read once per resource instance; "Translations, publishing and trash") |
| `permission(string $action)` | `"<key>.<action>"` |
| `target()` | `resources.<key>`, the resource's own target in the list and form registries |
| `targets()` | every target the resource's list, form and registries answer to, its own first: `[target(), 'resources.*']` by default |
| `isAvailable()` | whether the resource's pages are open: false hides its menu item and answers 404 on its pages and actions (a content type switched off in Site settings); true by default, read in memory |
| `treeRelation()` | the relation that files the records in a tree, or null for a flat resource: by default the `nestedIn()` relation of the registered public address |
| `addressPlacement()` | where the form draws the record's address: `'title'` (default), a full-width field right under the title in the main column; `'aside'`, the Address card in the side column; `'modal'`, the same card in a flyout opened from a header button (an item of "⋮" on a phone); `'menu'`, the same flyout opened from an item of the header's "⋮" on every width (v0.32.0) ("The form", "The address", "Side cards in a dialog") |
| `publicationPlacement()`, `languagePlacement()` | where the form draws the Publication card (a form that publishes) and the language card (a translatable resource on a multilingual site): `'aside'` (default), in the side column; `'modal'` or `'menu'`, as for the address (v0.32.0; "Side cards in a dialog") |
| `hasPublicPages()` | whether the resource was registered with a public address: its saves and Address card go through `ResourcePaths` ("Public pages: slugs, paths and redirects") |
| `publicAddress()` | how the records are addressed on the public site (`Hata\Resources\PublicAddress`), or null: no public pages (the default) |
| `addressScope(Builder $query)`, `ownsRecord(Model $record)` | for several public resources on one model: narrow a query of the table to this resource's records (nothing by default), and tell whether a record is this one's (true by default); both overridden, and agreeing, or a second public resource of the model is refused ("Public pages: declaring") |
| `pathIndex()` | the columns of the table's unique path index a duplicate-path refusal maps to `slug`: `(locale, path)` translatable, else `(path)`; `(type, locale, path)` for a content type |
| `hasPublicList()` | true: the bare base lists the records; false answers 404 there and leaves the list out of the sitemap (no list at the root either way) |
| `hasPublicPages()` (final) | whether the resource registered with an address (`Resources::address()`) |
| `getPublicEloquentQuery()` | the base of everything public (the router, the lists, the sitemap): the model's query, `public()` when `Publishable`, without trashed; not `getEloquentQuery()`, which may depend on the signed-in user |
| `getPublicListQuery()`, `getPublicChildrenQuery($record)`, `getPublicRecordsQuery($record)` | what the bare base lists (the roots of a tree, else every public record), a record's tree children (none without a tree) and the records of the first resource `under()` it filed directly under the record (null without one) |
| `publicPerPage()` | 24, the page size of the public lists |
| `template($record)`, `listTemplate()` | a view chained before Hata's for a record's page and for the list; null by default |
| `publicViewData($record)`, `publicListViewData()` | extra variables for those views (`[]`) |
| `publicMeta($record, PageMeta $meta)` | changes the record page's head after Hata filled it (nothing by default) |
| `slugFor($record)` | the slug of a record saved without one: `Slugs::from(getRecordTitle(), <the record's language>)` (the site's default on a resource without translations) |
| `inSitemap()` | true: the base's list and the public records are in `sitemap.xml` ("Public pages: the sitemap") |
| `getPublicPages()` | invokable controllers or full-page Livewire components that replace the `show` or `list` public page (none) |
| `getPublicUrl($record, ?string $locale = null)` | the address "View on site" opens in the admin (the edit page's header, the list's "⋮" menu) and a menu's `record` link leads to (with the visitor's `$locale`; [blocks](blocks.md), "Menus and links"), or null for none: by default the record's public address (`Resources::urlOf()`, in its language, else `$locale`, else the default one) when the resource has public pages, else null; a site whose pages come from its own route returns it (`route('equipment.show', $record)`), shown as "View on site" whenever it returns one ("View on site" below). Called once per list row: no query |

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
  - a model whose key is not an auto-incrementing integer (ULID and UUID keys are a known limit). The checks that build
    a model (its key, the `BelongsTo` that `under()`, `nestedIn()` and a shared `Select` name) are left out on a web
    request of a production site, as the bases' are (`PublicSources::checksBases()`): the code has met them in
    development, in the suite and in the deployment's Artisan commands;
  - a key another resource has, or that is already a permission group (a content type's, a page's, Hata's own such
    as `users`);
  - a searchable column or field on a model without `Searchable` (the message names the migration line);
  - a sortable column that reads a related row (`category.name`);
  - a field with a method that does not apply to a resource (`Field::problemIn(FormPlace::Resource)`, decision 97):
    a `Link`, `MenuItems`, a `Repeater` with a `Link` or a `Builder` with a `Link` in a block or its rows (their editors
    resolve content records; the message names the block), `translatable()`
    (`ResourceRegistrationException::methodNotApplicable()`: `The field [code] of the resource [machines] uses
    translatable(): only a theme setting or a page form may (a value per content language). Remove translatable().`);
  - a `shared()` field on a model without the `Translatable` trait (`The field [code] of the resource [machines] is
    shared(), but its model [App\Models\Machine] has no translations: add the Translatable trait and
    $table->translatable(), or remove shared().`), on a `Repeater` or a `Builder` (with or without `relationship()`: its rows belong to
    each translation; a relationship's rows are shared with `sharedByTranslations()`), or on a relationship `Select` whose related model is `Translatable` (each translation points at
    the record of its own language);
  - a relationship `Repeater` whose rows hold a kind that is not a scalar one, or a `Placeholder`, or a row field with
    `aside()` or `disabled()`;
  - a `Placeholder` with neither `content()` nor `blade()` (an `InvalidArgumentException`);
  - a `getPages()` entry other than `index`, `create` and `edit`, or one without a component;
  - a `getPublicPages()` on a resource without `publicAddress()` (`publicPagesWithoutAddress()`: the pages could
    never be reached), an entry other than `show` and `list`, or one that is not an invokable class or a Livewire
    component;
  - a public address (`ResourceRegistrationException::publicPages()`: `The public pages of the resource [gadgets] cannot
    be registered: …`) whose base is not one slug, or is reserved (`ReservedSlugs`: a route's first segment, a language
    code or variant) or held by a public source (a content type's base, another resource's through the `resources`
    source, a module's), in any language (checked through `PublicSources::assertBasesFree()`, once for all of the base's
    languages; on a production web request no base is checked, `PublicSources::checksBases()`: the code has met the
    checks in development, in the suite and in the deployment's Artisan commands); an `under()` naming a class that is
    not a resource, a resource without public pages, one not registered yet (register the parent first), or forming a
    cycle; a translatable resource under one that is not, or the other way round; an `under()` or `nestedIn()` relation
    that is not a `BelongsTo` to the parent resource's model or to the same model (the relation method must declare its
    return type as `BelongsTo` or a subclass, read by reflection before it is ever called, so a name such as `save` or
    `restore` is refused without running); a model without `HasPublicAddress`; a form that declares a field `slug` or
    `path` (Hata fills them); a `fields()` name the form does not declare; a model that already has a resource with
    public pages (`ResourceRegistrationException::modelAlreadyPublic()`: a record has one address, and the model's
    hooks keep it in the first resource's address space; a second, admin-only resource of the model is fine).
- The registry's public readers, in memory: `address($resource)` (the address checked and kept at registration; the
  hooks and the public side read it, never building it again), `publicResources()` (with an address, in registration
  order, so a parent before the resources under it), `baseOwner($resource)` (itself, or the top of its `under()` chain,
  whose base its addresses share), `sharingBase($resource)` (the owner first, then every resource under it in
  registration order: one address space), `publicBases($locale)` (the bases held in the language) and `byClass($class)`
  (the registered resource of exactly that class). Every base is reserved at the root in its own languages
  (`ResourcePaths::isReserved()`, `PublicSources::isBase()`), so no page or root record can take it. A content type
  registers through the same `register()` with its own check (`Resources::checkContentAddress()`: one public resource
  per type on `entries`, never `under()`; its base's format is checked by `ContentType::assertValidBases()`).
- A resource's relation managers (`getRelations()`, and a module's `Hata::relations()`) are checked when the resource is
  first used, not at registration ("Relation managers"), so a related resource may register later, from another
  provider.
- Each resource registers its permissions (`view`, `create`, `edit`, `delete`; `view` alone for a read-only one; `export` too with an
  exporter, [exports](exports.md)) with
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
- A plain `Repeater`'s row field is `hata_resources.<key>.fields.<name>.fields.<sub>`, a `Builder`'s block kind
  `hata_resources.<key>.fields.<name>.blocks.<block>.label` and a block's field `….blocks.<block>.fields.<sub>`; the
  list's own label is then the group's `label` line ([forms](forms.md), "Labels").
- A column's and a filter's label is `hata_resources.<key>.fields.<name>` (a related column or a count: the
  relation's name), unless it sets one.
- A `Section` is labelled by the key it is made with.
- A `Placeholder`'s heading is its `label()`, else `hata_resources.<key>.fields.<name>` when that line exists, else none.
- A relation manager's tab is `$title`, else `hata_resources.<owner key>.relations.<relationship>.label`, else the
  related resource's plural, else the relationship made readable.
- A relation manager's own `form()` and `pivotForm()` (and the attach/associate select) are labelled by the field's
  `label()`, else `hata_resources.<owner key>.relations.<relationship>.fields.<name>` (the relation's own line, so a
  site can name a field differently under one relation), else, with a related resource, its
  `hata_resources.<related key>.fields.<name>`, else the headline of the field's name (`serial_number` → "Serial
  Number"), never a raw key. A `Placeholder` there reads the same two lines, else has no heading.

**A package's resource** names its translation namespace once, and every key above is read from the package's files:

```php
public function translationPrefix(): string
{
    return 'hata-shop::';   // hata-shop::resources.<key>.*, hata-shop::permissions.*
}
```

It covers the labels of the resource, its fields, columns, filters, actions, rows and relation managers, and of the permissions
the resource registers (`hata-shop::permissions.groups.<key>`, `….items.<key>.<ability>`). A key a `Section`, a `Tab` or a
`label()` is given is written in full. `translationKey('fields.name')` gives a line's full key. The default, `''`, is the
site's files. A content type has the same method ([content](content.md)); the actions and relations of the types Hata ships
(`hata::`) stay the site's `hata_resources.<key>.*`. A site changes one line of a package as Laravel has it, in
`lang/vendor/hata-shop/<locale>/resources.php`.

The file is `hata_resources.php`, not `resources.php`: Laravel reads a key without a dot (`__('Resources')`) as a whole
group file, so a site file named like a plain label would turn that label into an array. Hata draws its labels through
`VendorTranslations::label()`, which falls back to the text when `__()` returns an array.

## Fields

The fields are `Hata\Forms\Components\*`, named as Filament's form components: `TextInput` (with `numeric()` or
`integer()` a number), `Textarea`, `DatePicker`, `Toggle`, `Select`, `ColorPicker`, `RichEditor`, `MediaFile`, `Gallery`,
`Repeater`, `CheckboxList` and `Placeholder`, grouped with `Section`, and the relationship fields below. Every kind, its
methods, its stored value and its rules, the common API (`label()`, `helperText()`, `default()`, `placeholder()`,
`disabled()`, `required()` (a closure per operation too), `dehydrated()`, `dehydrateStateUsing()`, `rules()`,
`searchable()`, `aside()`), `TextInput::password()` and `confirmed()`, `Section`, `Placeholder`, the `RichEditor` buttons and a site's own field kind: [forms](forms.md). What is
the resources' own:

- A field's name is the model's attribute; `SaveRecord` writes the declared fields with `forceFill`, nothing else from
  the request. `Gallery`, a plain `Repeater` and a `Builder` hold a list, so their column is JSON with an `array` cast on the model.
- **A field in a JSON column** is named `column.key` (`TextInput::make('specs.color')`, as Filament addresses JSON
  attributes); the model casts `column` to `array`. Its state is nested (`data.specs.color`, and so are its rules and
  errors); the form reads `data_get($record->specs, 'color')` (`ResourceForm::modelValue()`), and a save writes the
  column whole: what the record holds with each declared key set (`ResourceForm::dehydrate()`), so a key the form does
  not declare (`specs.legacy`, one a site removed from its form) is kept. `ResourceForm::storageColumn($field)` is the
  part before the first dot (the whole name without one). The shared sync, the change check, the copy a translator
  without `edit` takes and `LinkTranslation`'s copy work on the column: a column that holds a `shared()` field is
  synced whole, so every field in it must be `shared()` (a column mixing shared and per-translation fields is refused
  at registration, `ResourceRegistrationException::mixedSharedColumn()`), and an editor's new translation starts that
  column from its source's (`ResourceForm::onColumnsOf()`), so undeclared keys survive on the whole group. Media usages (`MediaUsage` field `specs.photo`, which `forgetMedia()` empties inside the column) and the
  search index follow the declared fields. A `unique()` one compares its JSON key (`specs->code`).
- `Link`, `MenuItems`, a `Repeater` with a `Link` in its rows and a `Builder` with a `Link` in a block are refused when the resource registers (no record
  picker on a resource's form), and so are `shared()` and `translatable()`, which mean nothing on a resource.
- `default()` fills the create page (and a relationship `Repeater`'s new row); the edit page shows the stored value.
- `disabled()` (or `disabled(fn (?Model $record, ?FormContext $context) => …)`, `$record` null on the create page) draws
  the field disabled (a media field as its read-only list, a relationship `Repeater` without its row actions) and
  `SaveRecord` never validates it nor takes it from the request: a saved record keeps its stored value, a new one gets
  the field's `default()` (else nothing is written, so the column's own default applies). A forged value is ignored. A
  `shared()` one of a new translation has the group's value instead ("Saving translations", shared values).
- `unique()` (`TextInput`): no other record of the model may hold the value as it would be stored (after
  `dehydrateStateUsing()`, so a lowercased e-mail is checked lowercased; the record itself excepted), through
  `scopeFor()`.
- `required(fn (string $operation) => $operation === 'create')` is required on the create page only (`$operation` is
  `'create'` or `'edit'`, from the form's `FormContext`); `dehydrated(fn (?string $state) => filled($state))` leaves
  the stored value when the input is empty (`password()`'s own default), and `dehydrateStateUsing()` changes the value before
  `forceFill` (a lowercased e-mail). A `TextInput::password()` never shows the stored value; `confirmed()` adds
  `data.<name>_confirmation`, never written ([forms](forms.md), "TextInput").
- `CheckboxList::make('tags')->relationship()` sets a `belongsToMany` relation: the checked keys are synced into the
  pivot table after the record is saved, or handed to `saveRelationshipsUsing()`; a disabled option
  (`disableOptionWhen()`) keeps its stored state whatever the request sends ([forms](forms.md), "A relationship
  `CheckboxList`").
- `aside()` draws a field in the side column; inside a `Section` it is ignored (send the section aside).
  `Section::make($labelKey)->schema([...])` only arranges the form: its fields are the resource's fields as if they
  were listed one by one.
- `searchable()` (on a `Select`: `searchableInList()`, since a `Select`'s `searchable()` is its dropdown's search,
  decision 98) needs the `Searchable` trait on the model (else the resource is refused) and writes the value into
  `search_index` ("The search index", below). A `Select` (a relationship one in select mode too) of more than 7
  options searches in its dropdown on its own, in the browser: no request, no query ([forms](forms.md), "Select").
- A field's view gets `$field`, `$model` (`data.<name>`), `$readOnly`, `$images`, `$locale`, `$fieldLabel`, `$record`
  (null on the create page) and `$context` (the form's `FormContext`).
- A `RichEditor`'s buttons also decide what it stores: markup of a button the field lacks is stripped on save
  ([forms](forms.md), "RichEditor").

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
  Trashed related records are never offered; the key the record already stores passes `exists` even when that record
  is in the trash (only a new choice must be a live record), and its name is still shown, marked "in the trash"
  (`resources.belongs_to.trashed`): a select offers it as an extra choice (one more query, only when the stored value
  is not among the choices), a search dialog's closed field reads it with the name.
- Between translatable models (both `Translatable`) the choices, the search and `exists` keep to the record's language,
  applied by Hata itself, not through `scopeFor()`; for a new record the language chosen on the form (the record given
  may be an unsaved model with its `locale` set; `modifyQueryUsing()` and `scopeFor()` still get null for it). From a
  model without translations to a `Translatable` one, every language is offered and each label ends with its code
  (`Drill (EN)`). When such a select has no record in the form's language, a note under it says so ("No <related
  resource's plural label> in <language> yet", `resources.belongs_to.empty_language`) with a link to the related
  resource's create form in that language for a user who may create one (`ResourceFormPage::relatedEmptyHint()`; no
  query beyond the choices; not on a read-only form or a field searching in a dialog).
- The create page takes no value from the query string: a record created for a parent from its relation manager is
  tied to it through `?return=` ("Relation managers", "Pages mode"), its foreign key set by `SaveRecord` and its field
  left out.

### A relationship `Repeater`: rows

`Repeater::make('specs')->relationship()->schema([...])` edits the rows of the `hasMany` relation `specs` inside the
parent's form (`relationship('specs')` names the relation when the field is named otherwise), with the look of the
repeater. `Repeater::relationship()` returns an internal `Hata\Forms\Components\Relationships\HasManyRepeater`
carrying what was set on the repeater before it. The rows are saved with the parent, in the same transaction: new rows inserted, changed ones updated,
removed ones deleted.

- Sub-fields are the scalar kinds: `TextInput`, `Textarea`, `DatePicker`, `Toggle`, `Select` (not a relationship
  one), `ColorPicker` (`HasManyRepeater::SUB_FIELDS`), and a site's or a module's own kind of field, whose view has a
  line of the row to itself (v0.51.0).
- `orderColumn('position')`: the child's column that keeps the rows' order (`sort` when none is named); a drag
  rewrites it.
- `reorderable(bool $condition = true)` (Filament's name, on by default): the rows drag by their handle (the shared
  drag, [admin-extensions](admin-extensions.md), "Drag to reorder") and move with up and down, all through the field's
  `reorder` row action (`ResourceFormPage::fieldBuiltIns()`: `add`, `delete` and `reorder` in the runner's `field`
  placement, a row named by its index; changed by the repeater's `addAction()`, `deleteAction()`, `reorderAction()`);
  `reorderable(false)` draws neither and hides `reorder` (a forged call is a 403). A read-only form has none of them
  (a 404). Nothing is stored before Save.
- `minItems(n)` (v0.42.0): the fewest rows (none unless set), given before or after `relationship()`; the error stands under the
  rows (`children.<relation>`). A new record then needs its rows from code too; a save of a stored record that does not
  name them keeps what it has, and a translation joining a group with shared rows needs none of its own.
- `maxItems(n)`: the most rows the form takes (100 unless set).
- A row's sub-fields sit side by side, as many to a line as the row itself has room for (about 11rem a field, a
  container query): six of them are one line, two lines of three, three of two, or on a phone one under another.
- A row keeps its element across a move (keyed by its id), and its sub-fields are keyed by its place too: their
  inputs bind to the row's index, so a moved or shifted row's inputs are made anew at its new place and show its own
  values.
- A row's id only finds a child of the record being saved; the foreign key and the order column are set by Hata.
- **`unique()` on a `TextInput` of the rows** (v0.41.0: a variant's `sku`): no other row of the form (case ignored) or of
  the related table may hold the value; the error stands on the row's field. The rows removed in the same save do not
  count, since they are deleted before the others are written; two rows cannot exchange values in one save. One query per
  such field. A copied record (Replicate, a translation's copy) starts with it empty. Give the column a unique index too.
- A removed row that other rows still point at (a foreign key refuses the delete) is kept, and the save stops with
  the error `rows_in_use` under the rows. Nothing is saved.
- **Removing a row deletes it with a query**, not through the child model: the child's model events and a
  `beforeDelete()` hook do not run.

#### Rows shared by the translations (v0.41.0)

`sharedByTranslations()` gives the rows to the group of translations instead of one record: a product's variants and
their prices are entered once and seen from every language.

```php
// the model: keyed by the group's column on both sides
public function variants(): HasMany
{
    return $this->hasMany(Variant::class, 'product_group', 'translation_group');
}

// the resource
Repeater::make('variants')->relationship()->sharedByTranslations()->schema([...])

public function allowsTranslationRegrouping(): bool
{
    return false;
}
```

- **Checked when the resource registers** (`ResourceRegistrationException`): the model is `Translatable`, the relation's
  local key is its group column, and `allowsTranslationRegrouping()` is false, since a record that left its group would
  lose the rows. The child's column has the group column's type (`$table->ulid('product_group')->index()`) and no
  foreign key: the group is not one row.
- **A new translation**, empty or a copy, opens with the group's rows, ids included, and saving updates them; their ids
  are accepted though the record is new (`ResourceForm::rules()` reads the context's source).
- **A user who may not edit the source** of a new translation sees the rows locked, as `shared()` fields are, and
  `SaveRecord` leaves them alone whatever the request holds. On a saved record the right is its own `edit`.
- A save that may write the rows locks the group's records first, as one of `shared()` values does, and so does every new
  translation, whoever saves it; a delete for good locks them too. A new translation whose source was deleted meanwhile
  is refused.
- **A page opened earlier never puts old rows back**: rows left as the form read them are not saved, and rows changed on
  the page and meanwhile elsewhere (another language in another tab) are the error `rows_changed` under them
  (`SharedRows::fingerprint()`, `SaveRecord`'s `$rowsSeen`). A save from code that gives no `$rowsSeen` writes the rows
  it holds. An ordinary relationship `Repeater` keeps the last save.
- **Another resource over the same table**, which does not show the rows, guards them too: its deletes and the prune take
  them with the group, and linking and unlinking there are refused (`fixed`).
- **Replicate** inserts copies of the rows into the new record's own group.
- **The rows go with the group's last record** deleted for good (`Hata\Support\Resources\SharedRows`: a delete without a
  trash, "Delete forever", emptying the trash and the prune), without the child's model events. A translation in the
  trash still counts. A record deleted past Hata's actions (a model's own
  `delete()`, a relation manager without a related resource) leaves its rows to the site.
- On a site with several content languages a line under the rows says they are the same in every language.

## Relation managers

A table of a record's related records under the record on its edit page (Filament's relation manager): a
`Hata\Resources\RelationManagers\RelationManager` class per relationship, listed by the parent's resource.

```php
class EquipmentRelationManager extends RelationManager
{
    protected static string $relationship = 'equipment';
}

// in the parent's resource
public function getRelations(): array
{
    return [
        EquipmentRelationManager::class,
        RelationGroup::make('hata_resources.categories.groups.parts', [PartsRelationManager::class, SpecsRelationManager::class])->icon('cube'),
    ];
}
```

That is a whole manager when the related model has a resource: its table (columns, filters, record actions) is that
resource's, and its built-in actions create, edit and delete the related records in a slide-over or on the related
resource's own pages ("Actions", "Modes").

`php artisan hata:relation-manager Equipment parts` writes `app/Hata/Resources/EquipmentResource/RelationManagers/PartsRelationManager.php`
and adds it to `EquipmentResource::getRelations()`; `--attach` scaffolds a many-to-many manager's `pivotForm()`, `--form`
an own `form()` and `table()` ([package](package.md), "Commands").

**Declaring** (Filament's names; instance methods, as Hata's `Resource` has them):

| Member | Meaning |
|---|---|
| `protected static string $relationship` | the relation method on the parent model: `hasMany`, `morphMany`, `belongsToMany`, `morphToMany` or `hasManyThrough` (`RelationKind`) |
| `static prepareModel(Model $model): void` | called before the relation is first read: a manager that brings its relation with it gives it to the model here (`resolveRelationUsing()`), as `RecordMessagesRelationManager` does ([inbox](inbox.md)) |
| `protected static ?string $relatedResource` | the related resource's class; null finds it by the related model (`Resources::forModel()`). A content type or a resource group (which share `Entry`) is named here |
| `protected static ?string $title`, `$icon` | the tab's label (a translation key or text; else the site's `hata_resources.<owner key>.relations.<relationship>.label`, else the related resource's `pluralModelLabel()`, else the relationship made readable) and Flux icon (else the related resource's `navigationIcon()`) |
| `protected static ?string $recordTitleAttribute` | the attribute that names a related record (else the related resource's title) |
| `protected static bool $showsCount = true` | whether the tab's badge is the count; `getBadge(Model $owner): ?string` gives another badge |
| `protected static bool $automaticTabs = true` | as a resource's: false makes `getTabs()` the whole list |
| `protected static bool $hidesInverseRelation = true` | leaves out the column and filter that point back to the parent ("The table") |
| `table(): array` | columns; empty takes the related resource's (its `table()` and a module's columns on `resources.<related key>`) |
| `filters(): array` | filters; empty takes the related resource's |
| `defaultSort()`, `perPage()` (10), `emptyStateHeading()`, `emptyStateDescription()`, `emptyStateIcon()` | as a resource's; `defaultSort()` null orders by the related resource's default (`applyDefaultSort()`), else the newest first |
| `getTabs()`, `getDefaultActiveTab()` | the manager's own tabs over its table ("Tabs"), the open one in its own state |
| `modifyQueryUsing(Builder $query): Builder` | narrows the relation's records (the list, its tabs' counts and the tab's count) |
| `isReadOnly(): bool` | true for `hasManyThrough` |
| `canViewForRecord(Model $owner, HataUser $user): bool` | whether the tab shows: `view` or `edit` on the parent, and `view` on the related resource when there is one |
| `form(): array` | the slide-over's own form (`FormPlace::RelationManager`); empty takes the related resource's. Declaring it opens every record in the slide-over ("Modes") |
| `pivotForm(): array` | a many-to-many relation's pivot fields, beside the form on attach, create and edit (state in `pivot`, errors `pivot.<name>`) |
| `getHeaderActions()`, `recordActions()`, `bulkActions(): array` | the override maps of the built-in actions per placement, and the actions the manager adds ("Actions") |
| `protected static ?string $mode` | `'modal'` or `'pages'` forces the mode; null (the default) lets the rules decide ("Modes") |
| `protected static bool $automaticActions = true` | false drops every built-in action: only those the maps add remain |

**`Resource::getRelations(): array`** lists manager classes and `RelationGroup::make($label, [A::class, B::class])->icon()`
in tab order (a group: one tab, its members a segmented control under it, its badge the sum of their counts).
`hasCombinedRelationManagerTabsWithContent(): bool` (false) makes the form the first tab, labelled
`getContentTabLabel()` (the record's `modelLabel()`); `getContentTabPosition()` `ContentTabPosition::After` (Filament's
name; `Before` by default) makes it the last one: the page then opens on the first manager, the form's tab is
`?relation=` with no value, and a record just created opens on it. A module adds a manager to any resource with
`Hata::relations('machines')->add(OrdersRelationManager::class)` (a class or a `RelationGroup`) and removes one by its
relationship with `->remove('orders')` (admin-extensions).

**Checks** (`RelationManagerRegistry`, when the resource is first found, `Resources::find()`; no query): each entry is
a `RelationManager` (a group holds at least one), its relation exists on the parent model and is of a kind above, a
relationship is listed once, a related resource named in `$relatedResource` is registered and of the relation's model,
a manager does not declare its own `form()` or force the dialog (`$mode = 'modal'`) over translatable records (they are
created and edited on their resource's pages) nor force it over a related resource holding what only its form page saves
(a group, a relationship `Repeater` or `MenuItems`, form cards: `RelationManagerMode::onlyItsPagesSave()`), one that
forces pages has a related resource, and `$mode` is null, `'modal'` or `'pages'` (`'none'` or a typo is refused, naming
the fix). Each refusal is a `ResourceRegistrationException` naming the manager's relationship and the resource.

**Forms, on the manager's first request** (its `mount()`, before any slide-over opens): its own `form()` is built at its
place (`FormPlace::RelationManager`), and a `pivotForm()` at `FormPlace::RelationPivot`, which refuses rows (`Repeater`,
`Builder`), files, links, `translatable()`, state hooks and a server search (`getSearchResultsUsing()`: the pivot form
runs no field code), and a pivot field whose column the relationship does not read (`withPivot()`); a `pivotForm()` on a
relation that is not a many-to-many is refused too. Each refusal is an `InvalidArgumentException` naming the field.

**On the edit page** (`ShowsRelationManagers` on `ResourceFormPage`; never on the create page or for a record in the
trash). Below the form, the full width of both columns: a tab bar (Hata's own markup; Flux's tabs are Pro), one tab per
manager or group the user may see, each with its icon and badge; with one tab and no combined form a heading (icon,
title, count) instead. The open tab is `?relation=<relationship>` (a group's: its open member's); none, or one the user
may not see, opens the first (the form's, when combined); the first tab stays out of the address, as a list's default
tab does. In combined mode the tab bar stands under the header and the
form is hidden in the browser on another tab, never unmounted, so its unsaved values and the leave-page warning stay;
the header's Save and the sticky bar show on the form's tab only. The record's header and footer widgets stay where they
are.

- Only the open manager's component is mounted, lazily (the placeholder: the table's shape), right after the page.
- **Counts:** one query on the parent for every manager that shows one (a `withCount` each, aliased
  `hata_relation_<n>`), over the same constraints as the manager's list.
- An edit page without managers reads, binds and draws nothing of them: no query, no component, no `?relation=`.

**Which records.** The manager's query (`getRelationshipQuery()`) is the relation's query (the related model's columns
alone on a pivot or through relation), narrowed by the related resource's base query (its `recordQuery()`: the panel's
scope; a group's over the members the user may view) and then `modifyQueryUsing()` (`RelationQuery`). The base is
taken with its global scopes applied: its where constraints are merged in one nested group, so an `or` in them cannot
widen the relation, and the relation's query drops its own global scopes, which the base then holds. A base that
narrows by a join, a union or a grouping cannot be carried and is refused at first use (a `LogicException` naming the
manager and the related resource; narrow with where constraints, or the manager with `modifyQueryUsing()`). In the
count of a self-relation, which Laravel runs over an aliased table, the base's constraints qualified by the table are
requalified by the alias (a raw where keeps what it says), inside nested groups and the subqueries of `whereHas()` and
`whereExists()` over another table or an alias; a subquery over the related table itself, unaliased, cannot be told
from the outer query and is refused (a `LogicException` naming the manager and the related resource). A row action's record is found in that same query (else the
"record gone" toast).

**The table.** The related resource's declared columns, filters and record actions and a module's entries on
`resources.<related key>` (and a content type's own targets), but never Hata's generic list entries of `resources.*` and
`content.*` (Edit, Delete, publish, restore, the status and removal columns): the manager's own actions replace them. On a
`hasMany` or `morphMany` manager the column and the filter that point back to the parent (in a maker's machines,
`maker.name` and the maker filter, or one named by the foreign key) always show the same parent and are left out
(`RelationEntries`): the inverse is a relation of the related model declared with a `BelongsTo` (or `MorphTo`) return
type over the manager's foreign key (and morph type); a method without that return type is never called.
`protected static bool $hidesInverseRelation = false` keeps them (Hata's name: Filament's `$inverseRelationship` names
the inverse relation for another purpose).
Everything is compiled under the manager's target `relations.<resource key>.<relationship>`, so a module adds, changes
or removes columns, filters, actions and tabs there or under `relations.*`. The first column links to the related
record's edit page in the current panel, with `?return=` as the `edit` action's link, for a user who may view it (a
group's row: its member's). Search reads the
related model's search index (`Searchable`, `HasSearchIndex`); search, sort, filters, the page and the open tab stay in
the component's state, out of the page's address. `ListContext::$relation` (`RelationContext`: `owner`,
`ownerResource`, `relationship`) tells a column or action it is drawn in a manager; `ListContext::$resource` is the
related resource.

**The component.** `RelationManager` is a Livewire component (`HandlesRecordTable`, `HasListExtensions`, `HasListTabs`,
`InteractsWithTable`, `InteractsWithPanel`, `WithPagination` without the address), mounted with the parent's key and its
resource's key, both locked. Every request (the first and each update) reads the parent again through its resource's
`recordQuery()` (404 when it is gone, outside the query, in a resource that is not there, not in the component's panel,
or that does not list the manager) and checks `canViewForRecord()` (403). It is one of `BrowserCalls::BASES`: the browser
calls only the table's actions (sort, filters, pages), the action runner's (`mountAction`, `callMountedAction`,
`unmountAction`, `mountedActionStep`: header, record and bulk actions, its slide-over's Submit and Cancel included)
and the form's calls of its slide-over (`searchFormSelect`, `searchRelated`, the rows' and the checkbox lists' calls).

### Actions

Each manager starts from the built-in actions of its relation (`AutomaticActions`: Hata's ready actions set up for the
manager), each with its permission:

| Relation | Header | Record | Bulk | Optional (off until the map says `true`) |
|---|---|---|---|---|
| hasMany, morphMany | `create` | `edit`, `delete` | `delete` | `associate` (header), `dissociate` (record, bulk) |
| belongsToMany, morphToMany | `attach`, `create` | `edit`, `detach` | `detach` | `delete` (record, bulk) |
| hasManyThrough | none | none | none | none |
| a related model with a trash | | trash tab: `restore`, `forceDelete` | the same | |

Header actions are buttons at the right end of the table's toolbar row, beside the search and the filters (the row is
drawn for them alone when there is neither; on a narrow screen they wrap under the search), the tab row above holding
only the tabs (at the full button size, as the search and filters beside them); record actions are the rows' (`⋮`)
and bulk actions the selection bar's, all on the action runner (`InteractsWithActions`), built by one pipeline as a
resource's (`ActionList::compile()`: the built-ins, the manager's map, then the registries), with the related
resource's own unkeyed record and bulk actions after the manager's, so a module changes or removes them with
`Hata::recordActions('relations.machines.parts')->remove('delete')` or adds to every manager with
`Hata::recordActions('relations.*')`, and its header with `Hata::headerActions('relations.*')`. `delete`
runs the related resource's `DeleteRecord` (its hooks, its refusals, the trash), `restore` and `forceDelete`
`RestoreRecord` and `ForceDeleteRecord`; without a related resource the model's own `delete()`, `restore()` and
`forceDelete()`, all the selected records in one transaction (a record still in use, an integrity constraint, rolls the
others back and is named in a danger toast; any other database error stays one). `detach` removes the pivot rows and
`dissociate` sets the foreign key (and morph type) to null, in one transaction: the records stay; a key that cannot be
null is refused with "cannot be left without a parent". Every change dispatches `hata-relations-changed`, on which the edit page reads its tab badges again. The
other way, an action of the edit page that changes what a manager lists dispatches `hata-relations-refresh` from its
`$livewire`, and the open manager reads its records again. The
name of delete for good is `forceDelete`, as on a resource's trash tab (names are camelCase).

**The override maps** (Filament's names, as a resource's): `getHeaderActions()`, `recordActions()` and
`bulkActions()`, one per placement:

```php
public function getHeaderActions(): array
{
    return [
        'associate' => true,                                                   // an optional one, on
        'create' => fn (CreateAction $action) => $action->label('Add a part'), // changed
        Action::make('import')->action(fn (Model $owner) => ...),              // added: its closures get the parent
    ];
}

public function recordActions(): array
{
    return [
        'dissociate' => true,
        'delete' => false,                                            // the row's Delete off (the bulk one stays)
        Action::make('stamp')->action(fn (Model $record) => ...),
    ];
}

public function bulkActions(): array
{
    return ['dissociate' => true, BulkAction::make('archive')->action(fn (Collection $records) => ...)];
}
```

`true` turns an optional built-in on, `false` drops one, a closure changes one in place or returns another of the same
class (it turns an optional one on too), an unkeyed `Action` (`BulkAction` in `bulkActions()`) is added after the
built-ins. A name the placement has no built-in of, a value that is none of those, or an action of the wrong kind
(`Action::problemIn()`) is refused when the list is first built (an `InvalidArgumentException` naming the manager:
"The relation manager [...]'s header actions name the action [attach], which is none of the built-in ones"). The
built-ins are Hata's ready actions (`CreateAction`, `EditAction`, `DeleteAction`, `AttachAction`, `AssociateAction`,
`DetachAction`, `DissociateAction`, `RestoreAction`, `ForceDeleteAction` and the bulk ones), so a closure typed with
the class gets it. Each keeps its permission in its guard (`guard()`, internal), checked besides the site's
`authorize()`: a closure that calls `authorize(fn () => true)` narrows, never widens, who may run it, and an action a
closure returns instead keeps the guard too. A header action's `visible()`, `hidden()`, `authorize()` and `action()`
get the parent record (`$record`, or a `Model` parameter); one that `requiresConfirmation()` asks in the action modal
(`<x-hata::actions.modal />`). `$automaticActions = false` drops every built-in.

**Permissions** (resources' abilities; without a related resource every action needs `edit` on the parent):

| Action | With a related resource | Without |
|---|---|---|
| see the tab | `view`/`edit` on the parent and `view` on the related | `view`/`edit` on the parent |
| `create` | `edit` on the parent and `create` on the related | `edit` on the parent |
| `edit` | `edit` on the related | `edit` on the parent |
| `delete`, `forceDelete` | `delete` on the related | `edit` on the parent |
| `restore` | `edit` on the related | `edit` on the parent |
| `attach`, `detach`, `associate`, `dissociate` | `edit` on the parent | `edit` on the parent |
| a many-to-many's pivot-only edit | `edit` on the parent | `edit` on the parent |

A forged call is refused before anything changes, by the runner at the mount and again at Submit: a name the
placement does not have, or a record named on a header action, is a 404; an action hidden or not allowed for the record
(also when the permission went while the slide-over was open) a 403; a record outside the manager's query is "gone" (a
danger toast, the slide-over closed).

**The trash tab.** A related model with a trash (its resource's `trashes()`, or `SoftDeletes` without a resource) gives
the manager All and Trash tabs (`TabSet::defaults(trashes: true)`): the trash lists the relation's trashed records, with
`restore` and `forceDelete` (record and bulk), and the other actions are not shown there. The relation's query keeps the
trash as a scope (`RelationQuery` reads the related resource's base without it), so the trash tab can lift it.

### Modes

Where the manager creates and edits its records (`RelationManager::mode()`, `RelationManagerMode`), decided by code
alone:

1. the manager declares `form()`: **modal**, with that form;
2. else, with a related resource: **pages** when it is translatable, publishes, has a public address, its form has tabs,
   fields sent `aside()` or sections sent `inModal()` (v0.32.0: the slide-over has no page header to open them from), or holds what only its form page saves (a relationship `Repeater`, `MenuItems`, form cards
   on its target), and for a group (each record is its member's); else **modal** with the related resource's form;
3. else **none**: no create and no edit (attach and detach still work; their select needs `$recordTitleAttribute`, a
   `LogicException` at first use without it).

`protected static ?string $mode = 'modal'|'pages'` forces one ("Checks").

**Modal mode** (`HasRelationDialog`). `create`, `edit`, `attach` and `associate` are slide-over actions
(`slideOver()`, the runner's modal as a Flux flyout, `relationDialog()`): the heading, the parent ("Of “Bosch”") under
it, the form (`modalContent()`: `partials/admin/relations/dialog`), the pivot's fields under it, Cancel and Save
(Attach, Associate). The form uses the form core (`InteractsWithForm` on the manager: `data`, `$this->form`, a
`BelongsToSelect` through `ChoosesRelatedRecords` as on the form page, rows, pickers and a server search as anywhere),
filled when the action mounts (`mountUsing()`), nothing read or bound while no slide-over is open, and its state and
errors gone when it closes (`actionUnmounted()`). The manager knows its dialog by a mark `relationDialog()` sets on the
action, never by its name: a site's own `Action::make('edit')` (with `'edit' => false`) is an action as any other,
its own form at `mountedActionsData.0`. The manager's form stays at `data` rather than an action's
`mountedActionsData.<n>`: it is a resource's form (`unique()`, relationship fields, rows, media), saved by `SaveRecord`
as on the form page, which an action's own `schema()` (`FormPlace::Action`) refuses.

- **Create and edit** save through `SaveRecord` with the related resource (its hooks, validation, `unique()`), with the
  foreign key, or the morph type and id, of a `hasMany` or `morphMany` set from the parent after
  `mutateFormDataBeforeCreate()`/`mutateFormDataBeforeSave()` (`SaveRecord`'s `$fixed`) and its field left out of the
  form (`FormContext::$fixed`), so a forged `data.<fk>` moves nothing. With an own `form()` the record is saved
  through the relation (the form's stored values, the tie and the usages of its media fields, in one transaction);
  without a related resource the manager's own delete (and delete for good) forgets those usages with the row.
- **Many-to-many:** create runs `SaveRecord` and the attach with the pivot in its `$alsoSave`, one transaction (a
  failing attach leaves no related row); edit saves the related form and the pivot together. A user with `edit` on
  the parent but not on the related record edits the pivot alone (the related form is not drawn or saved).
- **Attach** (and **associate**): a select of the related resource's records (its `recordQuery()`) not yet related to
  the parent, with the pivot's fields. Fewer than `Select::SEARCH_RESULTS_LIMIT` (50) are its own options, in the page
  (searched in the browser above seven, as any select; one query while the dialog is open); more, and it searches on
  the server as the user types (`Select::getSearchResultsUsing()`, 50 an answer), as a relationship `Select` does
  (`ResourceSearch::narrow()`: a `Searchable` model's search index, else `$recordTitleAttribute`, else the related
  resource's title attribute, lowercased by the database; `%` and `_` are text). A record that is no longer one of
  them is an error on the select. Save locks the parent's row while it reads the choice again and links it, and
  attaches with `syncWithoutDetaching()`, so a second submit of the same choice is refused, never a second pivot row
  (a pivot's unique key that refuses one is the same error).
- Which slide-over is open and the record it edits are the runner's locked stack (`mountedActions`); Save (the
  runner's Submit) finds and checks the action again and reads the record through the manager's query. After a save:
  a success toast, the slide-over closed, the table and the edit page's badges read again.
- The form and the pivot are validated together, each showing its errors (`data.<name>`, `pivot.<name>`); an error,
  or a refusal (`ProtectedActionException`), keeps the slide-over open (`halt()`).

**Pages mode.** `create` links to the related resource's create page and `edit` to its edit page, each with `?return=`
(the parent's edit page with `?relation=<relationship>`). A many-to-many has no `create` there; with a `pivotForm()` its
`edit` opens the slide-over with the pivot form alone (`edit` on the parent), the row's first-column link still opening the
related record's page; without one `edit` links to the page. The related page (`ResourceFormPage`)
reads the return (`ReturnAddress`):

- it is accepted only as a path of the current panel that is the edit page of a resource of that panel listing such a
  manager (the address `getUrl('edit')` gives the record it names is this very path; never compared by prefix; no
  route is matched, so nothing is bound and a cached route list is not read through), of a parent the user may
  view or edit, whose `?relation=` names a manager that resource lists whose related resource is the child (or a group holding it):
the same model is not enough, since content types share `Entry`; anything else (another
  site, a scheme-relative or backslashed address, another panel, another page) is ignored;
- the back link reads the parent's model label and title ("Maker: Bosch") and leads there; a new record's Save and
  Delete go there; an existing record's Save stays; for the back link `view` or `edit` on the parent is enough;
- on the create page the tie is locked (`returnTo`) and drawn read-only at the top ("Adding to Maker “Bosch”: it is set
  for you."); it needs what the manager's `create` needs (`ReturnAddress::allowsCreating()`: `edit` on the parent, the
  manager not read-only and its tab shown, its `create` action there and allowed), else the page is a 403; the
  `BelongsToSelect` of the same foreign key is left out, and `SaveRecord` sets the foreign key (or morph type and id) as
  fixed attributes; a parent gone by the time of Save is a 404;
- a new record of a translatable child tied to a translatable parent is made in the parent's language: the language
  card shows it fixed, a forged `?locale=` or `locale` update is ignored, and Save uses it (`tiedLocale()`); a new
  translation (`?from=`) keeps the language it was opened for.

## The list

`/admin/resources/<key>`, `hata::admin.resources.index` (`Hata\Livewire\Admin\ResourceListPage`). It opens for a user
with any of `view`, `edit` and `create`, and answers 404 for a resource that is not available (`isAvailable()`: a
switched-off content type). The address keeps the open tab (`tab`, left out for the default one), the search (`q`),
the sort (`sort`, `dir`), the filters (`filter[...]`) and the page. A content type's list is this page at `<admin>/content/<key>` (`admin.content.index`,
[content](content.md), "Admin"); a resource whose `getListRedirectUrl($query)` answers an address sends the user there
instead, with the list's view (`tab`, `q`, `locale`, `sort`, `dir`; a block type's list is All blocks, `?filter[type]=<key>`), once the
list's own authorization passed (a user without `view`, `edit` or `create` gets 403, not the redirect).

**Tabs.** The list's tabs are `Hata\Tables\Tab`s (Filament's `Tab`), resolved per request by `Hata\Tables\TabSet`
(code only, no query) and held by the trait `Hata\Livewire\Admin\Concerns\HasListTabs` (the open tab's key in
`$activeTab`, `?tab=` in the address):

1. **The built-in tabs** (`TabSet::defaults()`): `all`; `published`, `drafts` and `scheduled` for a resource that
   `publishes()` and `publishesInForm()` (each narrowing by `PublicationStates`); `trash` (`Tab::trash()`) for a
   `SoftDeletes` model. Each counts as its badge.
2. **The resource's `getTabs()`**, an override map keyed by tab key (the owner's rule; not Filament's full list):
   `false` drops a built-in tab, a `Closure(Tab): ?Tab` changes it (a returned tab replaces it, nothing returned keeps
   the changed one; a closure for a tab the list lacks changes nothing), a `Tab` adds one, after the built-in ones and
   before the trash, or replaces the tab of its key in its place. Anything else is refused
   (`InvalidArgumentException` naming the tab and the target). `protected static bool $automaticTabs = false;` drops
   every built-in tab: the map is then the whole list, as Filament's `getTabs()` is.
3. **A module's `Hata::tabs('<target>')`** (`add('vip', fn (): Tab => ...)`, `modify()`, `remove()` by key; [admin-extensions](admin-extensions.md)),
   applied after the map. Then the tabs a user may not see (`visible()`, `hidden()`) are left out and every trash tab
   (`Tab::isTrash()`, whatever its key) is moved last, drawn at the far end with its icon.

| `Tab` | Meaning |
|---|---|
| `Tab::make(?string $label = null)` | a tab; the label a translation key or a plain string, else the key made readable (`vip_clients` → "Vip Clients") |
| `label()`, `icon()` | the text and a Flux icon before it |
| `modifyQueryUsing(Closure(Builder): Builder\|void)` | narrows the list's query in the tab (a returned builder replaces it) |
| `badge(int\|string\|Closure\|null $badge = null)` | called with no argument, the badge is the tab's count, read in the list's one count query; a value or a `Closure(): int\|string\|null` shows that; `null` none (the default for an added tab) |
| `badgeColor(string)` | a Flux badge color; `zinc` (the default) draws the plain count, as the built-in tabs do |
| `visible(Closure(HataUser): bool)`, `hidden(...)` | whether the tab shows for the user |
| `Tab::trash(?string $label = null)` | Hata's: the records in the trash (`onlyTrashed()`), the trash's columns, row and bulk actions, empty state and "Empty the trash", counted, drawn last; on a resource without a trash it is refused (`LogicException` naming the tab and the target) |

The list opens on `getDefaultActiveTab()` (Filament's name) when it is one of its tabs, else the first; that tab is left
out of the address (the `?tab=` binding's `except` is the default tab), an unknown key (an old `?tab=all` link after
`'all' => false`) opens the default without an error, and a click on a tab sets `activeTab` (back to a known key or the
default; a list whose `getListRedirectUrl()` answers gets the open tab in its query, the default left out). A list
with one tab or none draws no tab bar, counts nothing and leaves `$activeTab` and the address as they are, on load and
on a change (its records are the one tab's). The open tab narrows everything the list reaches: its rows, its row and bulk
actions (a record outside the tab answers as gone), the Delete dialog, and "Empty the trash" on a trash tab narrowed by
the site (`'trash' => fn (Tab $tab) => $tab->modifyQueryUsing(...)`: it deletes for good, and counts, only what the tab
shows with its filters); `ListContext::$tab` is its key and
`ListContext::isTrash()` (`$trash`) whether it is a `Tab::trash()`, which every trash-only column and action asks. The
counts (`counts()`) are one query with a scalar subquery per counted tab (`countsAsBadge()`), each over the resource's
`getEloquentQuery()` with the filters (the language included) but neither the search nor a rows-only filter; a site's
tab with `badge()` adds a subquery, not a query, and a list without a tab bar (one tab) runs none. A tree is indented
only on a tab that does not narrow (`Tab::narrows()`: a trash or a `modifyQueryUsing()`), and a tab that narrows and
is empty while the resource has records says so ("empty tab"). A resource group keeps one set of tabs (its members
agree on publishing and trash). The partial `partials/admin/lists/tabs` draws the bar (`tabs`, `counts`, `active`,
`label`; `data-test="tab-<key>"`, `tab-badge-<key>`).

```php
public function getTabs(): array
{
    return [
        'scheduled' => false,                                         // drop a built-in tab
        'published' => fn (Tab $tab) => $tab->icon('check-circle'),   // change a built-in tab
        'vip' => Tab::make('hata_resources.clients.tabs.vip')         // add a tab
            ->modifyQueryUsing(fn (Builder $query) => $query->where('vip', true))
            ->badge(),
    ];
}
```

**Browser calls.** The list's and the form's public methods are their API for their code and views (`records()`,
`resource()`, `abilities()`, `relatedOptions()`, `formGroups()`…), never the browser's: a Livewire call reaches only
the actions their views call (the table's sort, filters, pages and record and bulk actions, the form's save, rows,
menu items, related search and the record's dialogs), listed in `Hata\Pages\BrowserCalls::ACTIONS`; any other public
method of `ResourceListPage`, `ResourceFormPage` and their traits is refused as a missing one
(`MethodNotFoundException`), the same rule as a Hata page's ([hata-pages](hata-pages.md), "Browser calls").
`deleteSelected()` is one of them: the bulk bar deletes through the action runner (`mountAction('delete', …)`).

**A tree** (`treeRelation()`: a resource whose public address is `nestedIn()` a parent, and the hierarchical content
types; **a change since 2026-12-14 for an existing tree resource**, whose list was flat by its `defaultSort()`) is listed in tree order by default on every tab but the Trash (`Hata\Support\Resources\RecordTree::sort()`:
the stored `path` with `/` read as a space, so `about/team` comes right after `about` and before `about-us`, then the
key; on a translatable resource of a site with several languages, each language's tree in turn, in the site's order of
languages; part of the page's one query, no recursion). On the All tab with no search and no filter but the language,
the first cell is indented by the record's depth (`RecordTree::depths()`, the slashes of its path; up to six levels,
an arrow below the top, `data-depth`). Sorting by a column makes the list flat, and a "Tree order" button in the
toolbar (`resetSort()`, `data-test="tree-order"`) brings the tree back. The cost is the flat list's. Known limit: the
depth counts every slash of the stored path, so the rows of a tree filed `under()` another resource (whose paths start
with the parent record's path) are all indented by that prefix.

**The columns a list reads.** `Resource::getTableSelect(): ?array` names the columns the list selects (the key always
added; a column's own `with` may add more); null, the default, is every column. A model with heavy columns no cell
reads names the rest (a content type: everything but the body, the excerpt, the SEO texts and the search index). The
tab counts and every action read their records through their own queries, whole.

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
| `ImageColumn::make('photo_id')` | a media id column, drawn as the file's thumbnail; the page's files are read in one query. A string state that is a URL (`http://`, `https://`) or a site path (`/…`, not `//…` or `/\…`, which a browser reads as another host) is drawn as it is, a lazy `<img>`; anything else counts as no image |
| `->imageWidth(64)`, `->imageHeight('3rem')` | the image's size: pixels or a length (`px`, `rem`, `em`, `ch`, `%`, `auto`); 40px square by default. `imageWidth('100%')` first in a card spans the card's top ([hata-pages](hata-pages.md) → Card grid) |
| `->square()`, `->circular()` | as wide as high, the image filling it (`object-cover`); `circular()` round |
| `->defaultImageUrl('/images/none.png')` | drawn when the record has no image |
| `->placeholder('swatch', 'hata_resources.themes.no_screenshot')` | drawn when there is no image and no default: a Flux icon and a short text, sized as the image (the text shown when it is 100% wide, else the tooltip); either may be a `Closure(Model)` for one per record |
| `->extraImgAttributes(['class' => 'aspect-[3/2] object-cover'])` | more `<img>` attributes; a class is added to Hata's own and taken by the placeholder |
| `TextColumn::make('name')->weight('semibold')` | the text's weight: `medium`, `semibold`, `bold` |
| `->size('sm')` | the text's size: `xs`, `sm`, `base`, `lg` |
| `->color('gray')` | the text's color: `gray`, `primary` (the accent), `danger`, `success`, `warning`; refused on a `badge()` (coloured by value) |
| `ViewColumn::make('stock')->view('admin.cells.stock')` | a Blade view draws the cell, with `record` and `context` |
| `->visibleFrom('md'\|'lg')` | shown from that breakpoint up, hidden on narrower screens (every kind) |
| `->limit(40)` | the text cut to 40 characters (multibyte-safe, `Str::limit`) and `…` added (`->limit(40, ' →')` for another end) |
| `->words(8)` | the text cut to 8 words (`Str::words`) and `…` added |
| `->lineClamp(2)` | at most 2 lines of the whole text, the rest hidden by CSS; the cell wraps |
| `->wrap()` | the text wraps inside the cell |
| `->tooltip('hata_resources.equipment.hints.model')` or `->tooltip(fn (Equipment $item) => $item->model)` | the text shown on hover: a translation key or a plain string, or a `Closure` that receives the record |
| `->description(fn (Equipment $item) => $item->model)`, `->description('…', 'above')` | Filament's name: a small muted line under the value (`below`, the default) or above it, cut to the cell, outside the row's link: a translation key or a plain string, or a `Closure` that receives the record (no query: read the row); null or `''` draws none. In a table (a list, a page's table, a relation manager's), not in a card |

**The address line.** On a resource whose records have a public address, its list's first column, when it is a
`TextColumn` without a `description()` of its own, has the record's address under it by default, relative to the site
(`/ua/kataloh/pumps/p-1`): the path of `getPublicUrl()` (so a site's own `getPublicUrl()` shows its address, and a
record without one, or a resource without public pages, shows none), in the record's language, in every tab (the
trash too). It is built from the row's own `path` (and `locale`) with no query: a resource whose `getTableSelect()`
names its columns has `path` (and `locale` when it translates) added to the select. `->description(null)` turns it
off, any other `description()` replaces it, and a module may change it on the compiled entry
(`Hata::columns($resource->target())->modify('name', fn (TableColumn $c) => $c->with(description: null))`). A content
type's title column (`EntryTitleColumn`, a view) draws the address itself, as the content list always did.

**Widths** (v0.27.0, `partials/admin/lists/column-cell`). When the first column is plain text on every row of the
page (empties and numbers count as plain; one markup value, a view such as a badge, does not), the table **flows**:
a long text value (the first column's past 20 characters, another's past 16) is one line that may wrap anywhere,
clamped to that line with an ellipsis, at least 8rem wide (the first column) or 6rem; shorter values and descriptions
(one clamped line too) keep their width. So every column shows its whole text while the table fits its card, and only
when it would not do the long ones give way, in proportion to their length, before the table scrolls. Otherwise (a
first column drawn by a view, such as the users list's avatar and name) the first cell takes the width the others
leave and cuts its text to it (at least 8rem), and the later plain-text columns stop at 14rem (20rem from `2xl`). A
value long enough to be cut (past 28 characters) is whole in the native tooltip unless the column has its own; badges
and markup are never cut; `wrap()` and `lineClamp()` columns are neither capped nor clamped.

**Long text.** Beyond the widths above, a cell stays on one line by default. `limit()` and `words()` cut the drawn text on the server (both may be set: words first, then characters);
when they did cut it and the column has no `tooltip()`, the whole value is the tooltip. `lineClamp()` keeps the whole
text in the cell and shows its first lines, so it gets a tooltip only when one is given. `wrap()` and `lineClamp()`
make the cell wrap (at least 12rem wide). The tooltip is the native `title` attribute, escaped, with no script per row;
a `Closure` tooltip runs over the records the page already loaded, so it reads what the columns eager-load and adds no
query. Search and sort read the whole value. These five are `TextColumn`'s alone (`IconColumn`, `ImageColumn` and
`ViewColumn` have no such methods), and Hata refuses them (an `InvalidArgumentException` when the column is compiled)
on a `badge()` and a `counts()` column, and refuses `limit()` and `words()` on `date()`; a date may wrap, clamp and carry a tooltip. The
same methods work in a page's table and in a relation manager's, which draw their cells with the same partial.

```php
TextColumn::make('name')->searchable()->limit(40),
TextColumn::make('summary')->words(12),
TextColumn::make('notes')->lineClamp(2)->tooltip('hata_resources.equipment.hints.notes'),
TextColumn::make('address')->wrap(),
TextColumn::make('code')->tooltip(fn (Equipment $item): ?string => $item->model), // an attribute of the row, no query
```

**Formatted values and labels.** A text, badge or count column (`counts()`) draws its value through `formatStateUsing()`, else through
`labels()`, else, on a resource's list (and a relation manager's table), through the option labels of the form's `Select`
of the same name: with `Select::make('status')->options(['in_work' => 'hata_resources.orders.statuses.in_work', …])`
in the form, `TextColumn::make('status')->badge(['in_work' => 'amber'])` reads "У роботі" with no further setup. A page's
table does not read the page's form, so only `formatStateUsing()` and `labels()` apply there. A badge keeps its colour by the stored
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

The first column links to the record's edit page, for a user that page opens for (`view`), and a click anywhere else on
the row opens it too (Ctrl/Cmd: in a new tab), in every list and table drawn by `partials/admin/lists/records` whose
rows have an address. A click on a link, a button or another control, in the checkbox's or the actions' cell, or one
that ends a selection of text does only its own work. The link stays the way in for the keyboard and screen readers.

**Filters.** Each is compiled to a `TableFilter` (a native select) under the same target:

| Filter | Meaning |
|---|---|
| `SelectFilter::make('status')->options(['new' => 'New', 'done' => 'Done'])` | the attribute equal to one of the values (labels: translation keys or plain strings) |
| `TernaryFilter::make('featured')` | a boolean attribute, yes or no |
| `SelectFilter::make('created_at')->options([…])->query(fn (Builder $query, string $value) => …)` | whatever the closure asks for the chosen value; not on a table of array records |
| `SelectFilter::make('category')->relationship('category', 'name', $modifyQueryUsing = null)` | a `belongsTo` relation's records by their title attribute, at most **200** options; a `belongsToMany` relation (`roles`) narrows to the records related to the chosen one (`whereHas`). `$modifyQueryUsing(Builder $query)` orders or narrows the options; `getOptionLabelFromRecordUsing(fn (Model $record) => ...)` labels them |
| `DateFilter::make('created_at')` | today, the last 7 days, the last 30 days or this year, in the admin's timezone (Hata's own: Filament has no preset range filter) |

Only a value that is one of a filter's options narrows the list; anything else in the address is ignored.

Two flags on every filter (Hata's own, general seams; `TableFilter::$persistsOnClear`, `$rowsOnly` for a filter
registered directly):

| Method | Meaning |
|---|---|
| `persistsOnClear(bool $condition = true)` | Clear filters keeps the filter's value, and the value does not make the list count as filtered (the empty state stays "nothing yet" with its create control, not "nothing matches"): a filter that says what the list is about rather than narrowing it (All blocks' Type) |
| `rowsOnly(bool $condition = true)` | the filter narrows the rows shown only: the Publication tabs' counts and "Empty the trash" ignore it, as they ignore the search: a filter about where a record sits rather than which records the list is about (All blocks' Position) |

Both are read from the compiled entry, no query.

**Search.** The search box shows when the model uses `Searchable` (or, for a core resource's model, `HasSearchIndex`). The match is one `LIKE` on the `search_index`
column, which holds the lowercased text of the fields and columns marked `searchable()` (a `Select`: `searchableInList()`). So it ignores case the same
way on SQLite, MySQL and PostgreSQL, Cyrillic included (decisions 20 and 84). See "The search index" below.

**Sorting.** Only a sortable column of the table sorts; anything else in the address falls back to `defaultSort()`.
The default order is the visible sortable column of that key when the table has one, else
`Resource::applyDefaultSort($query, $direction)` (by default the model's column of that name; a content type orders by
`coalesce(published_at, created_at)`, so a `table()` without its `date` column still opens).

**Actions (v0.30.0).** A resource's list runs every action on Hata's runner ([admin-extensions](admin-extensions.md),
"Actions"; the builder, the display and running one are in [hata-pages](hata-pages.md) → Actions). Hata's built-ins
are the list's base (`Hata\Actions\BuiltInActions\ResourceListActions`), each a ready action class in
`Hata\Actions` with Filament's name (`EditAction`, `ViewAction`, `DeleteAction`, `DeleteBulkAction`, `RestoreAction`,
`RestoreBulkAction`, `ForceDeleteAction`, `ForceDeleteBulkAction`, `CreateAction`) or Hata's own (`ViewOnSiteAction`,
`PublishAction`, `PublishBulkAction`, `UnpublishAction`, `UnpublishBulkAction`, `EmptyTrashAction`): a thin UI over the
domain service that does the work (`DeleteRecord`, `RestoreRecord`, `PublishRecord`, …), Hata's permission in its
guard. Each acts on a record through `recordResource($record)`, so a group's list, All blocks, runs them per record
through its member; a site may use one in its own map (`DeleteAction::make()` reads the list's resource):

| Placement | Name | What |
|---|---|---|
| record | `edit` | the edit page, for a user who may `view` and `edit` (on a read-only resource: "View", eye icon, for `view`) |
| record | `view` | "View" (eye icon): the same page, read-only, for a user who may `view` the record but not `edit` it (`can()` decides per record: a stronger user, the super-admin role); not on a read-only resource, whose `edit` is already "View" |
| record | `viewOnSite` | "View on site", in a new tab ("View on site" below) |
| record | `publish`, `unpublish` | on a `Publishable` model whose form sets the publication, for a user who may `edit` |
| record | `replicate` | off until the map turns it on (`'replicate' => true`, `ResourceListActions::OPTIONAL`); a copy of the record ("Replicate" below; v0.32.0) |
| record | `delete` | confirmed in a modal that names the record (and on a tree how many records go with it); a record that may not go (`deletionDenial()`, a role in use) shows why, without a submit; not in the trash |
| record | `restore`, `forceDelete` | in the Trash tab only |
| bulk | `delete`, `publish`, `unpublish`; trash: `restore`, `forceDelete` | each selected record the user may act on; the toast counts the done and the kept ones |
| toolbar | `reorder` | "Order", on a `reorderable()` resource ("Order by hand" below; v0.42.0) |
| toolbar | `emptyTrash` | in the Trash tab without a search, while it holds something the user may delete |
| header (`index`) | `create` | a primary button to the create page (labelled by `createLabel()`), for a user who may `create`; not on a group's list, which keeps its members' own create control (`createMembers()`) |
| header (`index`), bulk | `export` | with an exporter (`$exporter`), for users with `<key>.export`: the list or the ticked rows in a file ([exports](exports.md)) |
| header (`edit`) | `viewOnSite`, `replicate` (off until turned on), `delete`; trash: `restore`, `forceDelete` | the record page's title row ("Header actions" under the form); since v0.32.0 each but Restore stands in the header's "⋮" ("The header's "⋮" menu") |
| form | `save`, `cancel` | the bar under the record form: `SaveAction` submits the form (labelled as the header's Save: Publish, Schedule, Save draft on a publishing form), `CancelAction` (`data-test="cancel-record"`) links back to the list, or to the parent's page when a relation manager opened the form |

The title row of each of the resource's pages is `getHeaderActions(string $page)` (`index`, `create`, `edit`), an
override map as the others; a module's `Hata::headerActions('resources.<key>', page: 'index')`. The bar under the
record form is `getFormActions()`, an override map over `save` and `cancel` (an added action runs on the page's
record, null on the create page); a module's `Hata::formActions('resources.<key>')`. A read-only form (a viewer's, a
trashed record's) has none, and none of them runs there. Save is drawn twice, in the title row and in the bar, from
the same `save` action, so dropping or changing it changes both. Save is enforced: `save()` and "Save and go" find the
`save` action in the runner's form list first and refuse with a 403 when the form has none (`'save' => false`, a
read-only form) or it is hidden, refused (`authorize()`) or disabled. The form's submit (Save, Enter, Ctrl/Cmd+S)
calls `save()` straight for a plain Save (one request), and mounts a Save with a modal (`requiresConfirmation()`,
`schema()`) or hooks (`before()`, `after()`) through the runner, whose call runs its hooks around `save()`
(Filament's); a save refused by validation closes the modal with the errors on the form and runs no `after()`. Such a
Save offers no "Save and go" in the leave dialog (refused by the server too); a form without a Save to run submits
nothing. Labels read the resource's line
`hata_resources.<key>.actions.<name>` first, then Hata's `hata::actions.<name>` (Create: the resource's line, else `createLabel()`).

A record that other rows still point at is kept, and the toast says it is in use. The resource's own actions and
changes go in its override maps, Filament's names:

```php
public function recordActions(): array
{
    return [
        Action::make('duplicate')->icon('document-duplicate')->authorize('machines.create')
            ->action(fn (Model $record): string => app(DuplicateMachine::class)($record)),
        Action::make('manual')->link()->url(fn (Model $record): ?string => $record->manual_url)
            ->visible(fn (Model $record): bool => $record->manual_url !== null)->openUrlInNewTab(),
        'viewOnSite' => false,                                        // drop a built-in
        'delete' => fn (Action $action) => $action->modalHeading('Scrap the machine?'),   // change one
    ];
}

public function bulkActions(): array { return [BulkAction::make('feature')->action(fn (Collection $records) => …)]; }
public function toolbarActions(): array { return []; }
```

An unkeyed `Action` is added after the built-ins (labelled by the site's `hata_resources.<key>.actions.<name>` unless
it sets one); a string key must name a built-in, with `false`, `true` or a closure; anything else refuses the
resource when it registers, naming it (any built-in a resource's list may have is accepted: `'restore' => false` on a
resource without a trash is skipped). Built-ins show outside the trash or in it as the table says; a resource's or a
module's own action never shows on a trash tab (only Hata's restore, delete for good and "Empty the trash" do). A
`danger` action asks first even without `requiresConfirmation()`. A module uses
`Hata::recordActions('resources.<key>')`, `bulkActions()` and `toolbarActions()`. An action used in several places is a class of its own (`php artisan hata:action ChangeStatus [--bulk]` writes `app/Hata/Actions/ChangeStatusAction.php`: `getDefaultName()` and `setUp()`, Filament's), listed as `ChangeStatusAction::make()`. A header action on the edit page that changes the record reads those fields into the form again with `->after(fn ($livewire) => $livewire->refreshFormData(['status']))` (Filament's): only the named fields, so the editor's unsaved changes in the others stay, and the form's own state
(folded rows, stored blocks of an unknown kind, the values disabled options keep) is read, never filled again (one
read of the record). A record deleted or moved out of
the tab since the list was drawn answers any record action with a danger toast, "This record no longer exists.",
never an error page.

**Replicate** (v0.32.0, `Hata\Actions\ReplicateAction`, name `replicate`, Filament's names, but `relationships()`,
which is Hata's own). A copy of a record to
start a similar one. Off by default in the rows and in the edit page's header; on with `'replicate' => true` in
`recordActions()` and in `getHeaderActions('edit')` (each map turns on its own placement), and a closure configures it
(`'replicate' => fn (ReplicateAction $action) => $action->relationships(['managers'])`, which turns it on too). It asks
first ("Replicate the record?", naming the original), then saves the copy through `SaveRecord` in one transaction, as a new record, and opens the
copy's edit page (`successRedirectUrl()`, given `$replica`).

- **What is copied:** the original's edit-form state (the fill the edit page does: every field, a relationship
  `Repeater`'s rows without their ids, media fields as references to the same library files, never a copied file),
  saved as the create form saves it; the model's columns outside the form (its `replicate()` attributes); and the
  stored values of the fields the create form does not take for this user (disabled or hidden on create, by a
  closure, the operation or a permission: `SaveRecord` would leave them at their default or null), taken from the
  original: a column whose every field is so, whole; a field of a JSON column the create form also writes, its key
  alone (`specs->color`, when the original holds it). The last two go through `SaveRecord`'s `$fixed`, so the save
  neither validates nor writes such a field from the data (`FormContext::$fixed`). The title is copied
  unchanged (Filament's); a site that wants "(copy)" uses `beforeReplicaSaved()` or `fillForm()`.
- **Not copied** (neither from the form nor from the columns): the key, timestamps, the translation group (the copy
  starts its own, in the original's language, with no translations), the slug and path of a resource with public pages
  (made anew from the title and unique, decision 110), the publication where the form sets it (a draft without a
  date), the trash column, the author of a `HasAuthor` model (`author_id`: the copy's author is the user who copies,
  as for any new record), the model's `$hidden` attributes (`getHidden()`: a password hash, a remember token, 2FA
  secrets; a form field of one starts empty), and what `excludeAttributes([...])` names (a column or a form field).
  Address redirects and search index rows are the new record's own (written by the save).
- **A refused copy** (a unique field, the original's language switched off, a required field left empty): without
  `schema()` a danger toast of the first message, the dialog closed; with `schema()` an error of one of its fields
  shows on it and any other (a field the dialog does not ask for, `locale`, `children.*`) is a danger toast of its
  first message, the dialog staying open (the runner's rule for every action with a form, [admin-extensions](admin-extensions.md)).
- **Relations the form does not hold** are copied when `relationships([...])` lists them: a has-many's rows replicated,
  a many-to-many's pivot rows re-attached as they are. A relation the form holds (a relationship `Repeater`,
  `CheckboxList`, terms) comes with the form; listing it is a `LogicException` naming it.
- **Hooks:** `beforeReplicaSaved(fn (Model $replica, array $data) => …)` changes the unsaved replica and, returning an
  array, the data; `schema()` with `fillForm()` asks for values in the dialog, which go over the copied state.
- **Who:** a user who may `create` on the record's resource and see the record (the list's own query, as every action
  re-reads it); Hata has no `replicate` permission (a 403 without `create`). Never on a trash tab or for a trashed
  record. Lines `hata::actions.replicate`, `hata::resources.actions.replicate_heading|replicate_confirm`.

**Empty state.** `emptyStateHeading(): ?string`, `emptyStateDescription(): ?string` and `emptyStateIcon(): ?string`
(Filament's names) give the list's empty state while the resource has no record yet: a text or a translation key
(passed through `__()`), a Flux icon name; null (the default) for "Nothing here yet", its line and the resource's
`navigationIcon()`. An empty tab, an empty Trash tab and a search or filter that finds nothing keep Hata's own texts,
which say why the list is empty. No query of its own: read only when the list is empty.

```php
public function emptyStateHeading(): ?string
{
    return 'hata_resources.machines.empty.heading';
}
```

**Row classes.** `recordClasses(): ?Closure` (Filament's name), as on a Hata page: a `Closure(Model): string|array|null`
whose classes go on the record's row (an array as Blade's `@class` takes it), null (the default) for none. It runs
with the `Resource` as `$this`, once per row: keep it to the record's own (or eager-loaded) data. A site's classes
must exist in its own CSS.

```php
public function recordClasses(): ?Closure
{
    return fn (Model $record): ?string => $record->stock === 0 ? 'opacity-60' : null;
}
```

**Card grid.** `contentGrid()` and `cardWidth()` draw the list as cards, with `Stack` and `Split` arranging the
columns, as on a Hata page ([hata-pages](hata-pages.md) → Card grid): the checkbox in a card's corner and the bulk bar,
the title linked to the edit page with the translation chips under it, the "⋮" menu with Hata's own items in the
other corner, the tabs and the Trash with "Empty the trash" as in the table, the sort select in the toolbar. Layout
components without `contentGrid()` are refused when the resource registers. `tableColumns()` gives the columns of
`table()`, those inside layout components too (the search index reads them).

**The renderer.** The list's view (`hata::admin.resources.index`) keeps its header, tabs and the Delete and "Empty the
trash" dialogs, and draws the table with `{{ $this->table }}` (`Hata\Tables\TableView`, built by
`ResourceListPage::makeTableView()`): the search, the filters, the rows with the checkboxes, translation chips, row
classes and actions, the bulk bar, the row actions' dialogs, pagination and the empty state of the tab. It is the
renderer of a Hata page's table ([hata-pages](hata-pages.md) → A page with a view of its own), so the two cannot drift
apart.

**Cost.** The page query, the count, and one query per eager-loaded relation, whatever the number of rows; a
relation filter's options add one query, an image column one query for the page's files. Hata's own tests assert it
with `AssertsListQueries`.

### Order by hand

`reorderable(): ?string` (v0.42.0, Filament's name; null by default) names the integer column that keeps the records' order.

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

- **"Order"** in the list's toolbar opens the whole list of one language in place of the table
  (`partials/admin/resources/reorder`), with a language select on a multilingual site. A record moves by a drag of its handle, by the
  keyboard on it and by the up and down buttons (the shared drag, [admin-extensions](admin-extensions.md), "Drag to
  reorder"); each move is one request, saved at once. "Done" goes back.
- **Offered** to a user who may `edit`, on a tab that does not narrow, unsearched, unfiltered (the language aside), with more
  than one record. Not on a tree (its list has an order of its own) nor on a group. A site renames or removes it as any built-in
  (`toolbarActions()`: `'reorder' => false`).
- **`Hata\Actions\Resources\ReorderRecords`** does the move: `handle($actor, $resource, $locale, $id, $to)`, the place counted from
  0. The list is what `recordQuery()` shows the user, live records only; `edit` is needed on every record of it, since any number may change (else the move is refused with a toast).
  The listed records trade the numbers they have, so a record without a translation in this language keeps its place among the
  others; where two numbers are equal or one is missing, the records of every language are numbered 1, 2, 3 …. A record's number goes to
  all its translations, trashed ones too. Only the numbers that changed are written,
  without model events, and `updated_at` stays: an order is no change of the records.
- **At most 200 records** (`ReorderRecords::LIMIT`): all of them are read and drawn. A longer list says so.
- A new record's number is the site's to give (its model's `creating` event).
- **Cost**: nothing until "Order" is opened. Open, one query for the list. A move reads the list twice (before and
  for the redraw), the keys and numbers of all the resource's records (two locking reads, no models) and writes one `UPDATE` per
  changed number: at most the places between the old and the new one, all of them only when they are first numbered.
- `reorderTo()` answers only while the order is open, so removing or narrowing the action closes it too.
- A list page a site replaces (`getPages()`) with a view of its own draws the order itself, while `$this->reordering` is true.

## View on site

A resource's records open on the site from the admin as content's do, through one hook, `getPublicUrl(Model $record,
?string $locale = null): ?string`, and one rule (`Hata\Support\Resources\ViewOnSite`), drawn by the components content's form and list draw
too (the ready `Hata\Actions\ViewOnSiteAction`: the edit page's header action `viewOnSite` and the row action `viewOnSite` in the "⋮" menu; texts
`hata::content.form.view|preview|language_off` and `hata::content.list.actions.view`).

- **The address.** `getPublicUrl()` returns, by default, the record's public address when the resource has public
  pages (`Resources::urlOf()`: in the record's language on a translatable resource, else in `$locale`, else in the
  default one; null while the record has no path), else null. `$locale` is the language the address is asked in: the
  admin asks without one (the default language), a menu's `record` link asks in the visitor's language (for a
  translatable resource the link has already moved to the record in that language). An override may ignore it. A site whose record pages come from its own route overrides it:
  `return route('equipment.show', $record);`. Null shows nothing, anywhere.
- **The edit page's header** (`data-test="view-record"`, `ResourceFormPage::viewOnSite()`), for a saved record
  outside the trash, between the width toggle and Save (also on a read-only form). With Hata's address: "View on site"
  for a record public in a switched-on language (the lookup's rule, `ResourceSource::isPublic()`, shared with the
  Address card), else "Preview" for a user the resource allows `edit` (the address opens as a preview for editors and
  answers 404 to visitors); a record in a switched-off language also shows the muted note
  (`data-test="language-off-note"`), to a view-only user alone. With the site's own `getPublicUrl()`: "View on site"
  whenever it returns an address. **Hata cannot tell whether a page of the site's own route is public**, so the
  override returns null for a record that has no page. **Any override takes the publicness rule over**, even one that
  only decorates Hata's address (`return parent::getPublicUrl($record).'?ref=admin';`): Hata then offers "View on
  site" for every record it gives an address, drafts included, to every user who opens the record; such an override
  returns null for what is not public itself. A site that removed the `resources` public source
  (`Hata::publicSources()->remove('resources')`) has no public resource pages: the header offers editors a
  "Preview" and the list no item.
- **The list's "⋮" menu**: the built-in record action `viewOnSite` (`data-test`/`wire:key`
  `row-action-viewOnSite-<key>`, in a new tab), for a public record only, decided from the row's own columns
  (`ViewOnSite::rowAllows()`, `ResourceSource::isPublicByColumns()`: published with its date come on a `Publishable`
  model, else not trashed); in a switched-off language the item is disabled and its tooltip, the language-off note,
  is drawn in its place. A narrowed `getPublicEloquentQuery()` is not asked per row (it is on the
  edit page), so on a resource that narrows it the item is offered only to a user who may `edit` the record (it may
  be a record the narrowed query hides, which opens as a preview), as the Address card shows such an address to
  editors only. With the site's own `getPublicUrl()`, every row it gives an address. Not in the trash, and not when
  the `resources` public source is removed. The item draws the action's own label, icon, new tab and url (the url
  closure calls `getPublicUrl()`, once per row), so a site removes it or changes any of them by name:
  `Hata::recordActions('resources.<key>')->remove('viewOnSite')`, or `->modify('viewOnSite', fn (Action $action) =>
  $action->label('Open the page')->icon('globe-alt'))`.
- **Cost.** None for a resource without public pages and without its own `getPublicUrl()`: the row action is not
  visible in its list (decided once per list, in memory, with one look at `Hata::publicSources()`,
  `ViewOnSite::offeredBy()`) and the header asks nothing. In a
  list, no query per row (asserted for 2 and 10 rows). On the edit page, one `exists` query only for a resource that
  narrows `getPublicEloquentQuery()`, shared with the Address card.

## The form

`/admin/resources/<key>/create` and `/admin/resources/<key>/<id>/edit`, `hata::admin.resources.create|edit`
(`Hata\Livewire\Admin\ResourceFormPage`).

The form runs on Hata's form core: `Hata\Resources\ResourceForm` extends `Hata\Forms\Form` (the fields and their
columns, the rules keyed `data.<name>`, the labels, `stateFor()` giving the form state of a record or of stored values,
`dehydrate()` giving the stored values back, the media the values hold), adding what needs the model (`unique()`, the
relationship `Select`'s `exists`, the relationship `Repeater`'s rows, the search index). The page uses
`Hata\Forms\Concerns\InteractsWithForm` (`data`, `$this->form`, the pickers' files in one query, the editors' images,
repeater rows) and draws the shared partials `partials/admin/forms/fields`, `save-bar` and `leave-modal`, whose texts
are `hata::forms.*`.

- **Layout.** The shared page header (the record's title, a link back to the list, the header actions (below), Save), then two columns, like the
  entry form. The main column: the form cards of the area `top`, the fields in order (in their sections), the related
  lists (edit page only), then the form cards of the area `main`. The side column, drawn only when it has something:
  the Publication card, the form cards of the area `side-top` (a block's Placement), the language card, the Address
  card when `addressPlacement()` is `aside` (each below), the fields and sections sent there with `aside()`, and the form
  cards of the area `side`. What a resource sends to a dialog (v0.32.0: a side card on `modal`/`menu`, a `Section`
  sent `inModal()`, a form card of the area `modal`) leaves both columns and is offered from the page header ("Side
  cards in a dialog" below); with nothing left in the side column the form takes the narrow single-column width.
- **Header actions** (v0.30.0): the edit page's title row holds Hata's ready actions `viewOnSite`
  (`ViewOnSiteAction`, `data-test="view-record"`, "View on site" below), `delete` (`DeleteAction`, `delete-record`;
  its dialog names the record, on a tree how many go with it, and a `deletionDenial()` shows why without a submit;
  then back to the list, or to the parent's page when opened from a relation manager) and, for a record in the trash,
  `restore` (`restore-record`, then the record's page again) and `forceDelete` (`force-delete-record`, asks first,
  then the Trash tab), each where it allows the record (a header action is told the list's context, the Trash tab's
  for a trashed record). Then the resource's `getHeaderActions('edit')` map (`'create'` on the create page), then a
  module's `Hata::headerActions('resources.<key>', page: 'edit')`; the list's record actions are another placement
  and do not change these. An action that names `staleNotificationTitle()` and has gone hidden between the page's drawing
  and the press shows that as a warning, and the card reads the record again; any other hidden action is a 403 (any
  action, wherever it stands). A header action runs on the runner (`mountAction('delete')`) with the page's record; a
  refusal reads the record again and stays. On a trashed record's page only Hata's trash actions show: a resource's
  own header action without `belongsToTrash()` is hidden there, as on the Trash tab. Each call checks again what
  opening the page checked (`view`, or `create` on the create page), and a context naming another record is a 404.
  `replicate` (`ReplicateAction`, off until `getHeaderActions('edit')` turns it on, "Replicate" above) stands between
  View on site and Delete. Since v0.32.0 the built-in View on site, Replicate, Delete and Delete for good stand in the
  header's "⋮" menu on every width, and Save and Restore (a primary action) stay buttons ("The header's "⋮" menu"
  below).
- **Side cards in a dialog** (v0.32.0; the owner's reason: take rarely needed things out of the editor's sight). A
  resource sends a built-in side card to a flyout with `publicationPlacement()`, `languagePlacement()` (each `'aside'`
  by default, or `'modal'`, `'menu'`) and `addressPlacement()` (`'title'` by default, `'aside'`, `'modal'`, `'menu'`);
  content types inherit them (decision 108). A `Section` does the same with `inModal()` ([forms](forms.md), "A section
  in a dialog"), a module's form card with the area `modal` ([admin-extensions](admin-extensions.md), "Form cards").
  The header offers each before Save, in the order Publication, Language, Address, then the sections, then the form
  cards, each showing its summary without a request: Publication the state with its colour dot (Draft, Scheduled,
  Published, following the card's values in the browser, `adminForm.publicationSummary()`; on the create page what
  Save would do), Language the record's language code (the translation chips under the title stay: they move between
  translations, the button opens the card), Address the slug (truncated; "No address yet" before a title), a section
  or card its heading and icon. With Publication in a dialog the header's Draft/Scheduled badge is left out (the
  button says it). `'modal'` (and a section or card without `inMenu`) is a button from `sm` up and an item of the
  header's "⋮" on a phone ("Card: summary", `resources.form.side_modal.menu_item`); `'menu'` (`Section::inMenu()`,
  `FormCard(..., inMenu: true)`) is an item of "⋮" on every width; `Section::inMenu(false)` and `inMenu: false` keep a
  button on every width. The flyout (`partials/admin/resources/side-modal`, a Flux `flyout` modal, 26rem, a section's
  40rem) is drawn **inside `<form id="record-form">` and the `adminForm` scope**, so the card's fields are the form's:
  the form's Save saves them (one save path; Enter and Ctrl/Cmd+S submit it; the leave-page warning counts them, and
  an open flyout of the form's own does not block it), "Done" only closes it, and closing keeps what was typed. A save
  refused with an error of the card (`publication.*`, `locale`, `address.*`, a section's fields) opens its flyout
  again, each failed save anew (keyed by `formErrorRound`), and `scrollToError()` reaches the field in it. Read-only
  and in the trash the button still opens the card, read-only. In the flyout a card is drawn without its frame and
  never folds, its heading the flyout's. The language card's own dialogs (translation picker, unlink) open from inside
  the flyout. Cost: none; the card is rendered as before, only elsewhere, and opening or closing makes no request.

  ```php
  public function publicationPlacement(): string { return 'modal'; }   // a header button "● Draft"
  public function languagePlacement(): string { return 'menu'; }       // an item of "⋮" on every width
  ```
- **The header's "⋮" menu** (v0.32.0; the owner's call: too many header buttons look ugly, so each item chooses in
  code). The shared page header (`<x-hata::admin.page-header>`, also a Hata page's and a list's, [hata-pages](hata-pages.md))
  draws each item as a button, as an item of one "⋮" menu (the rows' look, decision 35), or by the width:
  `Action::inMenu()` always in "⋮", `inMenu(false)` always a button, not called a button from `sm` up and an item of
  "⋮" on a phone, except a `primary` action, which stays a button. Save never folds. The buttons stand on the right at every page width: from `sm` up a long title wraps in its own column beside them, on a phone they go under it. A header `ActionGroup` in its
  default "⋮" look is no second menu: its actions join the one "⋮", set apart by a line (`mergesIntoHeaderMenu()`); a
  `button()` group stays a group. The "⋮" shows on every width when anything is always in it, else only on a phone when
  something folds; with a single item in the header nothing folds. The menu's order: the page's own items (the
  dialogs above), a line, the folded actions (phone only), a phone-only line, then the actions always in "⋮" (Hata's
  Delete and Delete for good last). A folded action is drawn twice, as its button and its item, both mounting the same
  action (`mountAction`), so the one actions modal serves both and nothing is asked of the server to fold; an action
  always in "⋮" is drawn once, as its item. Below `sm` the width toggle (which changes nothing there) is hidden. A
  built-in goes back to a button through the override map, or through a module's registry:

  ```php
  public function getHeaderActions(string $page): array
  {
      return $page === 'edit' ? ['delete' => fn (DeleteAction $action) => $action->inMenu(false)] : [];
  }
  // a module: Hata::headerActions('resources.machines', page: 'edit')->modify('viewOnSite', fn (Action $action) => $action->inMenu(false));
  ```

  **Markers** (for tests): the actions container `page-header-actions` (with `data-collapsed`/`data-expanded`, which the
  items' classes read), the menu `header-more` and its button `header-more-button`, a header action's button
  `header-action-<name>` (or its own `data-test`: `view-record`, `delete-record`, `force-delete-record`,
  `restore-record`), the same marker on an item always in "⋮", `header-menu-action-<name>` on a folded action's item,
  `action-<name>` on an item of a merged group; the dialogs' buttons `side-button-publication` (with
  `side-button-publication-<state>`), `side-button-language`, `side-button-address`, `side-button-section-<heading
  slug>`, `side-button-card-<key>`, their items `menu-side-publication|language|address`, `menu-side-section-<heading
  slug>`, `menu-side-card-<key>`, the flyouts `side-modal-<publication|language|address|section-<n>|card-<key>>`
  (`<n>` the section's place among the form's `inModal()` sections, shown or not) and their `side-modal-done`; every
  flyout's `<ui-modal>` carries `data-record-side`, which lets Ctrl/Cmd+S save while it is open (any other open dialog
  blocks it).
  **Folding.** The side cards fold under their headings (`<x-hata::admin.collapsible-card>`, Alpine, no request), each
  kept folded or open in the browser under `hata.collapsed.<target>.publication|language|address` (per form, shared by
  every record: a preference) and opening when an error of it appears (`publication.*`, `locale`, `address.*`): the Publication card and the Address card start open,
  the language card folded (owner 2026-12-17; its heading still shows the record's language code and the
  translations' count). `collapsibleSideCards(): bool` (true) turns it off for a resource. A form card with a `heading`
  folds the same way (`hata.collapsed.<target>.card.<key>`) unless `collapsible: false`; one without a heading draws its
  own and does not fold. A `Section` folds when it says so (`collapsible()`, [forms](forms.md)). The relation managers
  stay full width under the form.
  The header's back link reads `formBackLabel()` (the list's `pluralModelLabel()`; a block type's "Blocks"; null leaves the link out, as the home page's type does) and
  `showsFormBadge()` adds a badge with the resource's icon and `modelLabel()` (a block type's); a card that picks
  records (`FormCard(..., holdsLinks: true)`, as the Placement) makes the page mount the record picker. A resource
  that is not `isAvailable()` (a switched-off content type, or a site's resource that returns false) answers 404 on
  its list and form, on mount and on every update, and has no menu item.
- **The address** (a resource whose records have one: `publicAddress()`, a content type with pages;
  `ResourceFormPage::addressCard()`, `partials/admin/resources/address-field`, `data-test="resource-address"`) sits
  where `Resource::addressPlacement()` puts it. `'title'`, the default for every such resource, content types and
  site resources alike: a full-width field in the main column right after the title field (`recordTitleAttribute()`,
  in the title's card; drawn by `forms/fields` through its `afterField` hook), labelled "Address", as content's form
  always had it; when the main column does not draw the title field (none, hidden, or sent aside), the field takes a
  card of its own at the top of the main column. `'aside'`: the Address card in the side column after the Publication
  and language cards (`partials/admin/resources/address-card`, headed "Address", the input labelled "Address part").
  Filament has no such place (its slug is a plain `TextInput`), hence Hata's name. Either way the same content: the part in
  front of the slug shown read-only (the language's prefix, the base in the record's language, the parent's path;
  the shared `<x-hata::admin.address-input>`, which content's form draws too), the slug's input (`address.slug`,
  labelled "Address part"; empty, it is made from the title on Save; on a new record it follows the title, below), and for a saved record with an address that is
  not in the trash the full address as a link, and in the side card (`addressPlacement('aside')`) "Open on site" too (under the title the header's "View on site" is the one button) (`target="_blank" rel="noopener"`; "Preview on site" for an
  editor while the record is not public or its language is switched off; public is `Resource::isRecordPublic()`, by
  default the lookup's rule, the `resources` public source's `ResourceSource::isPublic()` (found through `Hata::publicSources()->find('resources')`;
  not public when a site removed the source), so a record a narrowed `getPublicEloquentQuery()` leaves out is a
  preview too: one `exists` query, on the edit page only, only for a resource that overrides the hook, and shared
  with the header's "View on site"; a content type's is content's lookup). A language missing from the base says the
  record has no page in it. **A new record's slug follows its title** (`address.follows`): a title field with
  `afterStateUpdatedJs('followSlug($state)')` (a content type's title has it; on a resource with `publicAddress()` the record title's field, the first non-numeric `TextInput`, gets it unless it declares its own) asks `slugFromTitle()` 400 ms after the
  title stops changing (`#[Renderless]`, no query, nothing rendered: one small request per pause, the same as the old
  entry form's) and puts the answer in the slug and in `address.auto`; the hint "Made from the title until you change
  it" shows meanwhile (`data-test="resource-slug-follows"`). Typing a slug takes it over (`follows` false); emptying it
  lets it follow again. On Save a slug still equal to `address.auto` is sent empty, so the writer makes the free one
  from the title (`-2`… when taken); a typed one is kept as typed (and refused when taken). A saved record's slug
  never follows. A new translation starts empty, a copy with the slug its copied title gives (following) (`slug` and
  `path` are never form fields, so `TranslationState` never copies them). Cost: none for a resource without public pages
  (the registry is read in memory) and none for a saved record whose parent the form keeps (the prefix comes from
  its stored path); one query for the parent's path on a new record with a parent or after the parent changed. The
  prefix follows the parent fields in the browser without a request, as content's does: the parent select's options
  carry their paths (`data-path`, read in the choices' own query; the shared `optionPath()` of
  `resources/js/address-prefix.js`), a search dialog's choice sends its path (`searchRelated()` gives `path`), and
  `adminForm`'s `addressPrefix()` puts the first parent field holding a record (the tree's, then the `under()` one's)
  after the root.
- **Saving.** Save in the header and in a sticky bar at the bottom (which marks unsaved changes), Ctrl/Cmd+S, a
  warning before leaving with unsaved changes, and "Save and go" from that warning, as on the entry form. A new
  record opens on its edit page after Save; a saved one stays. "Save and go" (`saveAndGo($url)`) stores the form,
  shows the "saved" toast on the form's page and dispatches `form-leave` with the address to go to (one of this site,
  else the resource's list); `adminForm` navigates there itself, so the toast stays through the navigation (a server
  redirect would land on the page Livewire prefetched before the save; [Hata pages](hata-pages.md), "In the
  browser").
- **`SaveRecord::handle(HataUser $actor, Resource $resource, ?Model $record, array $data, ?Closure $alsoSave = null,
  array $children = [], ?NewTranslation $translation = null, ?array $publication = null, ?array $address = null)`**
  (`Hata\Actions\Resources`) is the only way the form writes. It authorizes `create` or `edit`, validates the data and
  the rows again on the server (so a forged request is a field error), then in one transaction: the lifecycle hooks (below), the declared
  fields written with `forceFill` (nothing else from the request reaches the model; a field whose `dehydrated()` says
  no is left out, `dehydrateStateUsing()` applied), on a resource with public pages the
  address (below), the search index, `save()`, the relationship `Repeater`'s rows, the relationship `CheckboxList`s'
  related records (`sync()` or `saveRelationshipsUsing()`, a disabled option kept as stored), the media usages, the form
  cards (`$alsoSave`) and `afterCreate()`/`afterSave()`. Anything thrown rolls the whole save back. A `disabled()` field is left out of the
  rules and the written values (a new record gets its default; a relationship `CheckboxList` is left as it is).
- **A refusal from a hook.** A `Hata\Exceptions\ProtectedActionException` thrown during the save (`beforeCreate()`/`beforeSave()`,
  `afterCreate()`/`afterSave()`, a `CheckboxList`'s `saveRelationshipsUsing()`) rolls it back and the page stays, with the values as typed:
  `ProtectedActionException::because($key, $replace, field: 'roles')` shows its message under that field (error key
  `data.roles`, the first error scrolled into view), one without a field as a danger toast. Any resource may throw it,
  so a rule that needs the database (the last super admin) is checked inside the save's transaction. The transaction is the model's own connection's, so a model on
  another database is written atomically too; Hata's media usages (on the default connection) then run in a transaction
  of their own nested inside it (`RecordTransaction`).
- **Lifecycle hooks** (Filament 5's names; methods of `Resource`, empty by default, decision 109). Filament puts them
  on the create and edit pages and calls them without arguments; Hata's pages are generic, so they are the resource's
  and take the record and the data. Hooks take `(record, data)`, mutators `(data, record)` and return the data (an
  override may drop trailing parameters: `mutateFormDataBeforeSave(array $data): array` is valid). `$data` of the
  before/after hooks is the validated form values; the mutators get the stored values.

  | Hook | Runs | Where |
  |---|---|---|
  | `beforeFill(?Model $record): void` | before the form is filled, on opening the form and on the refill after a save | `ResourceFormPage` |
  | `mutateFormDataBeforeFill(array $data, Model $record): array` | a saved record only: its stored values of the shown fields (`field => stored value`, a relationship list's keys too) before they become form state (`formatStateUsing()`, `afterStateHydrated()` after it); keys no field declares are dropped, a field left out comes up empty | `Form::stateFor()` |
  | `afterFill(array $state, ?Model $record): array` | after the fill (and a new translation's copied values); returns the form state | `ResourceFormPage` |
  | `beforeValidate(?Model $record, array $data): void` | before the server validates; a `ValidationException` stops the save | `SaveRecord`, outside the transaction |
  | `afterValidate(?Model $record, array $data): void` | after validation | `SaveRecord`, outside |
  | `mutateFormDataBeforeCreate(array $data): array`, `mutateFormDataBeforeSave(array $data, Model $record): array` | on the stored values (after `dehydrate()`, the publication, the disabled fields' defaults), before the shared values and anything is written; a key it adds reaches the model (`$data['user_id'] = …`), while the request still cannot add one | `SaveRecord`, in the transaction |
  | `beforeCreate(Model $record, array $data): void`, `beforeSave(…)` | before the values are put on the record | in |
  | `afterCreate(Model $record, array $data): void`, `afterSave(…)` | after the rows, relationships, media usages and form cards | in |
  | `beforeDelete(Model $record): void` | before the delete or the move to the trash | `DeleteRecord`, in |
  | `afterDelete(Model $record): void` | after the row is deleted or trashed (with its subtree) | `DeleteRecord`, in |
  | `afterCommit(Model $record, string $operation): void` | once the transaction committed (`create`, `edit`, `delete`), through the connection's `afterCommit()`: inside an outer transaction it waits for that one, and never runs on a rollback | `SaveRecord`, `DeleteRecord` |

  Order on create: `beforeValidate`, validation, `afterValidate`, then in the transaction `dehydrate()` (fields'
  `beforeStateDehydrated()`), `mutateFormDataBeforeCreate`, `beforeCreate`, the write, `afterCreate`; then
  `afterCommit`. Edit is the same with `…Save`. Anything thrown inside the transaction rolls the save back
  (`ProtectedActionException` with a field shows under it). A record already in the trash is not trashed again and
  runs no hook; `RestoreRecord`, `ForceDeleteRecord`, `SetRecordStatus` and the prune run none (`purging()` is the
  purge's). A hook that serves both operations is a private method called from both, as in Filament. A subclass of a resource
  that overrides a hook its parent uses calls `parent::` (`ContentType` uses `beforeCreate()` and `beforeSave()`: a
  term's publication, the group's shared copy, the language guard of decision 63). Cost: plain
  method calls, no query.
- **The address in `SaveRecord`** (a resource with public pages, `Resource::hasPublicPages()`; `$address = ['slug' => …]`
  from the Address card, null to leave the slug as it is). `SaveRecord` and the Address card call `ResourcePaths`
  directly: `lockForSave($resource, $record, $withGroup)`, `beforeSave($resource, $record)` (the typed slug put on the
  record, checked; called when the card sent one) and `prefix($resource, $record, $locale)` (the card's prefix); the
  model events build the path. `Resource::pathIndex()` names the columns of the unique index that holds the path, in
  memory: how `SaveRecord` tells a lost race for a path. Content types are such resources (6b), on the shared
  `entries` table. The slug's format is checked with the fields (`PublicSlug::FORMAT`).
  Then, inside the transaction before anything is written (through `Hata\Support\PublicSite\SaveLock`):
  `ResourcePaths::lockForSave()` locks the parent's row (the tree's, else the
  `under()` one's, whichever the foreign keys name) and the record's own, the parent's table first and keys in order
  within a table, and reads them fresh. The record must still be out of the trash with the language and path it was
  loaded with (`resources.form.address.changed_meanwhile` on `address.slug`); the parent must still exist (`parent_gone`),
  be out of the trash when it is being chosen (`parent_gone`: nothing live is filed under a trashed record), be in the
  record's language when a parent is being chosen or the language changes (`parent_language`; a record that keeps both
  stays saveable), be a record its resource `ownsRecord()` (`parent_type`: on a shared table a key may name another
  resource's row, whose moves would never reach the record; checked in memory, by every save's `saving` hook too) and
  not be the record or below it in that language (`parent_below`), each on the parent's field
  (`data.<foreign key>`, else `address.slug`). The locks are always taken in one order: an `under()` parent's row in its
  own table first, then in the record's table one key-ordered `SaveLock::rows()` statement for every row the save needs
  there (the translation group's rows when the save writes `shared()` values to them, the record, a parent of its own
  tree), so two editors saving the translations of one group, or a record and its parent, never hold a row each while
  waiting for the other's. Slug errors are always keyed `address.slug`. The path is then built from the locked parent
  row, never a stale one the page loaded. A typed slug is checked under it by `Hata\Rules\ResourceSlug` (the shared
  `Hata\Rules\PublicSlug` checks: `resources.form.slug.format`, `reserved` (a
  `ReservedSlugs` name at the first level below the base), `too_long` (a path over 255 characters), `taken`,
  `taken_trashed` (held in the language by any record of a resource that shares the base)), so in the admin a clash is
  an error, never a silent `-2`; a rename or move that would give a record below a path over 255 characters is
  `descendants_too_long` on `address.slug` (the trait's check, below); an empty slug is made from the title by the
  trait, with `-2`, `-3`… on a clash. One query per locked table and one per resource sharing the base for a typed slug.
- **A `DatePicker` on the record's day keeps the stored value.** When a `DatePicker` submits the day the record already
  holds, the attribute is left as it is, so a time it holds is not cut to midnight.
- **`DeleteRecord::handle(HataUser $actor, Resource $resource, Model $record)`** authorizes `delete`, then in one
  transaction on the model's connection (as the save's): `beforeDelete()`, the record's media usages, the row, `afterDelete()`. A foreign key that refuses the delete keeps the record
  and the refusal says it is in use. Delete on the edit page is its header action `delete` (the same ready class).
- **Read-only form.** A user with `view` but not `edit` sees the record read-only, as with content, and every write
  of a read-only form is a 403 (row actions of a relationship `Repeater` too).

**Media fields** (`MediaFile`, `Gallery`, `RichEditor`). Their usages are recorded on save and forgotten on delete. The
model should also implement `Hata\Contracts\UsesMedia` and use `Hata\Resources\Concerns\UsesMediaAsResource`.
Without them the usages are still recorded, but the media library cannot name the record or link to its edit page,
and deleting a file does not take it out of the field. A deleted file is taken out of the record as it is then, read
again under a row lock (`MediaUsage::forgetAll()`), so a save made meanwhile is kept. A file field that only a relation
manager's own `form()` declares loses the id too; rich text there keeps the dead image.

```php
class Equipment extends Model implements UsesMedia
{
    use Searchable, UsesMediaAsResource;
}
```

## Header and footer widgets

A resource's list, create and edit pages draw widgets under the page header and after the content (v0.27.0;
[widgets](widgets.md), "Header and footer widgets"). Hata's list and form pages are generic, so the resource declares
them, as with the lifecycle hooks (decision 109):

```php
public function getHeaderWidgets(): array
{
    return [EquipmentStatsWidget::class];          // over the list, told $tableFilters
}

public function getRecordFooterWidgets(): array
{
    return [EquipmentGalleryWidget::class];          // under the edit page, given $record
}
```

- Targets for a module: `resources.<key>` (the list; chain `resources.*`, `resources.<key>`),
  `resources.<key>.create` and `resources.<key>.record` (each its own only); a content type's are `content.<type>`,
  `content.<type>.create`, `content.<type>.record` (lists chain `content.*` and the type's group). Hata's users and
  roles take `resources.users`, `resources.roles` and their `.create` / `.record`.
- On the edit page the page header and the header widgets sit before `<form id="record-form">` and the footer widgets
  after it (Save is `type="submit" form="record-form"`, Ctrl/Cmd+S still saves), so a widget's inputs never submit
  the record.
- A replaced page (`getPages()`) that implements `Hata\Widgets\HasPageWidgets` (with `Concerns\DrawsPageWidgets`)
  gets them drawn by the shared header and central area; Hata's own list and form pages do.
- Cost: a resource with no widgets and none registered skips the registry: the same queries as before (asserted).

## Permissions, menu and routes

A resource appears in the admin when it is registered through `config('hata.resources')` or
`Hata::resources()->register()`, and in another panel when that panel lists it (`Panel::resources()`); one class in
several panels has one key and one set of permissions, a route and a menu item per panel. Records the engine reaches
go through `recordQuery()` (`getEloquentQuery()`, then the panel's scope, [panels](panels.md)).

- **Permissions.** `<key>.view|create|edit|delete`. The list opens with any of `view`, `edit`, `create`; the create
  page with `create`; the edit page with `view` on the record (read-only without `edit`); a delete needs `delete`.
  A super admin passes every check except on a read-only resource.
- **Menu.** The group `data` (label "Data", order 700, collapsible, shown only when it has items) and one lazy item per
  resource, key `resources.<key>`, with the resource's `navigationIcon()`, `navigationGroup()`, `navigationSort()` and
  `navigationParentItem()`. It shows to a user who may open
  the admin and the list. No query: the labels and permissions come from code.
- **Routes** (`routes/admin.php`, registered once every provider has booted): `resources/{resource}`,
  `resources/{resource}/create` and `resources/{resource}/{record}/edit`, named `admin.resources.index|create|edit`,
  `{resource}` constrained by `Resources::pattern()`. `resources` is one of the admin's own first segments. A resource
  in a cluster has the cluster's routes instead ("Resources in clusters").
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
- **Doing without a page.** `'create' => false` or `'edit' => false` leaves the page out, for a resource whose records are made
  and changed in actions of its list (Filament's simple resource): `hasPage()` is false, so the built-in Create and Edit and the
  rows' links go, a core or clustered resource gets no route, and the generic address answers 404. The list cannot be left
  out. Hata's own is `ChannelResource`.
- **A host route can shadow them.** A site's own catch-all route with several segments under the admin path,
  registered before the resource routes, answers their addresses first.

## Resources in clusters

A resource may be a tab of a cluster of Hata pages ([hata-pages](hata-pages.md), "Clusters"), as in Filament
(`Resource::$cluster`). Hata's own All blocks is one (decision 114).

```php
public function cluster(): ?string
{
    return CatalogueCluster::class;
}

public function slug(): string
{
    return 'items'; // its segment in the cluster; key() by default
}
```

- **Routes.** In the admin its pages are at `<admin>/<cluster key>/<slug>` (the list), `…/<slug>/create` and
  `…/<slug>/{record}/edit` (those it has: a group has its list only), named `admin.<cluster key>.<slug>.index|create|edit`
  (`<panel id>.…` in another panel), with the route defaults `resource` and `cluster`; they are registered with the
  cluster's pages (`PanelRoutes`), never by its kind's routes, so `resources/{resource}` and `content/{resource}` do
  not answer it. `getUrl()` and `Panel::route()` know the names. A page replaced by `getPages()` takes the same
  address and name.
- **Tabs, redirect and menu.** It is a tab of the cluster (`Hata\Pages\ResourceClusterEntry`, the `ClusterEntry`
  interface the cluster's redirect, tab bar and menu entry read for pages and resources alike: tab id
  `resources.<key>`, so the hook `cluster-tab-resources.<key>`; label `pluralModelLabel()`, icon, order
  `navigationSort()`, the list's address). It opens for a user the list opens for (`view`, `edit` or `create`) while
  the resource `isAvailable()`. It has no menu item of its own: the cluster's entry stands for it, current on its
  routes (`admin.<cluster key>.<slug>.*`). `activatesClusterMenu(Request $request): bool` (false by default) lights the
  cluster's entry on pages a route name cannot tell apart, such as a group's members' forms at their own addresses
  (All blocks: the forms of block types); it is asked on every page of the panel that none of the cluster's routes
  match, so it must not query. The entry's `current` closure is added to the route match (`AdminMenuItem::$current`
  is or'ed with it).
- **The tab bar** is drawn on its list and forms by the trait `Hata\Livewire\Admin\Concerns\ShowsResourceCluster`
  (a Livewire `rendering` hook, so a page's own `rendering()` keeps it), which `ResourceListPage` and
  `ResourceFormPage` use. A page replaced by `getPages()` that does not extend them adds the trait to show the bar
  (an opt-in: without it the page works, with no bar). The width follows the cluster's rules ([hata-pages](hata-pages.md),
  "Clusters").
- **Refusals** at registration (`InvalidArgumentException`, code only): a core resource or a content type in a cluster
  (their routes are Hata's own); a cluster that is not a `Cluster`, or has a path of its own (outside the panels a
  resource has no routes); a cluster keyed `pages` or `clusters` (`Pages::ROUTE_NAME_SEGMENTS`: its resource's route
  names would read as a page's or a cluster's); a slug that is not lowercase letters, digits and hyphens; a slug a
  page or another resource of the cluster already has (a page added later at a resource's slug is refused while the
  routes register). `hata:cluster` refuses the keys `pages`, `clusters` and `blocks` too.
- **Cost.** Code only: the cluster is made once per class, the tabs and the menu entry are read from the registries
  and the user already loaded.

## Resource groups

A resource group lists the records of several resources over one model in one list (decision 114). Filament has no
such thing; Hata needs it for All blocks, the one list of every block type the owner asked for on 2026-12-01, and a
site may use it for its own resources of one table. `Hata\Resources\ResourceGroup` (abstract) extends `Resource`:

| Method | |
|---|---|
| `members(): list<Resource>` (abstract) | the resources it lists, in the order their kinds are offered; read often, so built from the registries, no query |
| `memberFor(Model $record): ?Resource` (abstract) | a record's member from its own attributes (blocks: `type`), never by query; null when none owns it (a kind switched off since the page was drawn) |
| `scopeToMembers(Builder $query, array $members): void` (abstract) | narrows a query to these members' records: for one table with a column telling them apart, one `whereIn` |
| `recordResource(Model $record): Resource` (final) | the record's member, `AuthorizationException` when none; on a plain resource `$this` |
| `memberColumns(): list<string>` | the attributes `memberFor()` reads, selected where the group reads bare rows (the list's translations, `ResourceTranslations::load()`, which then tells rows apart in memory: a row no member owns, or of a member the user may not view, is hidden, no query); none by default, and then the translations go through `membersQuery()` over the members the user may view (one query more) |
| `getEloquentQuery()` | the members' scope over every member; a group adds conditions with `parent::getEloquentQuery()->…` |
| `membersQuery(array $members)` (final) | `recordQuery()` narrowed to these members (those that are not the group's own are left out, in memory), the members' scope applied once: the list's rows, counts and bulk scope over the members the user may view |
| `can($action, $user, ?$record)` | with a record its member decides through its own `allows()` (its `readOnly()` included); without one, yes when any member allows the action ("may list", "may create") |
| `allowedMembers(string $action, HataUser $user)` | the members allowing the action, in `members()`' order; asked once per action and user in a request (`Hata\Support\Resources\ResourceGroupAccess`, scoped) |
| `listedMembers(HataUser $user, array $filters)` | the members the list holds for the filters' raw values: `allowedMembers('view')` by default; a group whose filter picks members narrows them (All blocks' Type), and `ListContext::$types`, the create control and "Empty the trash" follow. No query |
| `createActions(HataUser $user)` | the members the list's create control offers: allowing `create` and having a create page |
| `trashMembers(HataUser $user)` | the members whose trash "Empty the trash" may empty: those the user may view and delete from |
| `emptiedMembers(HataUser $user, array $filters)` | `trashMembers()` among `listedMembers()`: what "Empty the trash" empties with the list's filters; none hides the button, and a forged call is a 403 |
| `prunableMembers()` | the members the list's prune reaches (`PruneRecordTrash::forResource()`): `members()` by default; a group whose members can be switched off returns them too |
| `refusedMessage(int $count, string $line)` | the text of a bulk action's refusal for records the user may not change through their members; the action's own line by default |
| `emptyTrashScope(ListContext $context): ?string` | what the "Empty the trash" dialog adds about its scope; null for the plain dialog |
| `isAvailable()` | while it has a member: without one its list is a 404 |

What a group is:

- **One list, several resources.** The list engine stays single-resource and asks the group what it asks any
  resource; wherever it holds a record it asks `recordResource()`: the core list entries (Edit, View, View on site,
  the status column), `HasListExtensions` where a row action is authorized, the resource actions `DeleteRecord`,
  `RestoreRecord`, `ForceDeleteRecord`, `SetRecordStatus` (per record, bulk too), `EmptyRecordTrash` (per member) and
  `PruneRecordTrash`. Each record is acted on with its member's permissions, title, edit page, `purging()` and hooks.
  A bulk action counts the records a member refuses and reports them with `refusedMessage()`.
- **It owns nothing.** No rows of its own, no permissions, no public pages (`publicAddress()` final null), no search
  index, no form (`form()` final `[]`, `hasPage()` true for `index` only: a row's edit link and the create control lead
  to the member's pages), no menu item (a cluster or a parent item shows it), never `readOnly()` (final false: its
  members decide). It is registered in `Resources` so the list, its routes and the list context find it, and every
  consumer that walks the resources to act on data or register something skips it (`Resource::isGroup()`): the
  prune, the reindex commands, the permission registration, the menu, the sitemap, `Resources::forModel()`.
- **Refused at registration** (`checkMembers()`, in memory): a member that is itself a group, of another model than
  the group's, that disagrees with the others on publishing, trash or translation (one list has one set of tabs), or
  a tree (`treeRelation()`: the subtree rules are not carried over a group). A member registered after its group is
  checked by the same rules one at a time (`checkMember()`): `ContentTypes::register()` checks every block type
  against All blocks, whenever a module registers it.
- **The list.** Publication tabs and the status column while any member `publishesInForm()`; the language filter, the
  search and registered entries as on any list of the group's model and target. The header's create control is the
  group's (`hata::partials.admin.resources.group-create`): one member a button labelled by its `createLabel()`
  ("Add", `hata::resources.list.create`, by default; a content type names its own), several a dropdown labelled by the
  group's `createLabel()` with an item per member, the narrowed member first with the others beside it ("Other kinds",
  `hata::resources.list.create_other`). The empty state carries the same control.
- **Cost.** A method call per record (`memberFor()` reads attributes); the members' access asked once per action and
  user in a request; no query of its own. All blocks lists every block type in four queries whatever their number
  ([blocks](blocks.md), "All blocks").

## Core resources

A core resource is one of Hata's own sections drawn by the resource pages: its `kind()` is `ResourceKind::Core`. A
content type is the third kind (`ResourceKind::Content`; `Hata\Content\ContentType` extends `Resource`, see
[content](content.md)): `ContentTypes::register()` hands each type to `Resources::registerContent()` (only when the
`Resources` registry is already built; building it registers every content type it finds), which accepts it without
registering permissions (`ContentTypes` registered them under its key, which is therefore not refused as taken),
without reading its model (no `Entry` is made at registration, so registering costs no query and boots no model), and
without the form and column checks of a site's resource. It is left out of `Resources::pattern()`, of `forModel()`, of
`searchable()`, of the panel routes and of the Data menu group: content's routes `admin.content.create|edit` serve it
on the same Livewire pages (`hata::admin.resources.create|edit`, route default `resource` = the type's key), and its
menu items are content's. The trash prune, the search reindex and `hata:admin` leave it to content's own. Hata's are `UserResource` (`docs/specs/users.md`), `RoleResource` (`docs/specs/roles.md`), and `FormMessageResource`, `FormResource` and `ChannelResource` (`docs/specs/inbox.md`; without a config key for a subclass). Hata registers
its core resources before the config's (`ResourcesServiceProvider`: users, roles, form messages, forms, channels, templates, payments, payment gateways, redirects); a site never lists one in
`resources`, and changes it by naming a subclass in its own config key (`hata.users.resource`, `hata.roles.resource`,
refused at boot unless it is Hata's class or a subclass of it).

| | A site's resource | A core resource |
|---|---|---|
| Address and route names | `<admin>/resources/<key>`, `admin.resources.index\|create\|edit` | `<admin>/<key>`, `admin.<key>.index\|create\|edit` (the same Livewire pages, with the route default `resource = <key>`); outside `Resources::pattern()` |
| Permissions | `<key>.*`, registered by the resource | Hata's own group of the key (`users.*`, `roles.*`), not registered again; the key may be a permission group |
| Menu item | `resources.<key>`, lazy, in `navigationGroup()` | Hata's own item (`users`, `roles` in `administration`) |
| Labels | `hata_resources.<key>.*` | Hata's own (`hata::users.*`, `hata::roles.*`) |
| Model | `$model`, checked when it registers | `getModel()`, resolved when first asked for; at registration only its key is checked, when the model can be read yet: an auto-incrementing integer, as the pages address a record by id (a ULID or UUID user model is refused with a message naming `hata.users.resource` and the model) |
| Search | needs the `Searchable` trait | the list searches the model's own index (`HasSearchIndex`, which fills `search_index` itself, or the column its `searchIndexColumn()` names); a `searchable()` column or `searchableInList()` field is refused at registration unless the model uses `Searchable` (only that index is filled from them), checked when the model can be read |
| Trash | a `SoftDeletes` model has one | never (`trashes()` is false): a soft-deleting host model deletes through its own `delete()`, and no Trash tab, Empty trash, delete for good or prune touches its rows |
| Public pages | optional | none: `publicAddress()` is refused |
| Content width section | `resources.<key>` | the key (`users`, `roles`), as before |
| Extension target | `resources.<key>` and `resources.*` | the same: `resources.users`, `resources.roles` |

The generic pages, actions and registries build addresses through `getUrl()` / `hasPage()`, never by route name.
`hata:resource` refuses the key of a core resource and points at the subclass.

## Read-only resources

`readOnly()` returning true makes a resource that only shows its records: no Add, no Delete, no bulk actions, the
form opens for viewing only, and `SaveRecord`/`DeleteRecord` refuse every write whatever the user's permissions
(`allows()`). Only `<key>.view` is registered, and `<key>.export` with an exporter. Hata's `edit` row action reads "View" (with the eye icon) for a user who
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

## Translations, publishing and trash

Each is switched on by a line in the model's migration and a trait on the model; a resource reads the traits once
(`isTranslatable()`, `publishes()`, `trashes()`), so a resource without them costs nothing more.

| Migration | Model | Gives |
|---|---|---|
| `$table->translatable()` | `Hata\Resources\Concerns\Translatable` | `locale` (string 12, not null) and `translation_group` (ULID, not null), unique together, and an index on `locale`: a record per content language, linked by the group |
| `$table->publishable()` | `Hata\Resources\Concerns\Publishable` | `status` (string 16, `draft` by default) and `published_at` (nullable `dateTime`, as content's), with an index on both |
| `$table->softDeletes()` | Laravel's `SoftDeletes` | a trash |
| `$table->authored()` | `Hata\Resources\Concerns\HasAuthor` | `author_id`, a nullable key of the site's users (`Hata::userModel()`'s table), emptied when the user is deleted; `author()` (`BelongsTo` the user model) |
| `$table->templated()` | `Hata\Resources\Concerns\HasTemplate` | `template`, a nullable string of 100: a key of the theme's templates an editor chose (`chosenTemplate()`), or null for the resource's own `template()`, which still wins |
| `$table->sluggable()` | `Hata\Resources\Concerns\HasPublicAddress` | `slug` and `path` (nullable `string`s, as `entries`': a record without a path has no page yet), unique `(locale, path)` when the table has a `locale` (call it after `translatable()`), else unique `(path)` (rows without a path are allowed: NULLs differ on every database), the database's backstop against two records at one address (see "Saving" under "Public pages: slugs, paths and redirects"); `sluggable(existingSlug: true)` keeps a table's own `slug`. Old paths are rows of Hata's `resource_redirects` (`resource` key, `locale` nullable, `path`, `record_key`; unique `(resource, locale, path)`) |

- **`Translatable`**: a record created without a group starts one of its own (a new ULID), and one
  created without a `locale` (a seeder, an import, a single-language site) gets the site's default content language.
  **The group column seam**: the model names its group column (`translationGroupColumn()`, `translation_group` by
  default), makes a new group (`newTranslationGroup(): string|int`, a ULID by default) and is told when a group gained
  or lost a record (`touchTranslationGroup($group)`, nothing by default), inside the change's transaction. Content's
  `Entry` keeps `entry_group_id`, inserts an `entry_groups` anchor row of its type as a new group, and moves the row's
  `updated_at` (the sitemap's Last-Modified) or deletes it when no record is left in it. `groupRecords()`, `SaveRecord`,
  `LinkTranslation`, `UnlinkTranslation`, `RestoreRecord`, the group locks, `ResourceTranslations::load()`, the
  translation picker, a relationship `Select`'s translation, the public alternates and the menu links read the column
  through `TranslationGroup::column($model)`; `SaveRecord` tells the model when a new translation joined a group.
  `scopeInLocale($locale)`; `groupRecords()` (a `hasMany` on the same table by `translation_group`: every record of the
  group, this one included, trashed ones left out; a site's own code eager-loads it for many records, while Hata's
  chips and card read the group with `ResourceTranslations::load()`, below); `translations()` (the others, from the
  loaded `groupRecords`, never a query per record); `translationIn($locale)`. A trashed translation still holds its
  language (the unique index counts it), as in content.
- **`Publishable`**: casts `status` to `Hata\Enums\EntryStatus` (`Draft`, `Published`) and `published_at` to a date;
  `state()` (`EntryState`: `Draft`, `Scheduled`, `Published`), `scopeInState($state)`, `scopePublic()` (published,
  the date reached, not trashed) and `isPublic()`. The states have one definition, shared with content records:
  `Hata\Support\Content\PublicationStates` (`apply()` in SQL, `of()` for one record). A `published` status without a
  date is a draft.
- **`SoftDeletes`**: registering accepts it. Delete then moves the record to the trash ("Trash in the admin", below).
- **`shared()`** (on a `Translatable` model only): one value for every translation, a real column in every row of the
  group, so filters and sorts work in any language. Never on rows (`Repeater`) or on a relationship `Select` to a
  `Translatable` model (Registering). A shared field in a JSON column (`shared.price`) shares the whole column.
- **An existing table with rows** becomes translatable in a migration of the site: add the columns nullable, give every
  row a language and a group of its own, then make them not null:

```php
Schema::table('products', fn (Blueprint $table) => $table->translatable(nullable: true));

\Hata\Resources\Translations::fill('products'); // the default content language; or fill('products', 'uk')

Schema::table('products', function (Blueprint $table) {
    $table->string('locale', 12)->nullable(false)->change();
    $table->ulid('translation_group')->nullable(false)->change();
});
```

  `Translations::fill(string $table, ?string $locale = null, string $column = 'translation_group')` gives each row without a group a new ULID
  and, where it has none, the language: 500 rows per chunk by `id`, a transaction per chunk; rows that have a group
  are left alone, so it may run again.
- Translations, publishing and the trash in the admin: below.

### Saving translations

- **A new record**: `SaveRecord::handle(..., ?NewTranslation $translation = null)`; `Hata\Resources\NewTranslation($locale,
  $source = null)` names its language and, for a translation, the record whose group it joins. The language must be a
  switched-on content language (else a `locale` error, `resources.translations.inactive`); without a `NewTranslation`
  it is the default one. The source must be a record of the resource that `getEloquentQuery()` shows the user (else
  `AuthorizationException`); without one the record starts a group of its own. A group that already has the language
  (a trashed translation too) is a `locale` error (`resources.translations.taken`), also when another save stored it
  after the check: the `(group, locale)` unique index refuses the write and the save answers with the same error, read
  from the database's message with no query (also for a language move beaten the same way).
  A saved record stays editable in a switched-off language.
- **Moving a saved record to another language** (decision 63): `SaveRecord::handle(..., new NewTranslation($locale))` on a
  saved record whose language differs moves it in the same save, checked before anything else: the language must be
  switched on (`resources.translations.inactive`), its group may hold no record in it, a trashed one counted
  (`resources.translations.taken`), and nothing may be filed under it in its tree (`treeRelation()`), trashed
  children counted (`resources.translations.move_has_children`); each is a `locale` error. The data is then validated
  in the new language and the address engine moves the path, keeping the old address as a redirect.
  On the form a saved record's language card offers its own language and the switched-on ones its group lacks
  (`moveChoices()`, `data-test="record-locale-move"`, an option `locale-move-<code>`); choosing one changes the form in
  place and stores nothing (the parent becomes its translation in that language, the terms theirs, the slug stays and
  the address line shows the new prefix), and Save moves it. `loadedLocale` (locked) is the saved record's language, so
  a form left open never moves a record back that was moved elsewhere.
- **`unique()`** on a `Translatable` resource checks within the record's language (a new one's from `NewTranslation`),
  trashed rows counted, as a database unique index would.
- **Shared values**: a save by a user who may `edit` writes the `shared()` fields to every other record of the group,
  trashed ones too, in the save's transaction: one `UPDATE … WHERE translation_group = ?` (their `updated_at` moves),
  whatever the resource's scope (shared means one value for the group), run when a shared value changed or a
  translation joined. Such a save first locks the group's rows in key order (`lockForUpdate()`, as linking does), so
  two editors saving shared values on two translations of one group wait for each other instead of deadlocking on
  MySQL or PostgreSQL. A shared media field's usages and, when a shared field is `searchable()`, the search index
  follow on each record (one query reads them). A translation saved by a user who may only `create` takes the group's
  shared values (read from the source) on its own row; what the form posted for them is ignored and the others are
  left alone. A shared field the form does not take (`disabled()`, `hidden()`, a `dehydrated()` that says no) keeps the
  group's value on a new translation, in a plain column as in a JSON one: its `default()` never applies there, so it
  never reaches the group. The creator's form draws them disabled, with a line in the translation callout saying why
  (`ResourceFormPage::sharedFieldsLocked()`, `data-test="shared-locked"`, `resources.form.translation.shared_locked`),
  as content's form does. A relationship value is never synced across a group.
- **Link and unlink** (`Hata\Actions\Resources`; both need `edit` on every record they change and refuse with a
  `ProtectedActionException`): `LinkTranslation::handle($actor, $resource, $record, $other)` moves `$other` alone into
  `$record`'s group (its former translations stay linked) and gives it the group's shared values, their media usages
  and its search index, and tells the model of both groups (`touchTranslationGroup()`: content's deletes the anchor row
  left empty); it refuses another resource's record, a trashed one, one already in the group
  (`resources.translations.cannot_link`) and a language the group holds, trashed counted (`resources.translations.taken`,
  also when the unique index refuses). The rows of both groups are locked in id order and the decision is taken from
  what the lock shows. Unlinking locks its group's rows in the same order, the record's own too, so neither deadlocks
  with a save of shared values. `UnlinkTranslation::handle($actor, $resource, $record)` gives the record a new group (the model's
  `newTranslationGroup()`, made inside the transaction once the record is known not to be alone), keeping its shared
  values (they are its own columns), and tells the model of the group it left; it refuses a trashed record (`resources.translations.trashed`)
  and one alone in its group, a trashed translation counted, or taken out of the group meanwhile (`resources.translations.alone`). Neither is an edit:
  `updated_at` stays.
- **`Resource::sharedDifferences($record, $other)`**: the shared fields whose value `$other` would change on linking,
  keyed by label, `['from' => …, 'to' => …]`, as stored (no query; the link dialog shows them through
  `SharedDifferences::forDialog()`).
- **Removing a content language** is refused while a registered `Translatable` resource has records in it, trashed
  ones counted: one `count` query per such resource, only when a language is removed, so the message names the
  resource and how many (`ContentLocaleException::resourceHasRecords($label, $count)`; see the languages spec).

### Translations in the admin

Everything here needs a `Translatable` model **and** a site with more than one content language
(`ResourceTranslations::shown()`); with one language there is no card, chip, filter or `locale` in an address, nothing
of it is read, and a new record still gets the default language.

`Resource::allowsTranslationRegrouping()` (true by default) says whether a record may leave its group or join another.
False (the home page's type, [content](content.md)) hides the card's Unlink (its own and a translation's), Choose and
the language-move select (`canUnlinkSelf()`, `moveChoices()`, `unlinkTarget()` and the slots' `canChoose`/`canUnlink`),
and `UnlinkTranslation`, `LinkTranslation` (`ProtectedActionException`) and `SaveRecord`'s language move
(`ValidationException` on `locale`) refuse them with `resources.translations.fixed`. In memory.

- **The language card** (`partials/admin/resources/language-card`), first in the form's side column (the form then
  has one): a new record of its own chooses its language in a select of the switched-on languages (`locale`, bound
  live: changing it empties the relationship `Select`s that follow the language, whose choices are now another
  language's); a new translation and a saved record show theirs, fixed (a saved record does not change language in
  this release; a switched-off one is marked "off"). Then a row per other language (the shared
  `partials/admin/translations/rows`): the translation's title linking to its form, with its state; "Unlink" (the
  page's `confirmUnlink(<key>)`, confirmed in a dialog, then `UnlinkTranslation`); for a missing language "Choose" and
  "Create" (a menu of "Empty form" and "Copy from <language>"). "Unlink this record from its translations" when its
  group has another record. A save's `locale` error (the language was just taken or switched off) is shown in the card.
- **The header chips**: under the title, the group's languages (`partials/admin/translations/chips`), each a link;
  on a new translation its own language is a dashed "+CODE" until it is saved, as content's form draws it
  (`ResourceFormPage::headerTranslationSlots()`).
- **The create page** reads the address: `?locale=<code>` (a switched-on language, else 404; without it the list's
  language filter remembered in the session `<target>.locale`, else the site's default); `?from=<id>` (a record
  of `getEloquentQuery()`, else 404; when its group already holds the language, trashed or not, the page redirects to
  that record) makes it a translation of that record, in the language fixed by the address, with a callout naming
  the source; `?copy=1` opens it as a copy. The form state is `Hata\Resources\TranslationState::for($resource,
  $source, $locale, $copy)` (`['data' => …, 'children' => …]`): the `shared()` fields hold the group's values, a
  relationship `Select` to a `Translatable` model the translation in that language of the record the source points
  at (else nothing), everything else its default; a copy also takes every other value of the source, media and
  relationship rows included (the rows without their ids); rows `sharedByTranslations()` are the group's own in both,
  with their ids; a `unique()` field starts empty in both. Saving passes
  `new NewTranslation($locale, $source)`. Nothing is stored until Save.
- **"Choose"** opens `hata::resource-translation-picker` (a component of its own, opened by the browser event
  `choose-translation` with the `locale`): the resource's records in that switched-on language that are not already
  in this record's group (decision 63, as Polylang offers: a record linked elsewhere is listed too, marked "already
  linked to <languages>", `data-test="link-candidate-linked"`, read for the shown candidates in one query),
  within `getEloquentQuery()`, newest first (by the creation date where the model keeps timestamps, undated rows last on
  every database, then by the key descending), each with its creation date in the site's display timezone; it lists them as soon as it opens, and a
  search narrows the same list in the same order, through the search index when the model is `Searchable`, else by a
  `LIKE` on `recordTitleAttribute()`; 20 shown, one more read to say there are more; two queries for the list (the
  list, the linked languages of the shown ones). With nothing and no search the dialog says "There are no <language>
  records yet"; with a search, "Nothing found"; closed, it runs no query. `pick()` takes only a record of that list
  (`candidateQuery()`, by the group stored when the dialog opened), so a record of this group is a 404. A record
  linked elsewhere is confirmed first: the dialog says it leaves its translations (they stay linked to each other,
  `data-test="link-leaves"`) and a second click links (`LinkTranslation` moves it into this group).
  When linking would change the chosen record's shared values (`sharedDifferences()`), the first click names them
  (from → to) as a person reads them (`Hata\Support\Resources\SharedDifferences::forDialog()`: a file by its name
  and thumbnail, an option by its label, a related record by its title, a toggle as Yes/No, a date in the interface's
  language, empty as "—"; one query for the files, one per related record) and a second click ("Link") links; the
  dialog's one "Cancel" closes it. Both records are loaded through `getEloquentQuery()` (`LinkTranslation` does
  not check it), so a record outside it cannot be linked (404).
- **Group reads.** The chips and the card read the group with `ResourceTranslations::load()`: every row of the
  group, trashed ones and those `getEloquentQuery()` hides too (the key, group, language, title column, and the state
  and trash columns where the model has them), one query; one more for the rows `getEloquentQuery()` shows, only
  when the resource overrides it or the model has a global scope other than `SoftDeletingScope` (a tenant scope). A translation the query hides keeps its language
  as taken, without a link or a title; a trashed one is struck through and links to its read-only form (Trash in the
  admin); a new translation into a language the group holds in the trash opens that record. An existing translation of a resource that is not publishable is green.
- **The list**: the chips, one wrapping line under each row's first column (the title, which keeps the row's link),
  as the content list draws them, so a phone sees them without scrolling the table; they are no registered column
  (`ResourceListPage::showsTranslations()`, the view `partials/admin/resources/translations-cell`): the record's own
  language filled, a translation green (published, or any when the model is not `Publishable`) or amber (draft or
  scheduled), a missing switched-on language a dashed "+" linking to its empty form for a user who may `create`. The
  page reads the groups once for its page, never per row. Hata's filter `locale` (order 5): "All languages" (the
  default; every record is a row) or one language (switched-off ones marked "off"), in the address as
  `filter[locale]` ("All languages" by default is **a change since 2026-12-14** for an existing translatable
  resource, whose list opened in the site's default language); its value is remembered in the session (`<target>.locale`: `resources.<key>.locale`,
  `content.<key>.locale`) as the language a new record starts in, and the list opens in it when the address names no
  language ("All languages" until one is chosen; choosing it again forgets the language). The filter is a
  registry entry on `resources.*` ([admin-extensions](admin-extensions.md)).
- **Switched-off languages** (decision 69): their records stay listed, filtered and editable, their chips dimmed; a
  new record or translation is offered only in a switched-on language (the select, the create and copy links,
  "Choose"; `?locale=` of a switched-off language is a 404).
- **Rights**: "Create" needs `<key>.create`, "Choose" and "Unlink" `<key>.edit` (the actions check it on every record
  they change); a read-only form offers neither. The card's "Unlink" button on a translation's row is decided by
  `allows('edit', $user, $row)` on the partly loaded sibling (its key, group, language, title column, `status`,
  `published_at` and `deleted_at` where the model has them), so a `can()` that reads other attributes sees them
  empty there; `UnlinkTranslation` checks again on the full record, loaded through `getEloquentQuery()`. A user who
  may only view the record has no Unlink, and a `confirmUnlink()` sent anyway answers 404 (the target is not offered),
  not 403 (changed in 6a: content's form answered 403).

### Publishing in the admin

Everything here needs a `Publishable` model (`Resource::publishes()`); a resource without it shows no tab, status,
Publication card or publish action and reads nothing of them. Publication is per record, so per language: a
translation has its own status and date.

- **The form**: the Publication card (`partials/admin/resources/publication-card`), first in the side column: the
  status (Draft, Published) and the publication date (`datetime-local`, in the site's display timezone
  `hata.panel.timezone`, stored in UTC), the page's `publication` (`['status' => 'draft'|'published', 'published_at'
  => 'Y-m-d\TH:i'|'']`). A new record starts **Published** for a user who may `edit` (it goes live on Save, dated
  then; decision 64) and as a **Draft** for one who may only `create`, whose card is disabled with a note
  (`data-test="status-locked"`); a new translation (an empty form or a copy) starts as a draft without a date. The
  header shows a Draft or Scheduled badge beside the chips. Save is labelled by what it will do, in the browser
  (`adminForm`'s `saveLabel()`, as content's): Publish or Schedule a record that is not that yet, Save draft for a
  draft (new or saved), else Save, on the header's button and the sticky bar's alike; under the date, a hint that a future date schedules the record and that an empty one is dated on
  save.
- **Saving** (`SaveRecord::handle(..., ?array $publication = null)`): `status` (`EntryStatus`) and `published_at` (a
  date in the display timezone, or empty) are validated with the fields, errors keyed `publication.status` and
  `publication.published_at`. Publishing or scheduling needs `edit` (`resources.form.publication.forbidden`; a creator
  saves a draft); a record published without a date is dated now; a draft keeps the date it is given. Without
  `$publication` the status and date stay as they are (a new record gets the column's default, a draft).
- **The list**: tabs All, Published, Drafts and Scheduled (the shared `partials/admin/lists/tabs`, `tab` in the
  address, `ResourceListPage::tabs()`), each with its count (`counts()`: one query of a scalar subquery per tab, over
  `getEloquentQuery()` with the registered filters, the language included, and not the search). A tab narrows
  `recordQuery()`, so a row or bulk action reaches only the tab's records (another id is a 404); an unknown tab is
  All; an empty tab says "Nothing in this tab". Hata's column `status` (order 30, from `md`): Published green,
  Scheduled blue, Draft grey, read from the row. "Publish" and "Unpublish" in the "⋮" menu (`publish` 15, offered for
  a draft or a scheduled record; `unpublish` 16, for a published or scheduled one) and in the bulk bar (`publish` 20,
  `unpublish` 21), immediate, with a toast. They need `edit` (none on a read-only resource) and are registry entries on
  `resources.*` ([admin-extensions](admin-extensions.md)).
- **`Hata\Actions\Resources\SetRecordStatus::handle($actor, $resource, $record, EntryStatus $status)`**: needs `edit`
  (else `AuthorizationException`) and a record that is not trashed (`ProtectedActionException`); publishing a record
  with no date, or with a date still ahead, dates it now (it goes live at once); unpublishing keeps the date. Only the
  status, the date and `updated_at` are written, through the model's `save()` (so the model's own events run), but
  the resource's save hooks (`beforeSave()`, `afterSave()` and the rest) do not: they belong to the form's save (`SaveRecord`). As a list handler it is
  `PublishRecord` and `UnpublishRecord` (each names its status), with `__invoke(Model|Collection $records, $actor,
  ListContext $context): string` like `DeleteRecord`'s: a bulk run counts what it changed and what it kept
  (`resources.messages.status_refused_many`).

### Trash in the admin

Everything here needs a `SoftDeletes` model (`Resource::trashes()`, `$table->softDeletes()`); a resource without it
keeps Delete as a delete for good, has no Trash tab and runs the queries it ran before. There are no new permissions:
`<key>.delete` trashes, deletes for good and empties the trash, `<key>.edit` restores; a read-only resource offers
none of it. The days a record stays in the trash are `hata.content.trash_days` (30), content's setting.

- **Delete** (`DeleteRecord`, Hata's row and bulk `delete` and the form's Delete) moves the record to the trash:
  the resource's `beforeDelete()` hook runs, then Laravel's `delete()`, then `afterDelete()`; its media usages stay, and so do its translations
  (a trashed translation still holds its language). The dialog says "Move the record to the trash?" with the days it
  can be restored in; the toast "moved to the trash". A record already in the trash is left as it is.
- **A tree's trash** (`treeRelation()`, `Hata\Support\Resources\RecordTree`; **a change since 2026-12-14 for an
  existing tree resource**, whose Delete trashed the one record): Delete takes the live records under
  the record (same language on a translatable resource, path under its path) along, with the record's own stored
  `deleted_at`, in one `UPDATE` (no model events for them); `handle()` returns their keys. The dialogs say how many go
  along (`resources.trash.with_descendants`, `data-test="delete-descendants"`; one count query when the dialog opens),
  and so does the toast (`resources.messages.trashed_with_descendants`). A bulk Delete takes the picked records
  parents first, and a record that went with its parent counts as deleted. `Resource::subtreeDenial($keys, $user)`
  may refuse the records below (null by default): the whole
  delete is refused with its text, and the dialogs show it (`DeleteRecord::denial()`). Restore brings the record's trashed
  ancestors back first (the prefixes of its path; they come back alone) and then the records under it that were
  trashed with it (the same stored `deleted_at`), so a restored record never sits under a trashed one; a record
  trashed on its own before stays in the trash. Those ancestors and records are restored by one `UPDATE` each, with no
  model events (the restored record itself goes through `restore()`), as the subtree is trashed: a site's observer of
  the model sees only the record acted on. A bulk Restore or Delete for good counts a record an earlier one already
  took (`handle()` returns the keys it took along) and does not act on it again; both take a tree's picked records
parents first, so a picked parent brings back (or takes) the records that went with it whatever the order of the picks. Delete for good (and Empty trash, the prune) takes every trashed
  record under the record's path with it; live records under it cannot exist. A trashed record keeps its path, so its
  address stays taken. Paths are compared as stored, so a record moved by hand outside Hata's writes is not followed.
- **The Trash tab** (last, set apart with its icon; after All, or after Published, Drafts and Scheduled on a
  publishing resource): the records of `getEloquentQuery()` in the trash (`onlyTrashed()`, spelled out as
  `Hata\Support\Resources\RecordTrash::only()`), the newest trashed first unless a sortable column is chosen; its count
  is one more scalar subquery of `counts()`. Hata's column `removal` (order 60, from `md`): "Will be deleted on
  <date>" (trashed + `trash_days`, in the display timezone), read from the row. In the "⋮" menu `restore` (needs
  `edit`) and `forceDelete` (needs `delete`, asks first); in the bulk bar `restore` and `forceDelete` (asks first).
  None of Hata's other built-ins are shown there (Edit, Delete, Publish, Unpublish); a site's or module's own action
  never shows there, whatever its `visible()` says (a forged call is a 403). A record or bulk action of the tab loads its
  records through the tab's query, so a live record answers "no longer exists" there (and the trash's actions are
  refused, 403, in the other tabs). The first
  column links to the record's read-only form. "Empty the trash" (the toolbar action `emptyTrash`, for a user with `delete`, while the
  tab holds records and nothing is searched; hidden, and a forged call a 403, while searching) asks first, naming how many
  records the tab holds with its filters (the language included), and deletes exactly those for good, as content's
  empties only the list's languages. An empty Trash tab says "The trash is empty" and how many days a record stays there.
- **The form of a trashed record** opens (the edit page reads the record with its trash) read-only: an "In the trash"
  badge beside the title, a warning callout with the day it is deleted for good, and in the header Restore and Delete
  for good (the header actions `restore` and `forceDelete`, each where it allows the record; Delete for good asks
  first, then goes back to the Trash tab); Save and Delete are not offered, and a forged save is a
  403. A trashed record is never offered as a relationship's choice (the default scope).
- **`Hata\Actions\Resources\RestoreRecord::handle($actor, $resource, $record): void`**: needs `edit`; restores the
  record as it was, in its group. A translatable record whose language a live record of its group now holds is
  refused (`ProtectedActionException`, `resources.trash.restore_taken`), its group's rows locked while it checks: the
  unique index of `$table->translatable()` counts trashed rows, so Hata's own actions never get there, but hand-made
  columns without the index may.
- **`ForceDeleteRecord::handle($actor, $resource, $record): void`**: needs `delete` and a record in the trash
  (`resources.trash.not_trashed`), checked again on the row locked inside the transaction (a record another request
  restored since it was read is kept, and counted as refused in a bulk delete), and is refused with the resource's `deletionDenial()` when it gives one
  (`ProtectedActionException`, as `DeleteRecord`); Empty trash and the prune bypass `deletionDenial()`, as they
  bypass the model events. Its media usages and the row (the model's `forceDelete()`, so its events run; the
  `beforeDelete()` hook ran when it was trashed) in one transaction. A foreign key that still refuses is the "in use"
  refusal (`resources.messages.in_use`) and the record stays in the trash; what points at it otherwise follows the
  site's own foreign keys.
- **`EmptyRecordTrash::handle($actor, $resource, ?Closure $narrow = null): int`**: needs `delete`; every trashed
  record within `getEloquentQuery()`, narrowed by `$narrow` (the list passes its filters), 200 per chunk, a transaction per chunk (`ForceDeleteRecord::purge()`: the rows still in the
  trash locked, their media usages and the rows, three queries, no model events; when a foreign key refuses the
  chunk, each row is tried alone and the ones in use stay).
- **`Resource::purging(array $keys): ?Closure`**: a hook run in a purge's transaction before trashed rows are
  deleted for good (`ForceDeleteRecord`, Empty trash, the prune), with their keys (the records under them included),
  final under the purge's row locks (on SQLite, which has none, a row restored meanwhile stays: the hook checks what
  it removes is left behind); the closure it returns runs after the delete. The purge's own statements (the
  children detached for the base, the redirects, the media usages, the rows) read the rows still in the trash
  themselves, as subqueries (`ResourcePaths::purging()` takes that query; a derived table where a child is of the
  same table), so a row restored meanwhile keeps its children, redirects and usages. Null by default; a content type removes the translation groups left
  empty.
- **`PruneRecordTrash::handle(): int`**: the same purge of what was trashed more than `trash_days` ago in every
  resource with a trash, the routable content types included, each narrowed by its `addressScope()` (6b), the block
  types included (v0.26.0; until then content's own prune held them) (whatever `getEloquentQuery()` narrows; a table shared by two admin-only resources once), the cutoff
  checked again under the purge's lock (a record restored and trashed again since the select keeps its new days); a
  `trash_days` below 1 prunes nothing, run by
  `php artisan hata:resources-prune-trash` ("Removed N trashed record(s).") scheduled `daily()`; a group is skipped
  there (its members are pruned as resources), and `forResource()` of a group prunes each of its
  `prunableMembers()`; a resource's list also prunes its own (`forResource()`) at most once an hour
  (`Cache::add('resources.prune_trash.<key>', …)`, a content type's list too), after the response is sent, so no cron is required.
- `RestoreRecord` and `ForceDeleteRecord` are the list handlers of `restore` and `forceDelete`
  (`__invoke(Model|Collection $records, $actor, ListContext $context): string`, like `DeleteRecord`'s: a bulk run
  counts what it did and what it kept).

## Public pages: declaring

A resource opts in to public pages in code (decision 100): `publicAddress()` returns a
`Hata\Resources\PublicAddress`, or null (the default: no public pages, nothing changes). What is public, at which
address and with which fields is the resource class's and the theme's, changed in the repository and deployed; the
admin has no switch for any of it.

```php
// EquipmentCategoryResource: a tree of its own
public function publicAddress(): ?PublicAddress
{
    return PublicAddress::base(['uk' => 'kataloh', 'en' => 'catalog'])->nestedIn('parent');
}

// EquipmentResource: filed under the categories, at their addresses
public function publicAddress(): ?PublicAddress
{
    return PublicAddress::under(EquipmentCategoryResource::class, 'category')
        ->fields(['model', 'summary', 'body', 'specs'])
        ->description('summary')
        ->image('photo_id');
}
```

| Shape | Declared with | Address |
|---|---|---|
| flat | `PublicAddress::base('dealers')` | `/<base>/<slug>` |
| a tree in itself | `->nestedIn('parent')` (a `BelongsTo` to the same model) | `/<base>/<parent…>/<slug>` |
| under another resource | `PublicAddress::under(Category::class, 'category')` (a `BelongsTo` to its model) | `/<parent's base>/<parent's path>/<slug>`, sharing the parent's base |
| at the root | `PublicAddress::root()` (`->nestedIn()` allowed), or `''` for a language in `base([...])` | `/<slug>` (`/<parent…>/<slug>` for a tree), beside content's pages |

- **The base** is one slug for every language, or `locale => slug`; a language missing from the array has no pages,
  no alternates and no sitemap lines in it. Each base becomes a reserved name for content's pages in its languages.
- **The root** (`PublicAddress::root()`, a base of `''` in every language, or `base(['uk' => '', 'en' => 'blog'])`, at
  the root in Ukrainian and at `/blog` in English): the records live at `/<slug>`. A resource `under()` a root owner
  files its records below the owner's paths, as below a base. Every root owner of a language, whatever its table (and
  content's pages, and a module's source at the root), shares **one address space** there: a path at the root is held
  once ("Public pages: slugs, paths and redirects"). A resource at the root has no list in that language (the bare
  root is the home page), so neither a list page nor a list sitemap line, and a theme needs no `list` view for a
  resource at the root in every language. A resource at the root must be translatable (a registration error
  otherwise). `Resources::atRoot($locale)` lists the root owners of a language in registration order (in memory),
  `Resources::isAtRoot($resource, $locale)` asks for one; `Resources::publicBases()` never returns `''`.
- **Several resources on one model** (content's types over `entries`, 6b): each must override both
  `ownsRecord(Model $record): bool` (is this record mine, in memory) and `addressScope(Builder $query): void` (narrow
  a query of the table to mine: `where('type', …)`), which must agree; a second public resource of a model is refused
  otherwise. `Resources::publicResourceOf($record)` finds a record's resource from an in-memory map by model class and
  `ownsRecord()` (no query); the address hooks use it, so a record no resource owns gets no path.
- **`pathIndex(): list<string>`** names the table's unique index of a path, which a duplicate-path refusal maps to
  `slug`: `(locale, path)` for a translatable resource, else `(path)`, by default; a shared table names its own
  (`entries`: `(type, locale, path)`).
- **Content as a public resource** (6b): a routable content type is a public resource of `entries`
  (`ContentType::publicAddress()`, [content](content.md), "Slugs, paths and redirects"): `root()` for a type without a
  base (`pages`, a root owner), else its base, `nestedIn('parent')` for a tree type. `Entry` uses
  `HasPublicAddress`, so every rule of this section holds for pages and posts; a block type has no address. Their
  public side is this source and `ResourcePage` too ("Public pages: routing", "the page and the list"; decision 111).
  The `Link` field's resource choices and a theme's `coversResources()` skip content types (an `entry` link names
  them, and a theme draws them with content's views, `content/<type>/…`).
- **`hasPublicList(): bool`** (true by default; false for a taxonomy): false answers 404 at the bare base and leaves the list out of the
  sitemap and the record's trail.
- **The fields** a record's page prints are none unless named by `fields()`, since an admin form may hold internal
  ones (costs, notes). Without it the built-in view shows the title, the image and the description.
- **`description($column)`** gives the head's description, **`image($mediaColumn)`** the head's image and the lists'
  picture; none without them.
- **An empty parent relation:** under `nestedIn()` the record is a root of the tree, at `/<base>/<slug>`, and is
  listed at the base; under `under()` it lives at `/<base>/<slug>` too (one address space, one uniqueness check) but
  is not listed (the base lists the parent resource's roots).
- **The model** uses `Hata\Resources\Concerns\HasPublicAddress` and its table `$table->sluggable()` ("Translations,
  publishing and trash": called after `translatable()`); the form declares no `slug` or `path` field, Hata adds the
  Address card ("The form"). A model without `Publishable` or `SoftDeletes` may have public pages: every row is public
  and nothing is trashed.
- `PublicAddress` is immutable and `Macroable`. The checks made at registration are listed under "Registering".
- **Every step of the public side is a method of the resource** (the table under "`Hata\Resources\Resource`" and
  "Public pages: the page and the list"); a module reaches every resource's pages through `Hata::publicViewData()`,
  `Hata::publicMeta()` and the events ([admin-extensions](admin-extensions.md), "Public pages").

## Public pages: slugs, paths and redirects

A record of a resource with public pages (`publicAddress()`, a model with `HasPublicAddress`) has a `slug` and a
`path` below its base: its parent's path + `/` + slug (the tree's parent through `nestedIn()`, else the `under()`
one), or the slug alone at the base (a root, a flat resource, a record `under()` nothing). The rules live in
`Hata\Support\Resources\ResourcePaths` and run from the trait's model events, so **every Eloquent save** (the admin,
an import, a seeder, a site's own code) keeps them, not only `SaveRecord`:

- **Saving** (`saving`): an empty slug is made by `Resource::slugFor()` (the slug of `getRecordTitle()`,
  transliterated in the record's language), every slug goes through `Hata\Support\PublicSite\Slugs::from()` in the
  record's language (content's rule, [content](content.md) → "Slugs, paths and redirects"; KMU 2010 for Ukrainian, which
  block slugs use too), and one with nothing left takes the resource's key. When the path is new or
  changes (the slug, the parent's foreign key or the language changed), or the record leaves the trash, the slug gets
  `-2`, `-3`… while the path is taken in its language by a record of any resource that shares the base
  (`Resources::sharingBase()`: one address space), trashed records included (`holder()`, `uniqueSlug()`; the candidates
  query and the `-2`, `-3`… loop are `Slugs::candidates()` and `Slugs::firstFree()`, shared with a block's
  internal slug). The resources sharing the base are asked one query per model (`ResourcePaths::byModel()`;
  several resources of one table, their `addressScope()`s joined with `or` by `ResourcePaths::narrow()`, cost one
  query together). A save that changes none of those costs no query; one that does reads the parent (one query
  when the relation is not loaded, a trashed parent included) and one query per model sharing the base. A reserved
  name (`ReservedSlugs`) at the first level below the base counts as taken (`ResourcePaths::isReserved()`).
- **At the root** (the record's base in its language is `''`) the address space is every root owner of the language
  (`Resources::sharingBase($resource, $locale)` gives `atRoot($locale)`), whatever its table, and the first segment of
  a root record (not one below a parent) may also not be any public source's base in the language (content's types',
  the resources', a module's: `PublicSources::isBase()`) nor a path another source at the root holds
  (`PublicSources::rootHolder($locale, $path, except: 'resources')`, its `holds()`: a module's source at the root; no
  query without one). Both count as reserved (`resources.form.slug.reserved` in the form, a suffix on a plain save).
  Content's pages are root owners themselves (6b), so a page and a root record exclude each other as two records of
  one address space (`taken`, `taken_trashed`, or a suffix), both ways; an old path in `resource_redirects` is taken
  over by either, its redirect going. A module's source at the root asks `ResourceSource::holds()` →
  `ResourcePaths::holdsAtRoot()` (one query per root table and one for the redirects). The redirects a new path frees are those of every root owner of the language. A rename or move that would give a record
  below (this table and each `under()` one, same language) a path over 255 characters is a `slug` validation error
  (`resources.form.slug.descendants_too_long`): `PathPrefix::overflows()`, the check content's form runs too, one
  `MAX(LENGTH(path))` query per table, only when the path changes and grows. A record filed under itself or a record
  below it in its own tree and language is refused (`InvalidArgumentException`; a parent of another language is compared
  with nothing: paths are per language, and the admin refuses such a parent). A saved record does not change language
  while records are filed under it (its tree's children or an `under()` resource's records, trashed ones included: they
  would stay in the old language): a `locale` validation error (`resources.form.address.locale_has_children`), checked
  only when the language changes (one query per child relation). A resource without translations has one address space
  for every language (the redirects' `locale` is null).
- **Two saves at once**: the checks above read without a lock for a record that has no row to lock yet (a new record
  at the base), so two saves may both find a path free. `sluggable()`'s unique index refuses the second write:
  `SaveRecord` turns that refusal into the `address.slug` error "taken" (`resources.form.slug.taken`; it reads the
  index from the database's message, no query: `Resource::pathIndex()` names its columns, `(locale, path)` or `(path)`,
  `(type, locale, path)` for a content type; a write inside
  `beforeSave()` is caught the same way), while a plain Eloquent save (an import, a seeder, parallel queue
  workers) gets the database's `UniqueConstraintViolationException`, to retry; without a race a plain save keeps its
  silent `-2`. The index covers one table (one content type on `entries`): two tables that share a base (an `under()`
  pair) are kept apart by the checks only (see Known limits). **At a root shared by several owners** (a language
  whose root holds more than one: `Resources::atRoot()` with more than one resource, a module's root source counted)
  the root's one address space is kept under concurrent saves too: a save whose path may change holds a short lock
  named by the language and the path's first segment (`Hata\Support\Resources\RootPathLock`; `/about/team` and
  `/about` share one) before the slug is checked (`ResourcePaths::beforeSave()`, and `saving()` for any Eloquent
  save, which also takes the lock of a suffixed slug's own first segment and checks again), until the record
  connection's transaction commits or rolls back. A second save of the same first segment, from any table, waits for
  it (`RootPathLock::$waitSeconds`, 5) and then sees the first one's path (`taken`, or a suffix), or is refused with
  the `slug` error `resources.form.address.busy` when it waited too long. The locks are Laravel's atomic cache locks on
  the default cache store, the one the media locks use: one store shared by web, queue and CLI (never `array` in
  production); a lock its process never released expires after 30 seconds. A language whose root has one owner (a
  site with only pages at the root) takes no lock, decided in memory.
- **Renaming or moving** (`saved`): when the path changed, `moveDescendants()` gives every record below the old path
  (this resource's table and each resource under it at any depth, same language, trashed ones included) the new
  prefix in one `UPDATE` per table (`Hata\Support\PublicSite\PathPrefix::replace()`, an `UPDATE` over the rows of the
  resource's `addressScope()` below the old path, the model's global scopes dropped so trashed rows move too), stores every old path in `resource_redirects` keyed by each row's own resource and
  key, and removes the redirects whose path a record now holds (the new paths, and the old ones being replaced). A
  fixed number of queries whatever the number of records below: a select and an update per table, then a delete and
  an insert per 500 paths (`PathPrefix::CHUNK`, so a move of thousands of records stays below PostgreSQL's and
  SQLite's bound-parameter limits). A new record frees its path of any redirect (one delete). `ResourcePaths::move($resource, $record,
  $newPath)` does the same for a path given in code; a path the slug does not give lasts until the next save that
  changes the slug, the parent or the language, which builds the path from the slug again and moves the record
  there.
- **Moving to another language** (a save that changes `locale`; the record has nothing filed under it, see above):
  its path is built again in the new language (suffixed when taken there), its old address stays in
  `resource_redirects` as a 301 in the **old** language (to the record, which now answers in the new one), and the
  redirects at its old path in the old language and at its new path in the new one go (two deletes and an insert; no
  redirect for a record leaving the trash in the same save). Content's language move behaves the same.
- **Transaction**: a save or a delete outside a transaction runs in one (the trait's `save()` and `delete()`, which
  `forceDelete()` runs too, through the model's connection), so the record and everything it moved or detached are
  written together, or nothing when the delete fails; inside the admin's actions it is theirs.
- **The hooks find the resource** among the registered resources with public pages whose model is exactly the
  record's class, the one that `ownsRecord()` on a shared model (`Resources::publicResourceOf()`, which
  `ResourcePaths::publicResourceOf()` asks; in memory), so an admin-only resource of the same model registered first
  does not hide it. `ResourcePaths` is bound scoped (one per request or queued job).
- **Event**: each move dispatches `Hata\Events\ResourcePathsMoved` (`resourceKey`, `locale`, `oldPath`, `newPath`)
  after the commit, for a module's cache or search engine.
- **Deleting for good**: before a record is deleted for good (`ForceDeleteRecord`, or any `forceDelete()`/`delete()`
  without a trash, through the `deleting` event) the redirects to it are removed, and its direct children (its tree's
  and each `under()` resource's records, trashed ones included) leave it for the base, at their slug (suffixed when
  taken), with redirects from their old paths, **only where the database would orphan them anyway**: the child's
  foreign key column is nullable and has no constraint, or one `ON DELETE SET NULL` (`nullOnDelete()`), which runs no
  model event and would leave the paths behind. Any other constraint stays the site's: a cascade (`cascadeOnDelete()`)
  deletes the children with the record, a restriction (`restrictOnDelete()`, `NO ACTION`) refuses the delete, which
  `ForceDeleteRecord` reports as "in use" and nothing is detached. The rule reads `Schema::getColumns()` and
  `Schema::getForeignKeys()` of the child's table once per request, only on a delete for good.
  `EmptyRecordTrash` and `PruneRecordTrash`, which delete without model events, do the same through
  `ResourcePaths::purging()` (a child deleted in the same batch stays put). Moving a record to the trash changes no
  path: a trashed record keeps its own, and its children stay below it.
- **Restoring** (`RestoreRecord`, or any `restore()`): the path is checked again; when another record took it
  meanwhile the slug gets a suffix, the records below follow, and no redirect is stored (its old addresses answered
  nothing while it was in the trash).
- **Rows written around the model** (an `insert()`, an import, a table that just got `sluggable()`) have no path, so no
  page: `php artisan hata:resources-paths {resource?}` (`Hata\Console\Commands\ResourcesPathsCommand`) builds them for
  one resource with public pages or for all of them, in registration order (a parent resource before the resources under
  it), each one roots first: a tree level by level (the records without a parent, then the children of the level before;
  the keys of a level are held in memory), 500 rows a chunk, each chunk's parents in the same eager load (trashed ones
  too). Every row is read through the model without its global scopes, trashed ones included. `ResourcePaths::refill()`
  gives each the slug `ResourcePaths::saving()` would (`slugOf()`: its own made a slug, else `slugFor()`'s, else the resource's key),
  so, as on a save, **an existing slug is normalised too** (`Pumps A` → `pumps-a`), and the path from its parent's; a
  path that changes takes a free slug (`uniqueSlug()`: an existing slug gets `-2`, `-3`… on a clash, as on a save), and
  the row is written by one `UPDATE` without model events, redirects or moves (its descendants come later in the walk),
  with a new `updated_at`. A record already right is not written and costs no query, so the command may run again. A row
  whose path would pass `PublicSlug::MAX_PATH` (255, the column's length) is not written: a warning names it (`Skipped
  the record [<id>] of [<key>]: its path would be longer than 255 characters.`), and its children, longer still, are
  skipped too. It prints, per resource, `Built the paths of <written> of <checked> records of [<key>]; <n> not reached
  from a root.`, where `<n>` (one `count()` per resource) is the rows of a tree no root leads to (a parent key pointing
  at no row, a cycle), which it leaves alone; an unknown key, or one without public pages, fails.

## The search index

`$table->searchable()` in a migration adds `search_index` (text, nullable); the trait
`Hata\Resources\Concerns\Searchable` marks the model. The text of the fields and columns marked `searchable()` (own
attributes only) is written there, lowercased, **when the form saves the record**.

- **At most 1000 characters of each field or column** (`Hata\Support\Search\IndexText::FIELD_LIMIT`, the same for content),
  and 65,535 bytes in all, what MySQL's `text` holds: words further on are not found.
- **Only the form and the reindex command fill it.** A record written elsewhere (a seeder, an import, the site's own
  code, the public form that sends a request) has no index until it is saved in the admin or reindexed.
- **A related column is not indexed** (`category.name`): search by the record's own attributes.
- `php artisan hata:resources-reindex-search {resource?}` rebuilds the index of every row of one resource or of all of
  them, through the model (neither `getEloquentQuery()` nor global scopes narrow it), 500 rows at a time, leaving dates and
  events alone and writing only rows whose index changed. Run it after a field or column becomes searchable. Admin →
  Maintenance has the same action ("Rebuild the data search index"), shown when a resource is searchable.

## Extending a resource

A site or module extends a resource's list and form through the registries that exist, with the targets
`resources.*` (every resource) and `resources.<key>` (one): `Hata::columns()`, `filters()`, `recordActions()`, `bulkActions()`,
`toolbarActions()`, `headerActions()` and `formCards()` ([admin-extensions](admin-extensions.md)). A form card's context has the resource.
An information card (`FormCard::info()`) draws a view of its own in the area `top`, `main` or `side`:

```php
Hata::formCards('resources.equipment')->add(FormCard::info('stock', 'admin.cards.stock', area: 'side'));
```

There are three levels: describe the resource; replace a part (a column, a card, a field's view); replace a page
with `getPages()`, while the permissions, the routes and the menu stay the resource's.

## Public pages: routing

The records answer at their addresses through the public source `resources` (`Hata\Support\Resources\ResourceSource`,
order 0, Hata's only source since 6b: content types and resources alike; added to `Hata::publicSources()` when the `Resources` registry is built, before any
resource registers, so each public resource's bases meet the other resources', content's types and a module's in the
sources' one shared check, `PublicSources::assertBasesFree()`; a content type or a module source added later is checked
against the resources' bases the same way). The router (`ContentRouter`), `LookUpContent` (before the session),
`SetContentLocale` and `ContentController` are described in [content](content.md), Public side; what the source answers:

- **Bases**: the bases the resources that hold one have in the language (`Resources::publicBases()`; an `under()`
  resource shares its parent's; a content type that is switched off keeps its base, and an address under it is looked
  up at the root in full, as before 6b), and the root (`''`) while some resource sits there in the language
  (`Resources::atRoot()`), matched in memory, so an address whose first segment is no resource's base, on a site with
  no resource at the root, adds no query (asserted for `/about`). A language missing from a base's array has no addresses: `/pl/catalog/…` is content's
  to answer (404), and no alternate or switcher entry leads there.
- **At the root** the router asks this source, then a module's that claims the root (`PublicSources::claim()`, [admin-extensions](admin-extensions.md)
  "Public pages: sources"): one query per model at the root (the root owners in registration order, the resources of
  one table in one query through their `addressScope()`s), the first that holds the path answering (a record of a
  shared table goes to the resource that `ownsRecord()` it), then on a miss **one** query on `resource_redirects`
  across every root owner of the language and one for the record it points to. When every resource asked shares one
  table and narrows it with `addressScope()` (content types of `entries`), the redirect and its record come back in
  one query (`sharedRedirectAt()`); that path does not delete a redirect whose record is gone (a content record's
  redirects are deleted with it, `ForceDeleteRecord`). `ResourceSource::holds()` answers the
  other root sources (`ResourcePaths::holdsAtRoot()`).
- **Lookup** (no viewer): the bare base is the base owner's list (no query yet; none, a 404, when `hasPublicList()`
  is false); below it, one query per resource
  sharing the base, in the order the parent comes first, on the bare model query `where(locale, path)` (no `locale`
  for a resource without translations; drafts and scheduled records included, trashed ones left out by `SoftDeletes`'
  own scope): one query for a record of the base's owner, two for one of the resource under it. On a miss, one query
  on `resource_redirects` (`resource` among those sharing the base, `locale`, `path`), then the record by its key: a
  record that no longer exists (deleted by the database with its parent, which runs no model event; asked without any
  global scope, one more query on that path only) answers 404 and that redirect row is deleted; a trashed one, or one
  a global scope of the site's hides, answers 404 and the row is kept. Of two rows for one path the newest wins.
- **Public** (`ResourceSource::isPublic()`, decided with the lookup, so a guest's hidden record is the same 404 as a
  miss before the session): published with its date come for a `Publishable` model, else not trashed; and, only when
  the resource overrides `getPublicEloquentQuery()` (read by reflection once per class), within that query (one
  `exists` query by the key). The default hook costs no query. The record is handed over as
  `Hata\Support\Resources\ResourceRecord` (the `PublicRecord` the router needs: `resource`, `model`), so a model
  need not implement the contract; its address is `HasPublicAddress::publicUrl(?string $locale)` (`/<base>/<path>`
  in its language, or in `$locale` for a resource without translations; `Resources::urlOf()` gives null where it has
  none, `Resources::publicUrl()` throws).
- **Resolution** (the viewer): a record that is not public, or any record in a content language that is switched
  off, is shown only to a viewer the resource `allows('edit')` (`<key>.edit`), as a preview (noindex, `no-store`);
  an old path answers 301 with `no-cache` to the record's address only for a viewer who may see the record. A
  language off opens at all only for a user who may preview something (`PublicSource::maySomePreview()`: edit a
  content type or a public resource; `SetContentLocale`).
- **Alternates** (`hreflang`, the switcher): for a translatable resource one query for the record's translations
  (`groupRecords`, only `id`, `locale`, `translation_group`, `path`; in the active languages with a base; the public
  ones, through the resource's own public query when it overrides the hook, unless the viewer may preview; none when at
  most one active language has a base, a one-language site among them); a resource without translations has the same
  path under every active language with a base.
- **The page**: `ResourceSource::respond()` sets the alternates and hands the record or the list to
  `Hata\Support\Resources\ResourcePage` ("Public pages: the page and the list" below); `HomeController` calls
  `show(..., home: true)` for the home record, which has no address of its own ([content](content.md), "The home
  page").
- **Preview** is `allows('edit')` for every kind (a content type's is `<type>.edit`). `narrows()` (does the resource
  override `getPublicEloquentQuery()`?) ignores `ContentType`'s own override, which only narrows to the type's key
  (the lookup already does): a content type pays no `exists` query; a type class that overrides it again does.
- **A site's own route** inside a base (`/catalog/special`) wins: the content route is a fallback, tried last.

## Public pages: the page and the list

`Hata\Support\Resources\ResourcePage` draws every record's page and every list at a base, content's included (a
content type goes through its content branch, which builds content's own variables and views, [content](content.md),
"Public side"; the hooks below then run on it too). Every step is a method of the resource with Hata's behaviour as its default:

| Method | Default | For |
|---|---|---|
| `getPublicEloquentQuery()` | the model's query, `public()` when `Publishable`, trashed ones out | everything public: the router, lists, ancestors, children, records |

What `getPublicEloquentQuery()` may do: narrow with `where`s (qualify a column when it also joins), `join` another
table to narrow by it, add eager loads and an order. Hata selects the model's own columns (`<table>.*`) when the query
selects none (`PublicResourceRecords::ownColumns()`), so a join never overwrites the record's `id`, `path` or
`translation_group` (asserted on SQLite, MySQL and PostgreSQL). What it may not do: select columns of another table
under the model's names, group or aggregate rows, or leave out the key, `path`, `locale` and `translation_group` when it
selects columns itself; Hata uses it as a subquery and joins it (a menu's links), and reads those columns.
| `getPublicListQuery()` | the public query, the roots of a tree | what the bare base lists |
| `getPublicChildrenQuery($record)` | the record's tree children | the children on a record's page; **not called** (no query) for a resource that is no tree |
| `getPublicRecordsQuery($record)` | the records of the first resource `under()` this one filed directly under it | the records on a record's page; null shows none |
| `filterPublicRecords($query, $record)` | the query as it is | narrows and orders those records on the record's own page, by what the address asks for (filters, a sort); its order goes before the records' own, the count and the pager follow. `resource_records(under:)` is not narrowed. A term's page too (v0.51.0). Such a page is for `publicMeta()` to mark `noindex` |
| `publicPerPage()` | 24 | the page size of a list of the resource's records (at its base, and under a parent's page: the records' resource decides) |
| `template($record)` / `listTemplate()` | null | a view of the theme chosen in code (below) |
| `publicListLabel()` | `pluralModelLabel()` | what visitors read as the list's name: its heading and title, the first step of every record's trail (and its structured data), a menu link to a type's list without a label. For a list the admin calls "Categories" and the site "Our products" |
| `publicView($record)` / `publicListView()` | null | the resource's own view behind the theme's (below; v0.42.0) |
| `getPublicAncestors($record, $ancestors)` | `$ancestors` | the records above it, when the address does not show them all (below; v0.42.0) |
| `publicViewData($record)` / `publicListViewData()` | `[]` | extra variables, merged over Hata's |
| `publicMeta($record, $meta)` | nothing | the head, after Hata filled it |
| `getPublicPages()` | `[]` | replacing the page whole |
| `getPublicUrl($record, $locale)` | the record's public address | "View on site" in the admin ("View on site" above), and menu links to the record |

**A record's page.** The view gets (Hata's names, which no extra variable may take):

| Variable | What |
|---|---|
| `record` | the site's model |
| `resource` | its `Resource` |
| `fields` | the fields named by `PublicAddress::fields()`, as rows ready to print (`DisplayFields::forForm()`, the presenter content's `displayFields()` uses: `name`, `label`, `kind`, `value`; a relationship `Select` is `text`, the related record's title attribute; a relationship `Repeater` is `rows`, each a list of its sub-fields' rows; a `MediaFile` is `image` (the `Media`, when it exists and is an image) and a `Gallery` is `gallery` (a list of its `Media` images in the order picked, the gone and non-image files left out), loaded in the pictures' one query; links, menus and plain repeaters are left out; a `RichEditor` value is cleaned again by `BodySanitizer` with the field's own buttons before it is rendered, since a site's table is often written outside Hata's form); `[]` without `fields()` |
| `breadcrumbs` | the trail, ready to print: `['label' => …, 'url' => …]` from the base's list (the base owner's plural label) through the ancestors to the record (`url` null) |
| `ancestors` | the public records above it, root first (a `Collection` of models) |
| `children` | its public children in the tree with an address (a row without a `path` yet, written by an import, is left out), in `defaultSort()` order (empty for a resource that is no tree) |
| `records` | a `LengthAwarePaginator` of the records filed under it (`getPublicRecordsQuery()`, the current language, those with a path, in the records' resource's `defaultSort()` with the key breaking ties, `publicPerPage()` a page, `?page=`), or null |
| `recordsResource` | the resource of `records` (the public resource of the query's model), or null |
| `image` | the record's picture (`PublicAddress::image()`), a `Media` that is an image, or null |
| `galleries` | the public `Gallery` fields' images, field name => list of `Media` (the same lists as their `fields` rows; a field without an image is left out) |
| `pictures` | every picture of the record in one list, for a product gallery: `image` first, then the public `MediaFile` and `Gallery` images in the order of `fields()`, each file once (`Hata\Support\Media\Pictures`, which content's page uses too; no query) |
| `preview`, `languageOff`, `previewNote` | as content's: the page is shown only to an editor, and the strip's words, ready (`PreviewNote`: a `Publishable` record's state, else published) |
| `editUrl` | the record's edit page in the admin (a replaced edit page's when `getPages()` replaces it), for a viewer the resource `allows('edit')`; else null |

The children's, the records' and the record's pictures, and the files of its public `MediaFile` and `Gallery` fields,
are loaded in one query (`ResourceImages`; asserted: an item with a drawing and a three-image gallery costs what one
with its picture alone does), set on each model as the relation `publicImage` (`$child->publicImage`, null without
one). Each record links to its page with
`$record->publicUrl()` (no query).

**Ancestors** are the public records at the prefixes of the record's path, one query per resource that may hold them
(its own when it is a tree, and each resource up its `under()` chain; one for a catalogue's item or section), by
`whereIn(path, prefixes)` in its language: none for a record at the top. A draft ancestor is left out of the trail.
`getPublicAncestors($record, $ancestors)` has the last word (v0.42.0): a resource whose tree is not in its addresses (flat addresses
over nested categories) returns them completed, root first, and the trail, its structured data and `ancestors` follow. It is
called once per record page; a query in it is one more per page. Give public records only, since each is linked.

**The list** at a bare base gets `resource` and `records` (a `LengthAwarePaginator` of `getPublicListQuery()`, the
current language, in `defaultSort()`, `publicPerPage()` a page, each with `publicImage`).

**Then, in this order**: the resource's `publicViewData()` (`publicListViewData()`) is merged, then the modules'
`Hata::publicViewData()` on `resources.*` and `resources.<key>` (each closure gets the variables so far as
`$context`); the head gets the resource's `publicMeta()`, then the modules' `Hata::publicMeta()`; then
`Hata\Events\PublicPageResolved` (`sourceKey` `resources`, the `ResourceRecord` or the list's `Resource`) is
dispatched and the view renders. An extra variable named like one of Hata's is a mistake: a `LogicException` in
`local` and `testing`, dropped with a warning logged once elsewhere (`Hata\Support\PublicSite\PublicPage`).

**The head** (`PageMeta`): the title `getRecordTitle() - <app name>` (the list: the plural label), `og:title` the
record's title, the description from `PublicAddress::description()` (plain text cut to 160 characters, as content's),
the image from `image()`, the canonical (with `?page=N` after the first page of `records` or the list,
`ResourcePage::withPage()`), `hreflang` and the switcher from the alternates. A preview is `noindex` and `no-store`; the
built-in views read `noindex` from `PageMeta`, one rule for both.

**Blocks.** With a theme that declares positions, every page `ResourcePage` draws has a block context
([blocks](blocks.md)): a list `BlockContext::forList($resource)`, a record of a resource kind `RECORD` with the
resource's key as its type (so a placement rule naming a type may name a resource), a content record as before. A
theme without positions costs nothing.

**Views.** `ThemeViews::resource()`: `theme::resources.<key>.<template($record)>` (a key, `ThemeRepository::isKey()`,
other than `show` and `list`, else skipped; a name the theme lacks falls through) → `theme::resources.<key>.show` →
`hata::site.resource`. `ThemeViews::resourceList()`: `theme::resources.<key>.<listTemplate()>` →
`theme::resources.<key>.list` → `hata::site.resource-list`. A resource may name its own last step (v0.42.0): `publicView($record)`
and `publicListView()` give a whole view name (`shop::site.product`) used instead of Hata's, so a package brings a look
that a theme still replaces; it also draws the page when the theme's view throws. It has no fallback of its own: an error in it is the
package's, and shows as one. Such a view may extend `hata::layouts.site`
and add its stylesheet with `@push('head')`. The built-in views are plain Blade in `site.css`, in the
look of `site.entry` and `site.list`, sharing their partials (`partials/site/record-cards`, `card`, `pagination`,
`breadcrumbs`, `preview-strip`, `edit-link`, and `field-value` for a field row). No query in any of them. The pager's
"Previous" and "Next" are `hata::public.pager.*`, a group for the public pages of any source.

**Replacing a page.** `getPublicPages()` (`show`, `list`) names an invokable class, called through the container with
the named arguments `record`, `resource`, `locale` and `preview` (the list: `resource`, `locale`; a parameter it does
not declare is not passed), whose return value becomes the response (a string, a view, a response); or a full-page
Livewire component, mounted with them as its `mount()` parameters and drawn in its `#[Layout]`. Hata still does the
lookup, the 404s, the preview gate, the redirects and the alternates, fills the head's title, description, canonical
and `noindex` (no image query), runs the modules' head hooks (`Hata::publicMeta()`, with the named arguments as
`$context`), sends `no-store` on a preview, and dispatches `PublicPageResolved`; the modules' view data is skipped
(the page builds its own variables).

## Public pages: the sitemap and `resource_records()`

**The sitemap.** The `resources` source's `sitemap()` yields content's lines first (`ContentSitemap`, [content](content.md),
"Sitemap and robots"), then, for each other public resource whose
`inSitemap()` is true, in registration order: the base owner's list in each active language where it has a base (no
`lastmod`; the other languages' lists as alternates), then every public record with a path
(`getPublicEloquentQuery()`, trashed ones out) in each such language, with `<lastmod>` from its `updated_at` and its
alternates. A translatable resource's records are listed in their own language, their public translations with a path
in those languages as alternates (a record without one has none); a resource without translations lists each record
once per language at the same path, the languages alternates of each other. A language where the resource has no base
gets neither lines nor alternates. The records are read by key, 500 a chunk, the public query's own order and eager
loads dropped (`ResourceSource::SITEMAP_CHUNK`, `lazyById()`; `reorder()` and `setEagerLoads([])`: a site's
`orderBy` ahead of the key would page wrongly between chunks, asserted across a chunk boundary): one query per chunk,
and one more per chunk for a translatable resource's alternates (none with one language), whatever the number of
records (asserted for 3 and 30). A resource that narrows `getPublicEloquentQuery()` loses the records it excludes
from both the lines and the alternates (asserted). `lastModified()` adds, for each public resource in
the sitemap but the content types (`Sitemap`'s own query reads `entries`), the newest `updated_at` of its table (trashed rows too: a trash sets it) and, for one that publishes, the
latest `published_at` that has come (a scheduled record goes live without a write): one query per table, run only for
`/sitemap.xml` (`Sitemap::latest()` takes the newest of every source's). `sitemapVersion()`, by which the finished
sitemap is kept ([content](content.md), "Sitemap and robots"), adds what each open resource says in code (its bases, its
list, `inSitemap()`) and its table's number of rows and newest key, one query per table; it is null, and the sitemap built
on each request, while a resource in the sitemap overrides `getPublicEloquentQuery()` (its conditions may change
unseen) or has a model without `updated_at`.

**`resource_records(string $key, ?int $limit = null, ?Model $under = null, bool $latest = false)`**, the theme helper
(`Hata\Support\Resources\PublicResourceRecords`, scoped): a resource's public records (`getPublicEloquentQuery()`) in
the page's language (a resource without translations: all of them), with a path when it has public pages, in its
`defaultSort()` with the key breaking ties, at most `$limit` (200 at most; below 1, none), each with its picture as
`publicImage` (`ResourceImages`). `$under` keeps those filed under a record: a record of the same resource gives its
tree children (`getPublicChildrenQuery()`), a record of the resource it sits `under()` the records that resource files
there (`getPublicRecordsQuery()` when its model is this resource's, else this resource's own relation). Empty for a key
no resource has, or a record it is not filed under. `latest: true` orders them newest first instead
(`PublicResourceRecords::latest()`): by `published_at` for a `Publishable` model, else by the creation date for a model
with timestamps (rows without one last), the key descending breaking ties (and alone for a model with neither);
`resource_records('equipment', 6, latest: true)` the six newest items, at the same two queries. Without it nothing
changes. Only a resource with public pages: another one's records are the
admin's, and the helper throws an `InvalidArgumentException` naming it. Two queries (the records, the pictures; none for the pictures when none has one), remembered for the
request, so a view may call it twice. The lists of `ResourcePage` share its ordering and narrowing
(`PublicResourceRecords::inLanguage()`, `ordered()`, `withAddress()`).

**Links to a record.** A menu item or a `Link` field may lead to a record of a resource with public pages (the kind
`record`: the resource's key and the record's key are stored, never an address; [forms](forms.md), "Link"). The public
side resolves it on each render through `getPublicUrl($record, $locale)` in the visitor's language, following a
translatable record's group to its translation there, and leaves it out when the record is not public there: one query
per linked resource for all the links of a page, a translatable one too ([blocks](blocks.md), "Menus and links").

## Cost per request

Every resource listed in the config is instantiated, and its columns and filters are compiled, on every request that
builds the registry (every admin request, and any that reads permissions). It is code only: no query, no file read, and
on a web request of a production site no model is built (`Resources::buildsModels()`).

A save of a translatable record adds, for a new one, a read of its source and a check of the language (one query each),
a save by an editor of a record with `shared()` fields one locking read of its group, and, when a shared value changed,
one `UPDATE` of the group (plus one read of the group and its usages per record when a shared field holds media or is
searched). A resource without the traits saves exactly as before.

A record with public pages costs nothing more on a save that changes neither its slug, its parent nor its language; one
that does pays what "Public pages: slugs, paths and redirects" states, a fixed number of queries. On the public site an
address outside the resources' bases costs nothing (matched in memory); a record costs one query (two for one of a
resource under another), one for its translations (none without translations or on a one-language site) and one more
only when the resource overrides `getPublicEloquentQuery()`; a miss one per resource sharing the base and one on
`resource_redirects` (a redirect one more for its record).

At the root (asserted, `PublicRootTest`): an address whose first segment is a base, or a site with no resource at the
root, asks no resource table (a root miss with the pages only costs two queries, as before 6b); each root table adds
one query to a root miss and the root owners share one redirect query (a miss with the pages and one root resource:
three; with a second root table: four; several resources of one table: one query together); a page at the root costs
one query, a root record of a later table one per table up to the one holding it (on `entries`, two root content
types holding one path written around Hata answer the earlier registered, in the same one query). A save of a root
record whose path changes adds a module root source's `holds()` per slug tried (none without one: the root owners on
the resources' engine are one space already), and, at a root with more than one owner, one cache lock and its release
(`RootPathLock`; one more per suffix that lands on another first segment); no query. Its page then runs a fixed number of queries, whatever the
depth: one for its ancestors per resource that may hold them (none at the top), one for its children (a tree only), two
for the records under it (a page and its count; none when `getPublicRecordsQuery()` is null), one per relationship field
made public, one `BodySanitizer::clean()` per rich text field made public (CPU, no query), and one for all the pictures
and the public file and gallery fields' images (none when none has one); asserted for an item two and four levels deep. The list at a base runs a page, its count and
the pictures. The module registries cost nothing on a site that registers no hook (`isEmpty()`, no registry is built).
Registering costs the base checks only outside a production web request (`PublicSources::checksBases()`).

`/sitemap.xml` adds one query per public resource table for `Last-Modified` (the 304 answer included), one more per table to
know whether the kept file is current, and only when it is not one per 500
records and one per 500 for a translatable resource's alternates; `resource_records()` two queries per distinct call,
remembered for the request.

On a multilingual site a translatable resource's list adds one query for the groups of its page (two when the resource
overrides `getEloquentQuery()` or the model has a global scope of its own), its form the same for the record's group, a
new translation one query for its source and one per relationship `Select` that follows the language (its translation),
a copy one per relationship's rows, and the picker one query per search while it is open.

A publishing resource's list adds one query for the tabs' counts (a scalar subquery per tab); the status column and the
publish actions read the row's own columns. Its form reads nothing more.

A resource with a trash adds the Trash tab's scalar subquery to that counts query (the one query of a trash-only
resource's tabs); the `removal` column reads the row; the list's hourly prune is a cache write, and once an hour, after
the response, the prune's queries. "Empty the trash" adds one count while its dialog is open. A trashed record's form
reads what any form reads.

A list costs the queries above; a form the record, one query per relationship `Select` (its choices for a select; for a
search dialog the chosen record's name, the choices being read only once, when the page opens), one per relationship
`Repeater`, per relationship `CheckboxList` one for its options and one for the stored keys (none when the record has
the relation loaded), and one for the media files. A save adds per relationship `CheckboxList` the options' validation
query and the `sync()` (two more with `disableOptionWhen()`). A `SelectFilter`'s options are built on every list request (the array the
resource returns, or the `Closure` called); options read from the database cost their query each time, so a long or
computed list is better cached by the site. The content width reads two config values and two methods, no query.

## Known limits

- The model needs an auto-incrementing integer key.
- No date-time field: a date-time column is left out by the generator, and a `DatePicker` written by hand on a
  date-time attribute keeps the time while the day is unchanged. Such a `date()` column shows the day in the admin's
  timezone in the list, and the form shows the stored day.
- A relation filter lists at most 200 records; a relationship `Select` with more opens the search dialog.
- A `modifyQueryUsing()` or `scopeFor()` that hides the record's current related value no longer fails the save (the
  stored key passes `exists`), but a native select does not list it among its choices.
- A relationship `Repeater`'s row deletes skip the child model's events and `beforeDelete()`.
- Trash and model events: trashing runs the resource's `beforeDelete()` and `afterDelete()` hooks once (and the model's own `delete()`
  events); a single Delete for good (the row action, the form) runs the model's `forceDelete()` and its events but
  no resource hook again; "Empty the trash" and the prune delete by query, without model events, so an observer (a
  file cleanup, for one) does not run there.
- The search index is filled by the form and the reindex command only; related columns are not indexed.
- A `BelongsToMany` relation is edited only as a `CheckboxList` (every related record on the page: fine for roles or
  tags, not for thousands); no sorting by a related column, no inline editing, no import or export.
- A host catch-all route under the admin path, registered first, shadows the resource routes.
- A saved translatable record keeps its language in the admin (no move to another language, unlike content's). A save
  in code may change it, but not while records are filed under it (its tree's children or an `under()` resource's
  records, trashed ones included): `hata::resources.form.address.locale_has_children`.
- A resource at the root must be translatable: a root without translations would hold one path in every language at
  once, against pages per language.
- The root's one address space is kept by the save's checks across tables, by each table's unique index inside it,
  and, at a root with several owners, by the root's lock (`RootPathLock`) under concurrent saves. The lock lives in the
  cache: a site whose web, queue and CLI do not share one cache store (or that uses `array`) is not protected across
  them. Rows written around Hata may still hold one path twice (or a site upgraded from before v0.23.0, when two root
  content types could each hold `/about`): the lookup answers the earliest registered root owner (content's types
  first), and `hata:content-check` lists such paths. A redirect at the root is answered only after every root owner's
  records missed.
- Several resources on one table share its unique index: a row of a kind no resource owns still holds its path in the
  index (an `insert()` written around Hata).
- A record's page lists only the records filed directly under it (a resource changes that with
  `getPublicRecordsQuery()`), and its tree children are not paginated (all of them, in one query).
- A delete for good detaches only the record's direct children. A child the database deletes with it by a cascade
  runs no model event, so a grandchild whose own foreign key is `ON DELETE SET NULL` is left at its old path, which
  no longer leads anywhere; run `hata:resources-paths` after such a delete, or give the grandchildren a cascade too.
- The sitemap pages a resource's records by key (`reorder()`, then `lazyById()`). A global scope of the model is
  applied after that order, so an `orderBy` it adds only breaks ties; a scope that replaces the order (`reorder()` in
  its `apply()`) would page wrongly and could skip records.
- The public bases are checked for clashes as their owners register everywhere but on a web request of a production
  site (`PublicSources::checksBases()`): development, the test suite and every Artisan command (a deployment's
  `migrate` among them) always check them, so a clash is found before a site serves it.
- A `nestedIn()` or `under()` relation method must declare `BelongsTo` (or a subclass) as its return type: the
  registration reads it by reflection and never calls the method.
- The unique index on the path covers one table. Two tables that share a base (a resource and one `under()` it) are
  kept apart by the save's checks only, so two saves at the same moment, one in each table at the same path, may both
  commit; the lookup then answers with the base owner's record. A table whose columns were made by hand without
  `sluggable()` has no index at all, and the race applies to it in one table too.
- A restored record that gets a suffix (another record took its path while it was in the trash) moves its subtree
  without redirects, so the subtree's old addresses answer 404. Hata never lets a trashed record's path be taken, and
  the unique index holds it in its own table, so only a write outside Hata to another table sharing the base (or to a
  table without the index) reaches this; content behaves the same.
- A public hook target (`Hata::publicViewData('resources.<key>')`, `publicMeta()`) is not checked against the
  registered sources, which may register after the hook: any `x.y` is accepted, so a typo never fires.
- The reserved names a base is checked against are the routes registered so far: a source added before the site's
  routes load is not checked against them (`ResourcePaths::isReserved()` covers the other direction, a page at a base,
  through `PublicSources::isBase()`).
- A delete for good detaches the record's direct children one Eloquent save at a time (about five queries per child,
  plus its own move), inside the delete's transaction: fine for the rare delete for good, slow for a parent with
  thousands of children.
- `HasPublicAddress` overrides the model's `save()` and `delete()` (to run them in a transaction). A model that also
  uses another trait overriding either gets PHP's trait collision error; resolve it with `insteadof` in the model and
  call both, or keep the other trait's method and open the transaction yourself.
- The lookup reads the record by path through the model's own query (its global scopes apply, `public()` does not),
  then decides whether it is public (`ResourceSource::isPublic()`). So a record outside a narrowed
  `getPublicEloquentQuery()` is found and answered as hidden (a 404 to guests, a preview to editors), while a record a
  global scope hides is never found, even when `getPublicEloquentQuery()` lifts that scope (`withoutGlobalScope()`):
  the list shows it and its link answers 404. Lift a global scope on the model, not in the public query.

## Tests

The fixture resources (`MakerResource`, `MachineResource`, a read-only `OfficeResource`) and their models live in
`tests/fixtures/Resources`, their tables in `workbench/database/migrations`, their labels in
`workbench/lang/{en,uk}/hata_resources.php`. Tests are in `tests/Feature/Resources`: registration, the list (columns,
search with Cyrillic, the sort whitelist, filters, the query count), the form (every field kind through a real column, a
relationship `Select` over 200 records, a relationship `Repeater`'s add, change, remove and reorder, forged ids and
attributes, `unique()`; the relationship `CheckboxList` over `Machine::tags()` and a hook's `ProtectedActionException`
in `tests/Feature/Forms/CheckboxListTest.php` and `PasswordAndDehydrationTest.php`), the public pages' sitemap lines (`PublicSitemapTest`), resources at the root beside content's pages
(`PublicRootTest`, with `LandingResource`, `KindLandingResource` and `NoticeResource`: lookup, one address space both
ways and across tables, reserved names and bases, redirects after a rename and a language move, a module source at the
root, the query counts) and `hata:resources-paths`
(`ResourcesPathsCommandTest`; `resource_records()` is `tests/Feature/Themes/ResourceRecordsHelperTest`), the permissions
per action, read-only resources, media usages, a site's column, filter, action and card on `resources.<key>`, replaced
pages, the generator and the reindex command, and the trash (`TrashTest`: trash, restore, a taken language with the
`Leaflet` fixture whose table has no unique index, delete for good, in use, empty, prune). The list's tabs are
`tests/Feature/Tables/ListTabsTest` (the built-in tabs as tabs, the map's `false`, closures and added tabs, the one count
query, `$automaticTabs`, the default tab out of the address, an unknown tab, a module's tabs, `Tab::trash()` under
another key). v0.32.0: `tests/Feature/Resources/SideCardsInDialogTest` (the placements `modal` and `menu`, the summaries,
Save saving the flyout, reopening on each refused save, the built-ins in "⋮" and one brought back by the map, modal
form cards and `inMenu`), `tests/Feature/Actions/HeaderMenuTest` (folding by the width, `inMenu()`/`inMenu(false)`, a
primary action, the menu's order and lines, merged groups, the slots' counts), `tests/Feature/Actions/ReplicateActionTest`,
`tests/Feature/Forms/SectionInModalTest` ([forms](forms.md)) and `RelationManagers/PagesModeTest` (`inModal()` sends a
related resource to its pages). The suite runs on SQLite, MySQL and PostgreSQL.
