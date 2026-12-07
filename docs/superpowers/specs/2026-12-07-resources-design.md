# Resources: design

Date: 2026-12-07. Status: approved by the user on 2026-12-07. Detailed for release 1; releases 2 and 3 are fixed in
outline here and each gets a short design addendum before its own plan.

## Intent

A site often has data of its own that is not "a page": a catalogue with real columns and relations, requests
from a form, orders. Today every such section is written from nothing: a list page, a form page, routes,
permissions, a menu item. The content types cannot hold it either: their values live in one JSON column, which
cannot be related, indexed or counted.

A **resource** is a class that describes one Eloquent model of the site: which fields its form has and which
columns its list shows. From that description Hata draws the list, the form, the menu item and the permissions.
The table is the developer's: their migration, their columns, their relations. Hata assumes nothing about it,
not even a title. What pages and posts can do beyond that (translations, publishing, trash, a public address,
SEO) a resource gets by **capabilities**: a named set of columns the developer adds in the migration and a
trait on the model.

Resources stand beside the content types. Pages, posts, taxonomies and blocks stay on `entries` as they are; a
resource is for what a site builds itself.

## Decided by the user

- Like Filament: the table is its own, the developer decides the fields, Hata draws what is described.
- One row per language, linked into a group, as pages and posts are (no translations table).
- Capabilities are Hata's rules: a developer who wants translations uses the column set Hata names
  (`translatable`, `sluggable`, …).
- Pages and posts stay as they are; resources are built beside them.
- Built on what Hata has (approach 1 below), in three releases. The users list moves to the shared table later.
- Release 1 also has admin pages (a page that only shows data, as Filament's Page) and read-only resources for
  data that does not come from the database.
- The demo gets a small equipment catalogue on resources (the four tables below, approved), shown from its admin
  pages to its theme pages; it must exercise `BelongsTo` and `HasMany` in every variant.

## Goals

- `php artisan make:resource Equipment` plus a migration and a model gives a working admin section with no Blade
  written by the site.
- Lists filter, sort and search on real columns; a list's query count does not grow with its rows.
- A site or module extends a resource's list and form through the registries that exist (`Admin::columns()`,
  `filters()`, `rowActions()`, `bulkActions()`, `formCards()`), with the target `resources.<key>`.
