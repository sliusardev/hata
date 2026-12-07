# Resources, Release 1 (the core) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A site describes one of its Eloquent models in a `Resource` class and gets an admin list, a create/edit form, a menu item and four permissions for it, with `BelongsTo` and `HasMany` fields, without writing Blade.

**Architecture:** `Hata\Resources\Resource` classes are listed in `config/hata.php` → `resources` and held by the `Resources` registry. Their `form()` reuses the content types' `Field` kinds (already storage-neutral) and adds relation fields; their `table()` and `filters()` compile to the existing `TableColumn`/`TableFilter` entries under a new registry target `resources.<key>`. Two generic Livewire pages (`ResourceListPage` on `HasListExtensions`, `ResourceFormPage` on `HasFormExtensions`) draw any resource; `SaveRecord`/`DeleteRecord` are the only writers.

**Tech Stack:** PHP 8.4, Laravel 13, Livewire 4 SFC, Flux free 2.21, Pest on Testbench, spatie/laravel-permission.

**Spec:** `docs/superpowers/specs/2026-12-07-resources-design.md` (section "Release 1"). Read it first; it holds the reasons and the developer-facing example. Also `docs/specs/admin-extensions.md` (registries, targets) and `docs/specs/content.md` (fields, the entry form) for what is reused.

## Global Constraints