- Three levels of escape: describe; replace a part (a column, a card, a field's view); replace a page with the
  site's own Livewire component while permissions, routes and the menu stay the resource's.
- The admin's look: Flux free, the cards and proportions of the existing forms.

## Non-goals

- Moving pages, posts, taxonomies or blocks onto resources.
- `BelongsToMany` fields, sorting by a relation's column, inline editing in the list, import/export, charts.
- Resource records in menus' link picker, in block positions or in the admin search index.
- A second UI kit or Filament itself.

## Anti-goals

- A column Hata requires on every resource table.
- A value kept in JSON because Hata had no field for a relation.
- A list that runs a query per row.
- A second way to extend the admin, different from the registries.

## Approaches

1. **Hata's own resource layer on what exists (picked).** The 13 field kinds of the content types are already
   independent of where a value is stored (theme settings use them with their own storage), the list registries
   and `HasListExtensions`/`HasFormExtensions` are model-agnostic, permissions and the menu take any key. What is
   missing is a generic list shell, a generic form page, a save action for a model, and relation fields.
2. **The same, moving the users list onto the shared table in the same release.** Proves the table is universal
   and removes 367 lines of markup, at the cost of touching a working page with protection rules and a third more
   work. Deferred to a step after release 1.
3. **Filament as a dependency.** Its own UI kit, panel, menu and authorization: two looks and two extension
   systems in one admin. Rejected.

## Release 1 (v0.9.0): the core

### What the developer writes

```php
// app/Resources/EquipmentResource.php, listed in config/hata.php → resources
class EquipmentResource extends Resource
{
    public static string $model = Equipment::class;

    public function form(): array
    {
        return [
            Text::make('name')->required(),
            BelongsTo::make('category')->display('name'),
            Text::make('model'),
            Textarea::make('summary'),
            RichText::make('body'),
            MediaFile::make('photo_id'),
            Gallery::make('gallery'),
            Toggle::make('featured'),
            HasMany::make('specs')->fields([
                Text::make('name')->required(), Text::make('value')->required(), Text::make('unit'),
            ])->orderedBy('position'),
        ];
    }

    public function table(): array
    {
        return [
            Column::make('name')->searchable()->sortable(),
            Column::make('category.name'),
            Column::make('featured')->boolean(),
            Column::make('updated_at')->date()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [Filter::relation('category'), Filter::toggle('featured')];
    }
}
```

### `Hata\Resources\Resource`

- `static $model`; `key()` (kebab plural of the class name without `Resource`: `equipment`, `quote-requests`;
  overridable; `^[a-z0-9-]+$`, unique among resources **and** permission groups).
- `form(): list<Field>`, `table(): list<Column>`, `filters(): list<Filter>` (default none).
- `label()`, `pluralLabel()`: the site's `resources.<key>.label|plural`; a field's label
  `resources.<key>.fields.<name>` unless the field names its own key.
- `icon()` (a Heroicon name), `menuGroup()` (default `data`, a new group Hata registers, shown only when it has
  items), `menuOrder()`, `menuParent()`.
- `query(Builder $query): Builder` (the list's base query: scopes, eager loads), `defaultSort(): array{string,
  'asc'|'desc'}` (default the key, descending), `perPage()` (25).
- `recordTitle(Model $record): string`: what names a record in headers, confirmations and toasts (default: the
  first `Text` field's value, else `#<key>`).
- `saving(Model $record, array $data): void`, `saved(Model $record): void`, `deleting(Model $record): void`
  hooks, inside the transaction.
- `can(string $action, AdminUser $user, ?Model $record = null): bool`: default the permission `<key>.<action>`.
- `pages(): array{index?: string, create?: string, edit?: string}`: Livewire component names that replace
  Hata's pages.

Registry `Hata\Resources\Resources` (singleton; `register`, `all`, `find`, `get`, `pattern`), built by a
`ResourcesServiceProvider` from `config('hata.resources')` (a list of classes, default `[]`); a mistake in a
resource (unknown model, a field kind it cannot hold, a repeated key) is a clear exception at registration, as
the content types do. Two things about the model are checked there too: its key must be an auto-incrementing
integer (the list actions and `media_usages.usable_id` are integers; ULID and UUID keys are a known limit), and
in release 1 it must not use `SoftDeletes` (the trash, with media usages kept until the final delete, arrives in
release 2, which lifts the refusal).

### Fields

- The existing kinds are used as they are, with their views: `Text`, `Textarea`, `Number`, `Date`, `Toggle`,
  `Select`, `Color`, `RichText`, `MediaFile`, `Gallery`, `Repeater`. A field's name is the model's attribute.
  `toStorage()`/`toForm()` convert as today; `Gallery` and `Repeater` hold a list, so their column is JSON with an
  array cast on the model (the developer's choice; a relation is the alternative).
- Refused in a resource in this release: `MenuItems` and `Link` (their editors resolve content records).
- New, in `Hata\Resources\Fields`:
  - `BelongsTo::make('category')`: the relation's name; `display('name')` the related column shown; `scope(Closure)`
    to narrow the options; nullable unless `required()`. A native select of up to 200 options ordered by the
    display column; with more, a dialog with a search field (one query per search, 20 rows). Validated with
    `exists` under the same scope.
  - `HasMany::make('specs')->fields([...])`: rows edited inside the parent's form (the look of the repeater);
    sub-fields are the scalar kinds; `orderedBy('position')` keeps the drag order in a column. Saved with the
    parent in one transaction: new rows inserted, changed ones updated, removed ones deleted; a row's id never
    comes from the browser unchecked.
  - `HasMany::make('equipment')->asList()`: the other way to show a has-many, for children that have a form of
    their own (a resource): a card on the parent's edit page listing the related records (the first columns of
    their resource's table, 10 per page, each linking to its form) with an "Add" button that opens the child's
    create form with the parent already chosen (`?<foreign key>=<id>`, checked against the `BelongsTo`'s scope).
    Nothing is saved through it. Shown only to a user who may view the child resource.
- A site's own field kind: a `Field` subclass whose `view()` names a view with a namespace or of the site
  (`admin.fields.rating`) is included as named; one without stays `hata::partials.admin.content.fields.<view>`.
- `unique()` on `Text` and `Number` (ignoring the record itself); `withRules([...])` on any field to add rules
  (`Field::rules()` exists and returns the field's rules). `BelongsTo`'s options, its `exists` check and `unique()`
  all run through one scope hook on the resource (`scopeFor(Builder $query, ?Model $record)`, default untouched),
  which release 2 uses to keep them inside the record's language.

### The list

- Page `hata::admin.resources.index`, class `Hata\Livewire\Admin\ResourceListPage` (uses `HasListExtensions`,
  `WithPagination`). URL state: `q`, `sort`, `dir`, `filter[...]`, `page`.
- A new shared shell `hata::partials.admin.lists.table` holds what the users and content lists each write today:
  the `flux:table`, the header from columns, the row cells, the checkbox column and select-all, the bulk bar, the
  empty state and pagination. The resource list is its first user; the other lists are not moved in this release.
- `Column::make('name')` compiles to a `TableColumn` and is registered under `resources.<key>`, so a module's
  columns sit beside the resource's own and can be reordered or removed by key. Modifiers: `label()`,
  `sortable()` (own columns only), `searchable()`, `boolean()`, `date()`, `badge(array $colors)`, `image()` (a
  media id column, thumbnail), `Column::count('equipment')` (a relation's count through `withCount`, sortable, no
  query per row), `view('name')`, `hideBelow('md'|'lg')`. A dotted name (`category.name`) eager-loads
  the relation; the first column links to the edit page.
- Search is the first capability and ships in release 1, because the match the other lists use is not a query
  rule: it is a `search_index` column filled in PHP with the lowercased text on save (decisions 20 and 84;
  SQLite's `LIKE` folds only ASCII and PostgreSQL's folds nothing). `$table->searchable()` adds `search_index`
  (text, nullable), the trait `Hata\Resources\Concerns\Searchable` marks the model, and `SaveRecord` fills the
  column from the fields and columns marked `searchable()` (own attributes only). A resource that marks a column
  or field `searchable()` on a model without the trait is refused at registration with a message naming the
  migration line; a resource without any shows no search box. `make:resource --migration` writes the line.
  `php artisan resources:reindex-search {resource?}` rebuilds it after the searchable set changes.
- `Filter::select('status', [...])`, `Filter::toggle('featured')`, `Filter::relation('category')`,
  `Filter::date('created_at')` compile to `TableFilter`s under the same target; `TableFilter` gains no new kind
  in this release. So a date filter is a select of preset ranges (today, the last 7 days, the last 30 days, this
  year), and a relation filter is a select of the related records by their display column, capped at 200 options
  (a relation with more needs the site's own `TableFilter`; the spec's known limits say so).
- Row actions Edit and Delete (confirmed, naming the record) and the bulk action Delete are Hata's own entries
  under the target; a site adds its own through the registries.
- Cost: the page query, the count, and one query per eager-loaded relation, whatever the number of rows; checked
  with `AssertsListQueries`.

### The form

- Pages `hata::admin.resources.create|edit`, class `Hata\Livewire\Admin\ResourceFormPage` (`HasFormExtensions`,
  `HasRepeaterRows`). State: `array $data` (field name → form value), `array $children` (per `HasMany`).
- Layout: two columns like the entry form. Main: the fields in order. Side: the Save card, then form cards. A
  resource groups fields with `Section::make('Characteristics')->fields([...])` (a card with a heading) and sends
  a field to the side column with `->aside()`. Sticky Save, Ctrl/Cmd+S, the leave-page warning and "Save and go"
  work as in the entry form.
- Save: `Hata\Actions\Resources\SaveRecord::handle(AdminUser $actor, Resource $resource, ?Model $record, array
  $data, ?Closure $alsoSave = null): Model`: authorizes (`create`/`edit`), validates the rules built from the
  fields (again on the server, so a tampered request is a field error), then in one transaction: `saving`, the
  declared attributes written with `forceFill` (nothing else from the request reaches the model), `save()`, the
  `HasMany` rows, `MediaUsage::sync()` for media fields, `alsoSave` (the form cards), `saved`.
  `DeleteRecord::handle(AdminUser, Resource, Model)`: authorizes `delete`, `deleting`, forgets media usages,
  deletes; a foreign-key refusal becomes a danger toast that says the record is in use.
- A model with media fields uses the trait `Hata\Resources\Concerns\UsesMediaAsResource` (implements `UsesMedia`:
  the usage label and the edit address for the media library, forgetting a deleted file).
- A user with `view` only opens the form read-only, as with content.

### Permissions, menu, routes

- `PermissionRegistry::register($key, ['view', 'create', 'edit', 'delete'], 'permissions')`: labels in the site's
  `lang/*/permissions.php`. The list opens with any of `view`, `edit`, `create`, as the content list does.
- Menu: one lazy provider adds an item per resource (`resources.<key>`), group and order from the resource.
- Routes in `routes/admin.php`: `resources/{resource}`, `resources/{resource}/create`,
  `resources/{resource}/{record}/edit`, names `admin.resources.index|create|edit`, `{resource}` constrained by
  `Resources::pattern()` (code and config, cacheable). `resources` joins the admin's own segments.
- `TargetedRegistry`: the target family `resources.*` and `resources.<key>`. `hata:admin` lists the resources and
  what is registered for each.

### Read-only resources and data that is not in the database

- `readOnly(): bool` on a resource (default false): no Add, no Delete, no bulk actions, the form opens for
  viewing only, and `SaveRecord`/`DeleteRecord` refuse it whatever the user's permissions. Only the `view`
  permission is registered for it.
- A resource always stands on an Eloquent model, because filters, sorting and search are query rules. Data from
  a JSON file, an API or a spreadsheet is shown through a model whose rows are loaded into a table of an
  in-memory SQLite connection when the model boots (the technique of the Sushi package; a site may use that
  package or a dozen lines of its own). For Hata it is an ordinary model: the list, search, sorting and filters
  work unchanged. The spec has a section "Data that is not in the database" with the hand-written version, and
  says the package may be used instead once its support for the site's Laravel version is checked. A source that
  is not Eloquent at all (an interface returning a page of rows) is not built until a real case needs it.

### Admin pages

A page of the admin that is not a list of records: a report, a tool, a screen of numbers.

- A site's Livewire component that extends `Hata\Livewire\Admin\AdminPage` and names, as static methods,
  `slug()` (default from the class name: `ReportsPage` → `reports`), `label()`, `icon()`, `menuGroup()` (default
  `data`), `menuOrder()`, `menuParent()` and `permission()` (default `<slug>.view`, registered as its own
  permission group with the site's labels; null means any user of the admin). The base class declares the
  layout, authorizes in `boot()` and sets the title; the body is the site's own Blade with any queries.
- Listed in `config/hata.php` → `admin.pages` (a list of classes) and held by `Hata\Admin::pages()` (a registry
  on the shared base, so a module adds a page the same way). Hata registers the route `<admin>/<slug>` (name
  `admin.pages.<slug>`), the menu item and the permission. A slug equal to one of the admin's own segments or to
  another page's is refused at registration.
- A table of an arbitrary query on such a page: the component `<x-hata::admin.table>` wraps the shared table
  shell and takes `Column::make()` definitions and a paginator; the trait `WithRecordTable` gives the page the
  sort state in the URL and `tableRecords(Builder $query, array $columns, int $perPage = 25)`.
- `php artisan make:admin-page Reports` writes `app/Admin/Pages/ReportsPage.php`, its view
  `resources/views/admin/pages/reports.blade.php`, the config line and the label and permission lines.

### `make:resource`

`php artisan make:resource Equipment {--model=} {--migration}` writes `app/Resources/EquipmentResource.php` (the
form and table filled from the model's table when it exists: a field and a column per plain column, `BelongsTo`
per `*_id` with a matching relation), adds the class to `config/hata.php` → `resources`, writes the label and
permission lines in every interface language, and with `--migration` a model and a migration stub. Rolled back
whole on a failure, like `make:content-type`. It ends by naming `php artisan permissions:sync`.

### Tests

A fixture resource in `tests/fixtures` with its model and migration (loaded only in the suite): registration
mistakes; the list (columns, search with Cyrillic, sort whitelist, filters, pagination, the query count through
`AssertsListQueries`); the form (every field kind round-trips through a real column, `BelongsTo` over 200
options, `HasMany` add/change/remove/reorder, tampered ids and attributes, `unique`); permissions per action
and the read-only form; media usage; a site column, filter, row action and form card on `resources.<key>`; a
replaced page; the generator against the host fixture. The suite on SQLite, MySQL and PostgreSQL.

### Documents

A new spec `docs/specs/resources.md`, linked from `CLAUDE.md`; `docs/specs/admin-extensions.md` (the new
targets); `docs/specs/package.md` (the extension API: resources, `make:resource`); a guide page for the
documentation site ("Your own data: resources") with the catalogue as its example; decision 89.

## Release 2 (v0.10.0): capabilities of a record

Each is a schema macro and a model trait; a resource notices the trait and switches the matching parts on.

| Capability | Migration | Trait | What appears |
|---|---|---|---|
| Translations | `$table->translatable()`: `locale`, `translation_group` (ULID), unique together | `Translatable` | the language card in the form, "Add translation" (copies the record), linking and unlinking existing records, a language filter and the language chips in the list |
| Publishing | `$table->publishable()`: `status`, `published_at` | `Publishable` | the status in the Save card, publish/unpublish in the list and in bulk, the scope `public()` |
| Trash | `$table->softDeletes()` | Laravel's `SoftDeletes` | the Trash tab, restore, delete for good, pruning after 30 days with `content:prune-trash` |

- A field marked `shared()` has one value for all translations: saving a record writes it to its siblings in the
  same transaction. The value stays a real column in every row, so filters and sorts work in any language. A
  `BelongsTo` to a translatable resource is never shared: each translation points at the record of its own
  language, and "Add translation" pre-selects the target's translation when one exists.
- Removing a content language is refused while a translatable resource has records in it, as it is for content.

## Release 3 (v0.11.0): the public side

- `$table->sluggable()` (`slug`, indexed with `locale` when translatable) and the trait `HasPublicAddress`. The
  resource names its base per language (`catalog`) and, for nested addresses, how a record's path is built from
  its relations; a base is a reserved slug, so no page can take it.
- `ContentRouter` asks record **sources** instead of `Entry` alone: entries stay the first, resources with an
  address are the second, chosen by the first segment (one indexed query, no extra cost for an address that is
  not a resource's). `ContentMatch`, the page response, the alternates and `Sitemap` work on a small
  `PublicRecord` contract that `Entry` and a resource record both meet.
- Theme chain: `theme::resources.<key>.show` → `hata::site.resource` (a plain built-in page of the declared
  fields); list: `theme::resources.<key>.list` → `hata::site.resource-list`. Variables: `record`, `resource`,
  `fields` (values ready to print), `records` (paginator). `records()` reaches resource records from any
  template.
- `$table->seo()` (`meta_title`, `meta_description`) fills `PageMeta`; without it the head comes from
  `recordTitle()`. `hreflang` from the translation group. Drafts preview for an editor as entries do.
- Not in release 3: redirects after a slug change, resource records in menus and positions.

## The demo catalogue (in `hata-demo`, never in Hata)

| Table | Columns | Shows |
|---|---|---|
| `equipment_categories` | name, parent, photo, position | a tree through `BelongsTo` to itself; `HasMany` as a list of the category's equipment; the count column |
| `equipment` | name, category, model, summary, body, photo, gallery, featured, position | relation, media, toggle, filters and sorting on real columns |
| `equipment_specs` | equipment, name, value, unit, position | `HasMany` rows in the equipment form |
| `quote_requests` | name, phone, email, message, equipment, status, created at | an admin-only resource; the theme's quote form saves with the site's own model (`QuoteRequest::create()`, plain Eloquent in the demo's Livewire component), not through `SaveRecord`, which is the admin's action |

Release 1: the four resources in the admin, one language, filled from the imported catalogue pages by a demo
command; an admin page "Quote requests by month" (counts per month and per status from one grouped query, with
a table); and a read-only resource over data that is not in the database (a small JSON file of dealers in the demo,
shown as a list and a view-only form). Release 2: categories and equipment get translations, publishing and trash. Release 3: their public
pages in the `waiz` theme, with the three-level addresses of the original site; the old catalogue pages stay
until then.

## Left to the builder

- The exact Blade of the shared table shell and of the form's sections, in the look of the existing pages.
- How `Column` and `Filter` compile to `TableColumn` and `TableFilter`.
- The names of small helpers and the layout of `tests/fixtures`.