- Hata requires no column on a resource table. The only thing required of the model: an auto-incrementing integer key, and in this release no `SoftDeletes`.
- Nothing from a request reaches a model except the attributes of the resource's declared fields (`forceFill` of those only). Ids of related rows that come from the browser are checked against the parent.
- A list's query count does not grow with its rows: the page query, the count, one query per eager-loaded relation.
- Extension goes through the existing registries with the targets `resources.*` and `resources.<key>`; no second mechanism.
- A read-only resource refuses every write in the actions, not only in the markup.
- Flux free only (native `flux:select`, no Pro components). The look of the existing admin: cards, two-column form, proportional fields.
- Hata never names a site class; the fixture resource and model live in `tests/fixtures` and `workbench/`, never in `src/`.
- Strings: `resources/lang/en` and `resources/lang/uk` as `hata::resources.*`, both languages in the same task. A resource's own labels are the site's (`resources.<key>.…`, `permissions.…`).
- Shipped migrations are never edited; this release adds none to Hata (resource tables are the site's).
- Livewire SFC file names are plain ASCII. Every full page declares `#[Layout('hata::layouts.app')]`. Translated page titles go through `render()`/`->title(__())`.
- Before any test run `bootstrap/cache/config.php` must not exist. Never two Pest runs at once; no `pest --parallel`.
- Branch `resources-release-1`, a commit per task.

## Review Focus

1. A tampered request sets an attribute that is not a declared field (`is_admin`, `id`, a foreign key not in the form): expected to be ignored, with the record otherwise saved. Test in Task 5.
2. A `HasMany` row id from another parent sent in the form: expected to be refused, the other parent's row untouched. Test in Task 8.
3. A `BelongsTo` value outside the field's scope, or of a deleted record: a field error, nothing saved. Test in Task 7.
4. A resource whose model has no row yet, and one with a null in every nullable column: the list and the form render (no "attempt to read property on null" from a dotted column or `recordTitle()`). Tests in Tasks 4 and 6.
5. A user with `view` only: the list shows no Delete, no bulk bar, and the form is read-only and refuses a forged save. Tests in Tasks 4 and 6.

---

## File Structure

| File | Responsibility |
|---|---|
| `src/Resources/Resource.php` | the base class a site extends |
| `src/Resources/Resources.php` | the registry, registration checks, the route pattern |
| `src/Providers/ResourcesServiceProvider.php` | builds the registry from config, registers permissions, menu items, list entries, the schema macro |
| `src/Resources/Tables/{Column,Filter}.php` | fluent builders that compile to `TableColumn` / `TableFilter` |
| `src/Resources/Fields/{BelongsTo,HasMany,Section}.php` | the relation fields and the form's grouping |
| `src/Resources/Concerns/{Searchable,UsesMediaAsResource}.php` | model traits |
| `src/Resources/ResourceForm.php` | a resource's fields flattened and classified (plain, belongs-to, has-many inline, has-many list), rules, form↔storage conversion |
| `src/Actions/Resources/{SaveRecord,DeleteRecord}.php` | the writers |
| `src/Livewire/Admin/{ResourceListPage,ResourceFormPage}.php` | the pages' logic |
| `resources/views/livewire/admin/resources/{index,create,edit}.blade.php` | the pages' markup |
| `resources/views/partials/admin/lists/table.blade.php` | the shared table shell |
| `resources/views/partials/admin/resources/*.blade.php` | the form body, the has-many editors, the belongs-to select and dialog |
| `src/Support/Resources/ResourceGenerator.php`, `src/Console/Commands/MakeResource.php`, `ReindexResourceSearch.php` | `make:resource`, `resources:reindex-search` |
| `tests/fixtures/Resources/*`, `workbench/database/migrations/*` | the fixture models, tables and resources |
| `tests/Feature/Resources/*`, `tests/Feature/Admin/Resources/*` | tests |

Fixture (used by every task; created in Task 1): tables `fixture_makers` (`id`, `name`, `country` nullable, `search_index` nullable text, timestamps), `fixture_machines` (`id`, `name`, `maker_id` nullable FK, `model` nullable, `power` nullable integer, `featured` boolean default false, `photo_id` nullable unsignedBigInteger, `gallery` nullable json, `body` nullable text, `released_on` nullable date, `search_index`, timestamps), `fixture_machine_specs` (`id`, `machine_id` FK cascade, `name`, `value`, `unit` nullable, `position` integer default 0). Models `Tests\Fixtures\Resources\{Maker,Machine,MachineSpec}` with relations `Machine::maker()`, `Machine::specs()`, `Maker::machines()`; resources `MakerResource` (key `makers`), `MachineResource` (key `machines`). The migrations live in `workbench/database/migrations` and so run only in the suite.

---

### Task 1: `Resource`, the registry, config, permissions and the fixture

**Files:**
- Create: `src/Resources/Resource.php`, `src/Resources/Resources.php`, `src/Providers/ResourcesServiceProvider.php`, `src/Exceptions/ResourceRegistrationException.php`, the fixture files above, `tests/Feature/Resources/ResourceRegistryTest.php`
- Modify: `src/HataServiceProvider.php` (register the provider beside `ContentServiceProvider`), `config/hata.php` (`'resources' => []` with a comment block), `tests/TestCase.php` (the suite's `hata.resources` = the two fixture resources), `resources/lang/{en,uk}/resources.php` (new group; start with `menu.group`)

**Interfaces — produces:**
- `abstract class Resource`: `public static string $model`; `key(): string`; `label(): string`; `pluralLabel(): string`; `icon(): string` (default `'table-cells'`); `menuGroup(): string` (`'data'`); `menuOrder(): int` (100); `menuParent(): ?string`; `abstract form(): array`; `abstract table(): array`; `filters(): array` (`[]`); `query(Builder $query): Builder`; `scopeFor(Builder $query, ?Model $record): Builder`; `defaultSort(): array` (`[<key name>, 'desc']`); `perPage(): int` (25); `recordTitle(Model $record): string`; `saving(Model $record, array $data): void`; `saved(Model $record): void`; `deleting(Model $record): void`; `can(string $action, AdminUser $user, ?Model $record = null): bool`; `pages(): array`; `permission(string $action): string` (`"{$key}.{$action}"`); `newModel(): Model`; `target(): string` (`'resources.'.$key`).
- `Resources` (singleton): `ACTIONS = ['view', 'create', 'edit', 'delete']`; `register(Resource $resource): void`; `all(): array<string, Resource>`; `find(string $key): ?Resource`; `get(string $key): Resource` (throws); `pattern(): string` (keys joined by `|`, `(?!)` when empty); `forModel(Model|string $model): ?Resource`.
- `ResourceRegistrationException` with named constructors `unknownModel`, `keyTaken`, `invalidKey`, `keyNotInteger`, `softDeletes`.

- [ ] **Step 1: Write the failing tests** (`ResourceRegistryTest.php`): the fixture resources are registered from config with keys `makers`, `machines`; `key()` of a class `QuoteRequestResource` is `quote-requests`; `pattern()` is `makers|machines`; each refusal as a dataset — a model class that does not exist, a key repeated, a key equal to an existing permission group (`users`), a key `Bad_Key`, a model with `$incrementing = false` or `$keyType = 'string'`, a model using `SoftDeletes` — throws the matching `ResourceRegistrationException`; `PermissionRegistry::has('machines.edit')` is true and its label comes from the site's `permissions.items.machines.edit`; `can('edit', $user)` follows the permission; `recordTitle()` is the first `Text` field's value and `#5` for a model with none or an empty one.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Resources/ResourceRegistryTest.php` — FAIL (class missing).
- [ ] **Step 3: Implement.** Mirror `ContentServiceProvider`/`ContentTypes::register()` for the shape. Permissions: `PermissionRegistry::register($key, Resources::ACTIONS, 'permissions')`. Field-kind checks belong to Task 5 (`ResourceForm`), not here.
- [ ] **Step 4: Run** the file — PASS; `composer types:check` — clean; `vendor/bin/pest tests/Feature/Localization/TranslationParityTest.php tests/Feature/Admin` — PASS (the permission-translation test must see labels for the fixture's permissions in `tests/fixtures/lang`).
- [ ] **Step 5: Commit** `Add the resource class and its registry`.

---

### Task 2: The targets `resources.*` and `resources.<key>`, and the contexts

**Files:**
- Modify: `src/Support/Admin/Registry/TargetedRegistry.php` (`validTarget()`, `chain()`), `src/Support/Admin/Lists/ListContext.php`, `src/Support/Admin/Forms/FormContext.php` (each gains a last constructor parameter `public ?Resource $resource = null`), `src/Console/Commands/AdminRegistriesCommand.php` (`hata:admin` lists each resource with what is registered for its target)
- Test: `tests/Feature/Resources/ResourceTargetsTest.php`

**Interfaces — produces:** `Admin::columns('resources.machines')` and the other four targeted registries accept `resources.*` and `resources.<key>` (key `[a-z0-9-]+`, existing or not yet, as content targets do); the chain for `resources.machines` is `resources.*` then `resources.machines`.

- [ ] **Step 1: Failing tests:** an entry added under `resources.*` and one under `resources.machines` are both returned for the target `resources.machines`, in order; neither is returned for `resources.makers` (the specific one) nor for `users` or `content.pages`; `resources.Bad` is refused like other invalid targets; `hata:admin` prints a "Resources" block naming `machines` and a registered column's key.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** the file and `tests/Feature/Admin` (registries, `hata:admin`) — PASS.
- [ ] **Step 5: Commit** `Accept resource targets in the list and form registries`.

---

### Task 3: `Column`, `Filter` and the search capability

**Files:**
- Create: `src/Resources/Tables/Column.php`, `src/Resources/Tables/Filter.php`, `src/Resources/Concerns/Searchable.php`, `resources/views/partials/admin/resources/columns/{boolean,image,badge}.blade.php`
- Modify: `src/Providers/ResourcesServiceProvider.php` (in the application `booting` callback where Hata registers its own entries: every resource's columns and filters into `Admin::columns($resource->target())`/`Admin::filters(...)`; the `Blueprint::macro('searchable', …)` adding `text('search_index')->nullable()`), `src/Resources/Resources.php` (refuse a `searchable()` column on a model without the trait: `ResourceRegistrationException::notSearchable($resource, 'Add $table->searchable() to its migration and the Searchable trait to the model')`), `resources/lang/{en,uk}/resources.php` (`filters.date.*`)
- Test: `tests/Feature/Resources/ResourceTableTest.php`

**Interfaces — produces:**
- `Column::make(string $name): static`, `Column::count(string $relation): static`; modifiers `label(string $key)`, `sortable()`, `searchable()`, `boolean()`, `date()`, `badge(array $colors)`, `image()`, `view(string $view)`, `hideBelow('md'|'lg')`; `toTableColumn(Resource $resource, int $order): TableColumn`; readers `name`, `isSearchable`, `isSortable`. Key = the name (`category.name` stays the key). A dotted name sets `with: [<relation>]` and reads through `data_get`; `count` sets `with` to a closure applying `withCount` and a sort on `<relation>_count`. Default label `resources.<key>.fields.<name>` (the site's), dotted names by their relation (`resources.<key>.fields.maker`).
- `Filter::select(string $attribute, array $options)`, `Filter::toggle(string $attribute)`, `Filter::relation(string $relation, string $display = 'name')`, `Filter::date(string $attribute)`; `toTableFilter(Resource $resource, int $order): TableFilter`. `relation`: up to 200 options ordered by the display column, applies `where(<foreign key>, $value)`. `date`: options `today`, `7d`, `30d`, `year`.
- Trait `Searchable`: `searchableText(): string` supplied by the resource at save (Task 5 calls `fillSearchIndex(array $texts)`), `scopeSearch(Builder $query, ?string $term)` matching `search_index` as `Hata\Models\Concerns\HasSearchIndex::scopeSearch` does (reuse its normalisation; read that trait first).

- [ ] **Step 1: Failing tests:** `MachineResource`'s compiled columns under `resources.machines` have keys `name`, `maker.name`, `featured`, `updated_at` in that order and a module's column added with a lower `order` comes first; `maker.name` declares the `maker` eager load; `Column::count('machines')` on makers yields `machines_count` through one `withCount`; a sortable own column has a sort closure and a dotted one marked `sortable()` is refused at registration; each filter kind narrows a query as stated (dataset with seeded rows; `date` with `Carbon::setTestNow`); a relation filter over 201 makers lists 200; `scopeSearch('ЕКСТРУДЕР')` finds a row whose index holds `екструдер`; registering a resource with a searchable column on a model without `Searchable` throws.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** the file — PASS; types clean.
- [ ] **Step 5: Commit** `Compile a resource's columns and filters into the list registries`.

---

### Task 4: The list page, the shared table shell, routes, menu, delete

**Files:**
- Create: `src/Livewire/Admin/ResourceListPage.php`, `resources/views/livewire/admin/resources/index.blade.php`, `resources/views/partials/admin/lists/table.blade.php`, `src/Actions/Resources/DeleteRecord.php`
- Modify: `routes/admin.php` (`Route::livewire('resources/{resource}', …)->where('resource', app(Resources::class)->pattern())->name('resources.index')`, registered only when at least one resource exists), `src/Providers/ResourcesServiceProvider.php` (the menu group `data` at order 700 and a lazy item per resource, permission closure = `admin.access` and any of view/edit/create; Hata's own row actions `edit`, `delete` and bulk action `delete` under `resources.*`), `resources/lang/{en,uk}/resources.php` (`list.*`, `actions.*`, `messages.*`, `menu.group`: "Data" / «Дані»)
- Test: `tests/Feature/Admin/Resources/ResourceListTest.php` (uses `Hata\Testing\AssertsListQueries`)

**Interfaces — produces:**
- `ResourceListPage` (abstract Livewire class; the SFC extends it): `#[Locked] public string $resourceKey`; `#[Url(as: 'q', except: '')] public string $search`; `#[Url(except: '')] public string $sort`; `#[Url(except: '')] public string $dir`; `mount(string $resource)`; computed `resource(): Resource`, `records(): LengthAwarePaginator`; `sortBy(string $key): void`; implements `listContext()` (`new ListContext($resource->target(), null, resource: $resource)`), `recordQuery()`, `forgetList()`, `authorizeList()`; handlers `deleteRecord(int $id)`, `deleteSelected()`.
- `partials/admin/lists/table.blade.php` variables: `$columns` (list of `TableColumn`), `$records` (paginator), `$context`, `$sortBy`, `$direction`, `$selectable` (bool), `$rowUrl` (`Closure(Model): ?string`, the first column's link), `$emptyHeading`, `$emptyText`. It includes the existing `partials/admin/lists/{column-header,column-cell,row-actions,bulk-actions,filters,action-confirm}` partials; the select-all Alpine is taken from `resources/views/livewire/admin/users/index.blade.php` as it is (the users and content lists are **not** changed).
- `DeleteRecord::handle(AdminUser $actor, Resource $resource, Model $record): void` — authorizes `$resource->can('delete', …)` (`AuthorizationException`), in a transaction: `$resource->deleting()`, `MediaUsage` rows of the record removed, `delete()`. A `QueryException` from a foreign key is rethrown as `Hata\Exceptions\ProtectedActionException` with `hata::resources.messages.in_use`.

- [ ] **Step 1: Failing tests:** the page answers 200 for a user with `machines.view`, 403 without any of the three, 404 for `resources/nothing`; it shows the column labels, a row's values, a maker's name through the relation and "—" for a machine without a maker (Review Focus 4), and the empty state with no rows; search (`?q=екс` finds «Екструдер»), sort by `name` both ways and a forged `sort=password` falls back to the default; a filter narrows; pagination at 26 rows; `assertListQueriesStable` (seed 3 rows, then 30); Delete on a row asks, then deletes and toasts, and is absent and refused (forged call → 403) for `view` only (Review Focus 5); bulk delete removes the selected and nothing else; a maker with machines is not deleted and a danger toast says it is in use; the sidebar shows "Machines" under "Data" for a permitted user and not otherwise; a site row action registered under `resources.machines` appears in the "⋮" menu.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** The page title `->title($resource->pluralLabel())`. Header: the title, the search field (only when the model is `Searchable`), the filters, and "Add" for a user who may create (the link to `admin.resources.create` is added in Task 6; until then render it only when the route exists).
- [ ] **Step 4: Run** the file — PASS; `tests/Feature/Admin` — PASS; `npm run build`, commit `dist/` if it changed.
- [ ] **Step 5: Commit** `Draw a resource's list`.

---

### Task 5: `ResourceForm` and `SaveRecord` for plain fields

**Files:**
- Create: `src/Resources/ResourceForm.php`, `src/Resources/Fields/Section.php`, `src/Actions/Resources/SaveRecord.php`, `src/Resources/Concerns/UsesMediaAsResource.php`
- Modify: `src/Support/Content/Fields/Field.php` (`withRules(array $rules): static` merged after `typeRules()`; `aside(): static` + `public bool $isAside`; `Text` and `Number` get `unique(): static` + `public bool $isUnique`; `viewName(): string` — `view()` as it is when it contains `::` or a dot, else `hata::partials.admin.content.fields.<view()>`, and the three places that build that path today call it), `src/Resources/Resources.php` (registration refuses `MenuItems` and `Link` fields: `ResourceRegistrationException::fieldNotSupported`)
- Test: `tests/Feature/Resources/SaveRecordTest.php`

**Interfaces — produces:**
- `Section::make(string $labelKey): static`, `->fields(array $fields): static`, `->aside(): static`.
- `ResourceForm::for(Resource $resource): self`; `fields(): list<Field>` (flattened, without sections); `plain(): list<Field>`; `layout(): array{main: list<Field|Section>, side: list<Field|Section>}`; `rules(?Model $record): array<string, array>` keyed `data.<name>`; `fill(?Model $record): array<string, mixed>` (form values via `toForm`, a field's empty value for a new record); `labelFor(Field $field): string` (`resources.<key>.fields.<name>` unless the field set its own key).
- `SaveRecord::handle(AdminUser $actor, Resource $resource, ?Model $record, array $data, ?Closure $alsoSave = null): Model` — as the spec's "The form" section: authorize `create` or `edit`; validate `ResourceForm::rules()` (`ValidationException` with keys `data.<name>`); transaction: `saving`, `forceFill` of the plain fields' `toStorage` values only, search index when the model is `Searchable` (lowercased text of the `searchable()` fields and columns that are own attributes), `save()`, `MediaUsage::sync($record, $field->name, $field->mediaIds($stored))` for each field with `holdsMedia()`, `$alsoSave($record)` wrapped in `FormCardFailed::guard` as `UpdateEntry` does, `saved`. `unique()` compiles to `Rule::unique` on the model's table and connection, ignoring the record, through `$resource->scopeFor()`.
- `UsesMediaAsResource` implements `Hata\Contracts\UsesMedia` for a resource model: label = the resource's label + `recordTitle()`, url = the record's edit route for a viewer who may view it, `forgetMedia($field, $mediaId)` rewrites the attribute through the field's `withoutMedia()`.

- [ ] **Step 1: Failing tests:** creating and updating a machine round-trips every plain kind the fixture has through its real column (`Text`, `Number`, `Toggle`, `Date`, `RichText` through the sanitizer's output as the field does, `MediaFile`, `Gallery` into the JSON column); required and type rules produce errors keyed `data.name`; `unique()` refuses a second machine with the same `model` and accepts saving the first again; `withRules(['max:5'])` applies; Review Focus 1 — `$data` carrying `id`, `maker_id` (not a declared plain field in this test's resource) and `search_index` saves the record with those untouched; a user without `machines.create` gets `AuthorizationException`; media usages are synced and `DeleteMedia` of the photo clears `photo_id`; the search index holds the lowercased name; `saving`/`saved` hooks run inside the transaction (a throwing `saved` leaves no row); `$alsoSave` receives the saved model and its failure rolls back; a `Section` flattens and `aside()` lands in `layout()['side']`; a resource with a `Link` field is refused at registration.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** the file and `tests/Feature/Content tests/Feature/Themes` (the `Field` changes must not move them) — PASS; types clean.
- [ ] **Step 5: Commit** `Save a resource record from its declared fields`.

---

### Task 6: The form pages

**Files:**
- Create: `src/Livewire/Admin/ResourceFormPage.php`, `resources/views/livewire/admin/resources/{create,edit}.blade.php`, `resources/views/partials/admin/resources/form.blade.php`
- Modify: `routes/admin.php` (`resources/{resource}/create` → `resources.create`; `resources/{resource}/{record}/edit` with `whereNumber('record')` → `resources.edit`), `resources/lang/{en,uk}/resources.php` (`form.*`)
- Test: `tests/Feature/Admin/Resources/ResourceFormTest.php`

**Interfaces — produces:** `ResourceFormPage` (`HasFormExtensions`, `HasRepeaterRows`): `#[Locked] public string $resourceKey`; `#[Locked] public ?int $recordId = null`; `public array $data = []`; `mount(string $resource, ?int $record = null)`; computed `resource()`, `record(): ?Model`, `form(): ResourceForm`, `readOnly(): bool`; `save(): void`, `saveAndGo(string $url): void`, `delete(): void`; `formContext()` = `new FormContext($resource->target(), null, Auth::user(), $creating, $resource)`. Field views are included with `$model = 'data.'.$field->name`, `$field`, `$readOnly`, `$images`, `$locale` (the default content language), `$fieldLabel`.

- [ ] **Step 1: Failing tests:** create page 200 with `machines.create`, 403 without; edit page 200 with `view` only and then read-only — no Save button, every input disabled, a forged `save` → 403 (Review Focus 5); 404 for a missing record; saving a new machine redirects to its edit page with a toast and saving an existing one stays on the page; field errors show under their fields; a record whose nullable columns are all null opens (Review Focus 4); a `Section` renders as a card with its heading and an `aside()` field in the side column; a form card registered under `resources.machines` renders, validates and saves with the record; Delete on the edit page asks, deletes and returns to the list; a site field kind whose `view()` is `fixtures::rating` renders that view (fixture view in `tests/fixtures/views`).
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** Layout, sticky Save card, Ctrl/Cmd+S, the leave-page warning and "Save and go": take them from `partials/admin/content/entry-form.blade.php` and `resources/js/entry-form.js` — reuse the script's Alpine component as it is if it does not name entry fields, else extract its generic part into `resources/js/record-form.js` used by both (say which in the report). Page titles: the plural label on the list, "New …" / the record's title on the form.
- [ ] **Step 4: Run** the file — PASS; `npm run build`, commit `dist/` if changed.
- [ ] **Step 5: Commit** `Draw a resource's create and edit forms`.

---

### Task 7: `BelongsTo`

**Files:**
- Create: `src/Resources/Fields/BelongsTo.php`, `resources/views/partials/admin/resources/fields/belongs-to.blade.php`
- Modify: `src/Resources/ResourceForm.php` (classifies it as plain: the attribute is the relation's foreign key), `src/Livewire/Admin/ResourceFormPage.php` (`searchRelated(string $field, string $term): array`, prefill from the query string), `resources/lang/{en,uk}/resources.php`
- Test: `tests/Feature/Resources/BelongsToFieldTest.php`

**Interfaces — produces:** `BelongsTo::make(string $relation)`; `display(string $column): static` (default `name`); `scope(Closure $scope): static`; `attribute(Model $model): string` (the foreign key name, read from the relation); `options(Resource $resource, ?Model $record): array<int, string>` (up to 201 rows: 201 means "too many"); `search(Resource $resource, ?Model $record, string $term): array<int, string>` (20 rows, a case-insensitive match through the related model's `search` scope when it is `Searchable`, else `LIKE`); rules `nullable|required`, `integer`, and an `exists` closure through `scope` and `$resource->scopeFor()`. Constant `SELECT_LIMIT = 200`.

- [ ] **Step 1: Failing tests:** the form shows a select of makers ordered by name with an empty option when nullable; saving sets `maker_id`; Review Focus 3 — an id outside `scope()` and the id of a deleted maker are errors on `data.maker_id` and nothing is saved; with 201 makers the select is replaced by the dialog trigger, `searchRelated('maker', 'сім')` returns at most 20 matches and never rows outside the scope, and the chosen record's name shows on the closed field; `resources/machines/create?maker_id=<id>` opens with that maker chosen, and an id outside the scope is ignored; a self-relation (`Maker::parent` is not in the fixture — add `parent_id` nullable FK and `parent()` to `fixture_makers`/`Maker` in this task's fixture change) never offers the record itself.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement** (native `flux:select`; the dialog is a `flux:modal` with a search input debounced 300 ms and a list of buttons). **Step 4: Run** the file and `tests/Feature/Admin/Resources` — PASS.
- [ ] **Step 5: Commit** `Add the belongs-to field`.

---

### Task 8: `HasMany` as rows in the parent's form

**Files:**
- Create: `src/Resources/Fields/HasMany.php`, `resources/views/partials/admin/resources/fields/has-many-rows.blade.php`
- Modify: `src/Resources/ResourceForm.php` (`inlineChildren(): list<HasMany>`; rules `children.<name>.*.<sub>`; `fillChildren(?Model $record): array`), `src/Actions/Resources/SaveRecord.php` (a 6th parameter `array $children = []`, written after the parent's `save()`), `src/Livewire/Admin/ResourceFormPage.php` (`public array $children = []`; `addChildRow(string $field)`, `removeChildRow(string $field, int $index)`, `moveChildRow(string $field, int $from, int $to)`)
- Test: `tests/Feature/Resources/HasManyRowsTest.php`

**Interfaces — produces:** `HasMany::make(string $relation)`; `fields(array $fields): static` (sub-fields: `Text`, `Textarea`, `Number`, `Date`, `Toggle`, `Select`, `Color` only — others refused at registration); `orderedBy(string $column): static`; `max(int $rows): static` (default 100). Form shape: `children[<relation>] = list<array{id: ?int, …sub-field values}>`.

- [ ] **Step 1: Failing tests:** a new machine saved with two specs creates both with `position` 0 and 1; reopening shows them in order; changing one, removing one and adding one results in exactly those writes (assert by ids); reordering rewrites `position`; a sub-field's required rule errors at `children.specs.1.value`; Review Focus 2 — a row carrying the id of another machine's spec is refused with a validation error and that spec is unchanged; attributes outside the sub-fields in a row are ignored; 101 rows are refused; everything rolls back when a row fails; deleting the parent removes its specs (the fixture's FK cascades) and the list still deletes.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement** (the look of the repeater: a card of rows with a drag handle, the sub-fields in one line on wide screens, "Add" under the rows; reuse the repeater's Alpine drag code). **Step 4: Run** — PASS; `npm run build` if JS or classes changed.
- [ ] **Step 5: Commit** `Edit has-many rows inside the parent's form`.

---

### Task 9: `HasMany` as a list of related records

**Files:**
- Modify: `src/Resources/Fields/HasMany.php` (`asList(): static`, `public bool $isList`), `src/Resources/ResourceForm.php` (`relatedLists(): list<HasMany>`), `resources/views/partials/admin/resources/form.blade.php`, `resources/lang/{en,uk}/resources.php`
- Create: `resources/views/partials/admin/resources/fields/has-many-list.blade.php`
- Test: `tests/Feature/Admin/Resources/HasManyListTest.php`

**Interfaces — consumes:** `Resources::forModel()` (the child's resource), `BelongsTo`'s query-string prefill (Task 7). **Produces:** on the parent's **edit** page only, a card titled with the child resource's plural label: the first three columns of the child's `table()` for the related records, 10 per page (its own page name), each row linking to the child's edit page, an "Add" button to `resources.create` with `?<foreign key>=<parent id>`. Registration refuses `asList()` when the related model has no resource.

- [ ] **Step 1: Failing tests:** `MakerResource` with `HasMany::make('machines')->asList()`: the maker's edit page lists its machines and not another maker's; a user without `machines.view` does not see the card; "Add" is shown only with `machines.create` and its link carries `maker_id`; 11 machines paginate without resetting the parent form's unsaved input; the create page shows no card; nothing in `SaveRecord` writes through it; the card costs two queries whatever the count.
- [ ] **Step 2–4:** FAIL, implement, PASS.
- [ ] **Step 5: Commit** `List a record's related records on its form`.

---

### Task 10: Replaced pages, `resources:reindex-search`

**Files:**
- Modify: `routes/admin.php` (the three routes resolve the component per request: a small invokable `Hata\Http\Controllers\Admin\ResourcePageController` is **not** used — instead register, for each resource that names a page in `pages()`, a route for its key before the generic ones, pointing at the named component), `src/Console/Commands/AdminRegistriesCommand.php` (shows replaced pages)
- Create: `src/Console/Commands/ReindexResourceSearch.php` (`resources:reindex-search {resource?}`), a card entry on the maintenance page only if `ReindexContentSearch` has one built the same way (follow it)
- Test: `tests/Feature/Admin/Resources/ReplacedPagesTest.php`, `tests/Feature/Resources/ReindexResourceSearchTest.php`

- [ ] **Step 1: Failing tests:** a fixture resource whose `pages()` returns `['index' => 'fixtures.makers-index']` (a Livewire SFC in `tests/fixtures` extending `ResourceListPage`) serves that component at `resources/makers`, with the same permission checks, while its create and edit pages stay Hata's; `route('admin.resources.index', 'makers')` still builds the address; the command rebuilds `search_index` for every row in chunks of 500, for one resource or all, skips a resource whose model is not `Searchable`, and prints counts in English.
- [ ] **Step 2–4:** FAIL, implement, PASS (also `tests/Feature/Admin` and the `AdminPath` suite).
- [ ] **Step 5: Commit** `Let a resource replace a page, and rebuild its search index`.

---

### Task 11: `make:resource`

**Files:**
- Create: `src/Support/Resources/ResourceGenerator.php`, `src/Support/Resources/GeneratedResource.php`, `src/Console/Commands/MakeResource.php`
- Modify: `src/HataServiceProvider.php` (register the command)
- Test: `tests/Feature/Resources/MakeResourceTest.php` (in the `Install` suite's style: against copies of `tests/fixtures/host`)

**Interfaces — produces:** `ResourceGenerator::generate(string $name, ?string $model = null, bool $withMigration = false): GeneratedResource`. Writes `app/Resources/<Name>Resource.php`; inserts the class into `config/hata.php` → `resources` (publishing the config when the site has none) with its import; adds `resources.<key>.{label,plural}` and, for each generated field, `resources.<key>.fields.<name>` to `lang/<locale>/resources.php`, and `groups.<key>` plus the four `items.<key>.*` to `lang/<locale>/permissions.php`, for every interface language (English text in each, as `make:content-type` does). With an existing table: a field and a column per plain column by its type (string → `Text`, text → `Textarea`, integer/decimal → `Number`, boolean → `Toggle`, date/datetime → `Date`; `id`, timestamps, `search_index` skipped), `BelongsTo` for a `*_id` whose model has the matching relation method. With `--migration`: `app/Models/<Name>.php` and a migration with `$table->id()`, `$table->string('name')`, `$table->searchable()`, timestamps, and the model using `Searchable`. Refusals before anything is written: the class file exists, the key is taken by a resource or a permission group, the config is cached. Everything is rolled back on a failure.

- [ ] **Step 1: Failing tests:** each output above against the host fixture; the generated class loads and registers; a second run for the same name is refused and changes nothing; a failure injected at the lang step restores the config and removes the class; the command's last line names `php artisan permissions:sync`.
- [ ] **Step 2–4:** FAIL, implement (reuse `ContentTypeGenerator`'s file-editing helpers by extracting them into a shared `Hata\Support\Install\ConfigFileEdits` only if they can move unchanged; otherwise call the generator's public surface and say so in the report), PASS; the `Install` suite — PASS.
- [ ] **Step 5: Commit** `Add make:resource`.

---

### Task 12: Read-only resources, and a model over data that is not in the database

**Files:**
- Modify: `src/Resources/Resource.php` (`readOnly(): bool`, default false), `src/Resources/Resources.php` (registers only `view` for a read-only resource), `src/Actions/Resources/{SaveRecord,DeleteRecord}.php` (refuse with `AuthorizationException`), `src/Livewire/Admin/{ResourceListPage,ResourceFormPage}.php` and their views (no Add, no Delete row or bulk action, no checkbox column; the form read-only), `src/Providers/ResourcesServiceProvider.php` (Hata's `edit` row action is labelled "View" for a read-only resource)
- Create: `tests/fixtures/Resources/{Office,OfficeResource}.php`, `tests/fixtures/Resources/offices.json`
- Test: `tests/Feature/Admin/Resources/ReadOnlyResourceTest.php`

The fixture `Office` model is not backed by a migration: on boot it creates the table `offices` on its own in-memory SQLite connection (`config(['database.connections.fixture_memory' => ['driver' => 'sqlite', 'database' => ':memory:']])`) and inserts the rows of `offices.json` (`id`, `city`, `address`, `phone`). No package is added to Hata.

- [ ] **Step 1: Failing tests:** `Resources::get('offices')` registers and only `offices.view` exists; the list shows the JSON's rows, sorts by `city` and, with a `Filter::select('city', …)`, narrows — on the default connection being SQLite, MySQL or PostgreSQL alike (the model has its own connection); no Add button, no checkbox column, no Delete; the row action reads "View" and opens the form with every input disabled and no Save; a forged `save` and a forged `deleteRecord` answer 403 even for a super-admin; the create route answers 403.
- [ ] **Step 2–4:** FAIL, implement, PASS; then `tests/Feature/Admin/Resources` whole — PASS.
- [ ] **Step 5: Commit** `Add read-only resources`.

---

### Task 13: Admin pages

**Files:**
- Create: `src/Livewire/Admin/AdminPage.php`, `src/Support/Admin/Pages/{AdminPages,AdminPageEntry}.php` (the registry on `Hata\Support\Admin\Registry\Registry`), `src/Livewire/Admin/Concerns/WithRecordTable.php`, `resources/views/components/admin/table.blade.php`, `src/Support/Admin/Pages/AdminPageGenerator.php`, `src/Console/Commands/MakeAdminPage.php`, `tests/fixtures/Admin/Pages/ReportsPage.php` with its view in `tests/fixtures/views`
- Modify: `src/Admin.php` (`pages(): AdminPages`), `src/HataServiceProvider.php` (the registry singleton; pages from `config('hata.admin.pages')` added in the `booting` callback; the command), `config/hata.php` (`admin.pages => []`), `routes/admin.php` (a route per registered page: `Route::livewire($slug, $class)->name('pages.'.$slug)`), the menu provider (an item per page), `src/Console/Commands/AdminRegistriesCommand.php` (lists pages), `resources/lang/{en,uk}` as needed
- Test: `tests/Feature/Admin/Pages/AdminPagesTest.php`, `tests/Feature/Admin/Pages/MakeAdminPageTest.php`

**Interfaces — produces:**
- `abstract class AdminPage extends Livewire\Component`: static `slug(): string`, `label(): string` (the site's `admin_pages.<slug>.label`), `icon(): string` (`'document-chart-bar'`), `menuGroup(): string` (`'data'`), `menuOrder(): int` (100), `menuParent(): ?string`, `permission(): ?string` (`"{$slug}.view"`); `boot()` authorizes; the layout `hata::layouts.app` and the title are applied by the base (a `#[Layout]` attribute on the base class and `->title()` in a `rendering` hook; if Livewire 4 does not inherit the attribute, apply the layout in the hook too and say so in the report).
- `AdminPages::add(string $class): void`, `all()`, `find(string $slug)`; refusals (`InvalidArgumentException` with a clear message): not an `AdminPage`, slug not `^[a-z0-9-]+$`, slug repeated, slug equal to a first segment of an existing admin route.
- `WithRecordTable`: `#[Url(except: '')] public string $sort`, `#[Url(except: '')] public string $dir`, `sortBy(string $key): void`, `tableRecords(Builder $query, array $columns, int $perPage = 25): LengthAwarePaginator` (eager loads and the whitelisted sort from the `Column` definitions).
- `<x-hata::admin.table :columns="$columns" :records="$records" :sort-by="$sort" :direction="$dir" />` — the shared shell without selection and row actions.
- `AdminPageGenerator::generate(string $name): GeneratedAdminPage`; `php artisan make:admin-page {name}`.

- [ ] **Step 1: Failing tests:** the fixture page answers 200 at `<admin>/reports` for a user with `reports.view`, 403 without, and is listed in the sidebar under "Data" only for the former; a page whose `permission()` is null opens for any admin user and registers no permission; `reports.view` is registered with its label; each refusal; the page's table renders columns from `Column` definitions over an arbitrary query, sorts by a whitelisted column, ignores a forged one, and its query count is stable through `AssertsListQueries`; the custom admin path suite serves it under the changed path; `hata:admin` lists it; the generator writes the class, the view, the config line and the lang lines against the host fixture, refuses a taken slug, and rolls back on failure.
- [ ] **Step 2–4:** FAIL, implement, PASS (`tests/Feature/Admin`, the `AdminPath` and `Install` suites).
- [ ] **Step 5: Commit** `Add admin pages`.

---

### Task 14: Documents, the full checks, the demo catalogue

**Files (Hata):** create `docs/specs/resources.md` (with the section "Data that is not in the database": the hand-written in-memory model, and the Sushi package as an option after checking that it supports the Laravel version in use) and `docs/specs/admin-pages.md`; modify `docs/specs/admin-extensions.md` (targets `resources.*`, `resources.<key>`; Hata's own keys and orders there), `docs/specs/package.md` (extension API: resources, `make:resource`, `resources:reindex-search`, `config resources`), `docs/specs/content.md` (the `Field` additions: `withRules`, `aside`, `unique`, a site's own field view), `docs/decisions.md` (decision 89) and `CLAUDE.md` (its index line, a "Resources" bullet under Package structure, the spec link), `website/` guide page "Your own data: resources" where the site's hand-written guides live (reference pages are synced from `docs/`), `README.md` (one paragraph).

**Files (demo, `/Users/vitalii/Herd/hata-demo`, its own commits):** migrations and models `EquipmentCategory`, `Equipment`, `EquipmentSpec`, `QuoteRequest` (columns as the spec's demo table); `app/Resources/{EquipmentCategory,Equipment,QuoteRequest}Resource.php` (`Equipment` with `BelongsTo` category, `HasMany` specs as rows; `EquipmentCategory` with `BelongsTo` parent, `HasMany` equipment `asList()`, `Column::count('equipment')`; `QuoteRequest` with `BelongsTo` equipment, a `Select` status and its filter); `app/Console/Commands/ImportDemoCatalog.php` (`demo:catalog`, re-runnable: Ukrainian catalogue pages → categories and equipment, their images reused by media id, no records deleted); the theme's quote form component in `themes/waiz/livewire` saves a `QuoteRequest`; lang lines in the demo's `lang/{en,uk}`; `app/Admin/Pages/QuoteReportPage.php` with its view (requests per month and per status from one grouped query, shown with `<x-hata::admin.table>`); a read-only resource over a small JSON file in the demo (`storage/app/demo/dealers.json`, model on an in-memory SQLite connection).

- [ ] **Step 1:** Write Hata's documents.
- [ ] **Step 2:** `npm run build`; `git status dist` clean or committed.
- [ ] **Step 3:** `bootstrap/cache/config.php` absent; `composer test` green; then the suite on MySQL, then on PostgreSQL.
- [ ] **Step 4: Commit** `Document resources`.
- [ ] **Step 5:** Build the demo catalogue; in the demo run `php artisan migrate`, `permissions:sync`, `demo:catalog`, `vendor:publish --tag=hata-assets --force`; check each admin page answers 200 as the demo's admin (a temporary Pest dump or headless screenshot as before); commit in the demo.
- [ ] **Step 6:** Stop for the user's browser pass (https://hata.test/admin: the four resources — lists, search, filters, forms, the category's related list, specs rows, a quote sent from the site; the report page; the read-only resource). Merge, push, CI and the tag `v0.9.0` only on the user's word.
