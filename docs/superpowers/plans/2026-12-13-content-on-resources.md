# Content types on the resource engine (release 6a) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A content type becomes a ready-made resource over `entries`: its list and form are `ResourceListPage` and `ResourceFormPage`, every write goes through the resource actions, and the `Entry*` admin pages and content's write actions are removed, with nothing an editor uses today lost.

**Architecture:** `Entry` fits the resource storage contract (approach B). Two model seams make this work. `translationGroupColumn()` lets `Entry` keep `entry_group_id`, and `newTranslationGroup()` lets it insert the `entry_groups` anchor row. Shared values move to a per-row `entries.shared` JSON column that the engine syncs whole. `ContentType extends Resource`, and `Resources` holds every resource with a `ResourceKind` (`Site`, `Core`, `Content`). Generic features (JSON fields, tree list and trash, language move, author, template, availability, targets, address writer) land in the engine, and content uses them. Addresses stay on `EntryPaths` behind `Resource::addressWriter()` until 6b. The Blocks list keeps its old list code until item 7.

**Tech Stack:** PHP 8.4, Laravel 13, Livewire 4, Flux free, Pest 5 on Testbench, Larastan level 7.

**Spec:** `docs/superpowers/specs/2026-12-13-content-on-resources-design.md`. Read it whole: this plan argues from it and does not repeat its tables.

## Global Constraints

- Branch `content-on-resources`, target v0.20.0. Breaking changes are allowed, with no shims (there is no real site yet). The demo's types are updated in the same release.
- The admin addresses stay exactly as they are: `<admin>/content/<key>`, `<admin>/content/<key>/create`, `<admin>/content/<key>/<id>/edit`. Route names stay `admin.content.index|create|edit`, with parameters `{resource}` and `{record}`. Every link is built with `getUrl()`.
- A shipped migration is never edited. The new migration is `database/migrations/2026_12_13_000001_entries_on_resource_contract.php`, with a working `down()`.
- Site-facing names follow Filament: `modelLabel()`, `pluralModelLabel()`, `navigationIcon()`. `label()`, `pluralLabel()` and `icon()` are removed from `ContentType`.
- Not touched:
  - Blocks' own pages: `BlockListPage`, `BlockPositionsPage`, `block_placements`.
  - The public side: `ContentRouter`, `ContentSource`, path building in `EntryPaths`, `entry_redirects`, `Sitemap`, `HomePage` lookup, themes' content views.
  - `entry_groups` is not dropped.
- Allowed duplicates, each with a docblock line `Blocks list only; removed in roadmap item 7.`:
  - `ListsEntries`, `TrashEntry`, `RestoreEntry`, `DeleteEntry`, `EmptyEntryTrash`, `BulkEntries`, `SetEntryStatus`;
  - the partials `partials/admin/content/{list-table,list-tabs,list-dialogs}`.

  `EntryPaths` stays behind `addressWriter()` until 6b. No other duplicate is allowed.
- Performance:
  - A content list costs the same number of queries for 1 and 20 rows (`AssertsListQueries`), and no more than today's list.
  - The entry edit form costs no more queries than the baseline Task 2 records before changing anything.
  - Registering a type costs no query.
- Every new translation key goes into `en` and `uk`. Flux free only.
- Specs and decisions are updated in the commit that changes the behaviour. Task 4 does the final consolidation.
- Tests during tasks: only the task's own and nearest test files, on SQLite. Also run `vendor/bin/phpstan analyse <touched paths>` and `vendor/bin/pint <touched files>`. The full suite and MySQL/PostgreSQL run only at the end.
- If CSS or JS changes: run `npm run build`, commit `dist/`, then republish assets in the demo.

## Review Focus

1. **The data move on a real group.** Take a group with two live entries, one trashed entry, shared values and a media usage recorded on the `EntryGroup`. After `up()`, every entry (the trashed one too) has `shared` equal to the old group JSON and its own usage row, and no usage is recorded on a group. `down()` restores `entry_groups.shared`. Pinned in Task 1.
2. **Unlinking keeps the anchor rows right.** Unlink one entry of a two-entry group that has a block placement. The unlinked entry gets a new `entry_groups` row of its type. The placement stays on the old group, with the remaining entry. Unlinking the last entry leaves no empty anchor row. Linking bumps the surviving group's `updated_at`. Pinned in Task 1.
3. **A field removed from code loses no data.** A type stores `shared.gallery`, then its class drops `gallery`. Saving the record, and creating a translation from it (by a translator without `edit`), both keep `gallery` in `shared`. Pinned in Task 1 (engine) and Task 2 (content form).
4. **A switched-off type is closed everywhere.** Its menu item is hidden. Its list, create and edit addresses answer 404. A Livewire update to an already open form of that type answers 404 too, and `getUrl()` still builds the address. Pinned in Task 2.
5. **Tree trash in a site resource.** A parent with two children goes to the trash, and the children go with it. Restoring a child whose parent is trashed restores the parent first. The confirmation counts the descendants. The same holds for a content type. Pinned in Task 3.

---

### Task 1: Storage and engine seams

Subagent: Opus. Reviewer: Opus.

**Files:**
- Create:
  - `database/migrations/2026_12_13_000001_entries_on_resource_contract.php`
  - `src/Resources/ResourceKind.php`
  - `src/Resources/RecordAddress.php` (interface)
  - `src/Resources/Concerns/HasAuthor.php`, `src/Resources/Concerns/HasTemplate.php`
- Modify:
  - `src/Resources/Concerns/Translatable.php`
  - `src/Models/Entry.php`, `src/Models/EntryGroup.php`
  - `src/Resources/ResourceForm.php` (JSON fields)
  - `src/Resources/Resource.php` (`kind()`, `targets()`, `isAvailable()`, `treeRelation()`, `addressWriter()`)
  - `src/Resources/Resources.php` (kind)
  - `src/Actions/Resources/{SaveRecord,LinkTranslation,UnlinkTranslation,RestoreRecord}.php`
  - `src/Support/Resources/{ResourceTranslations,ResourcePaths,ResourceSource,PublicResourceRecords}.php`
  - `src/Resources/Translations.php`
  - `src/Livewire/Admin/ResourceFormPage.php` (group column only)
  - `src/Forms/Components/Relationships/BelongsToSelect.php`
  - `src/Providers/ResourcesServiceProvider.php`
  - `src/Blocks/MenuResolver.php` (only where it names `translation_group` for resources)
  - `src/Support/Content/EntryPaths.php` (implements `RecordAddress`)
  - A `Blueprint` macro registration next to the existing `translatable()` / `publishable()` macros
- Test:
  - `tests/Feature/Database/EntriesOnResourceContractTest.php`
  - `tests/Feature/Resources/TranslationGroupSeamTest.php`
  - `tests/Feature/Resources/JsonColumnFieldsTest.php`
  - `tests/Feature/Resources/ResourceKindTest.php`
  - The existing `tests/Feature/Resources/*` and `tests/Feature/Content/*` stay green.

**Interfaces (produces):**
- `Translatable` gets these instance methods:
  - `translationGroupColumn(): string`, default `'translation_group'`;
  - `newTranslationGroup(): string|int`, default `(string) Str::ulid()`;
  - `touchTranslationGroup(string|int $group): void`, a no-op by default.

  `bootTranslatable()`, `groupRecords()` and every engine caller that names `translation_group` today use `$model->translationGroupColumn()`. That covers the files listed above and every `grep -rn translation_group src` hit outside migrations and `Blueprint` macros.
- `Entry` uses `Translatable`, `Publishable` (if its columns fit; if not, keep `EntryState` and note it), `Searchable`, `SoftDeletes` and `HasAuthor`. It overrides:
  - `translationGroupColumn()` → `'entry_group_id'`;
  - `newTranslationGroup()`: inserts `EntryGroup::create(['type' => $this->type])` and returns its id;
  - `touchTranslationGroup()`: `EntryGroup::whereKey($group)->touch()`.

  It removes its own `scopeInLocale()`, `translations()` and `groupEntries()` in favour of the trait's methods, and renames callers of `groupEntries` to `groupRecords`. It casts `shared` to `array`. `fieldValue()`, `displayFields()`, `blankFor()` and `copyFor()` read `$this->shared`. `group()` (BelongsTo `EntryGroup`) stays.
- `LinkTranslation` and `UnlinkTranslation` call `touchTranslationGroup()` on every group they change. `UnlinkTranslation` gives the unlinked record `newTranslationGroup()`. When the old group has no records left (live or trashed) and the model is `Entry`, it deletes the old anchor row. The rule lives in `Entry::touchTranslationGroup()`: delete the row when no entry points at it, else touch it.
- `HasAuthor` adds `author(): BelongsTo` to `Hata::userModel()` by `author_id`. `Blueprint::authored()` adds a nullable `author_id` FK, null on delete. `HasTemplate` uses the `template` string column. `Blueprint::templated()` adds `template` as a nullable string(100).
- JSON-column fields:
  - A field named `column.key` reads the value with `data_get($record->column, 'key')` in `ResourceForm::modelValue()`.
  - `dehydrate()` returns `['column' => array_replace($record?->column ?? [], [...declared keys])]`, so keys the form does not declare are kept.
  - Rules and errors are keyed `data.column.key`.
  - `ResourceForm::storageColumn(Field $field): string` returns the part before the first dot (the whole name when there is no dot).
  - The shared-values sync, change detection, `takesShared` and `LinkTranslation`'s copy work on `storageColumn()`. A column that holds a shared field is synced whole.
  - Media usages and `searchTexts()` follow the declared dotted fields.
- `enum ResourceKind: string { case Site = 'site'; case Core = 'core'; case Content = 'content'; }`.
  - `Resource::kind(): ResourceKind` replaces `static::$core` and `isCore()`. Every caller of `isCore()` switches to `kind() === ResourceKind::Core`.
  - `routeName()` and `getUrl()` are one `match` on `kind()`. `Content` gives `admin.content.<page>` with `['resource' => key(), ...]`.
  - `Resources::register()` accepts content types. `Resources::pattern()` lists `Site` only.
- `Resource::targets(): list<string>`: `[target(), 'resources.*']` by default. `target()` stays.
- `Resource::isAvailable(): bool`: `true`.
- `Resource::treeRelation(): ?string`: the `nestedIn()` relation of `publicAddress()`, else `null`.
- `interface RecordAddress` declares:
  - `lockForSave(Resource $resource, Model $record, bool $withGroup = false): void`
  - `saving(Resource $resource, Model $record): void` (slug checks and path build)
  - `saved(Resource $resource, Model $record): void`
  - `prefix(Resource $resource, Model $record, string $locale): ?string` (the Address card's prefix)

  `ResourcePaths` and `EntryPaths` implement it. Their existing public methods stay, and the interface methods delegate to them. `Resource::addressWriter(): ?RecordAddress` returns `ResourcePaths` when `publicAddress()` is set, else `null`. `SaveRecord` and the Address card call only `addressWriter()`.

- [ ] **Step 1: Write the failing tests**
  - `EntriesOnResourceContractTest` is Review Focus 1.
    - Seed rows with raw inserts before running the migration's `up()` (call the migration class directly: rolled back to the previous state first via `down()`, then `up()`).
    - Assert `entries.shared`, the media usage moved to `usable_type = 'entry'`, no `entry_groups.shared` column, and that `down()` brings the column back with the values.
  - `TranslationGroupSeamTest`:
    - For `Entry`, a new entry gets a fresh `entry_groups` row and `entry_group_id`; `groupRecords()` returns the group.
    - Review Focus 2, through `app(UnlinkTranslation::class)` and `app(LinkTranslation::class)` (the resource actions) with the pages type as the `Resource`. That type is a resource only after Task 2, so here use a workbench `Resource` over `Entry` declared in the test file.
    - A workbench site resource still gets ULID groups.
  - `JsonColumnFieldsTest` uses a workbench resource with a `specs` JSON column and `TextInput::make('specs.color')`:
    - the form shows the stored value;
    - saving keeps an undeclared key `specs.legacy`;
    - a validation error is keyed `data.specs.color`;
    - a `shared()` dotted field syncs the whole column to the group's other record;
    - Review Focus 3 at engine level.
  - `ResourceKindTest`:
    - `UserResource` is `Core` and keeps `admin.users.*`;
    - a site resource is `Site`;
    - `Resources::pattern()` leaves out a resource of kind `Content` (a workbench subclass returning `Content`);
    - `targets()` defaults to `['resources.<key>', 'resources.*']`.

- [ ] **Step 2: Run them to make sure they fail**
  Run: `vendor/bin/pest tests/Feature/Database/EntriesOnResourceContractTest.php tests/Feature/Resources/TranslationGroupSeamTest.php tests/Feature/Resources/JsonColumnFieldsTest.php tests/Feature/Resources/ResourceKindTest.php`
  Expected: FAIL (missing column, methods and enum).

- [ ] **Step 3: Implement the migration, the seams and the interfaces above**
  - The migration moves values in chunks of 500 groups, using one `UPDATE entries SET shared = ? WHERE entry_group_id = ?` per group.
  - Old content code that reads `$entry->group->shared` (`EntryWriter`, `CreateEntry`, `UpdateEntry`, `LinkTranslations`, `UnlinkTranslation` (content's), `DeleteEntry`, `HasBlockPlacement`) is switched to `entries.shared`. That keeps the old pages working until Task 2 removes them.

- [ ] **Step 4: Run the tests**
  Run: `vendor/bin/pest tests/Feature/Database tests/Feature/Resources tests/Feature/Content tests/Feature/Admin/Content tests/Feature/Blocks tests/Feature/Seo`
  Expected: PASS.

- [ ] **Step 5: Static checks, the spec, and commit**
  - Run pint and phpstan on the touched paths.
  - In `docs/specs/resources.md`, add: the group column seam, JSON-column fields, kinds, `targets()`, `isAvailable()`, `treeRelation()`, `addressWriter()`, `HasAuthor`, `HasTemplate`.
  - In `docs/specs/content.md`, document storage as `entries.shared`.
  ```bash
  git commit -m "Resources: group column seam, JSON-column fields, resource kinds; entries.shared"
  ```

---

### Task 2: `ContentType extends Resource`, routes and the form

Subagent: Opus. Reviewer: Opus.

**Files:**
- Modify:
  - `src/Content/ContentType.php`, `src/Content/BlockType.php`, `src/Content/Types/*`
  - `src/Support/Content/ContentTypes.php` (`register()` also calls `Resources::register($type)`)
  - `routes/admin.php` (lines 39–42)
  - `src/Livewire/Admin/ResourceFormPage.php`
  - `src/Providers/ContentServiceProvider.php` (menu)
  - `src/Support/Admin/AdminMenuItem.php`
  - `src/Support/Content/{EntryPage,EntryTranslationSlots,EntryAuthors}.php`
  - `src/Livewire/Admin/BlockPositionsPage.php` (links via `getUrl()`)
  - `resources/views/livewire/admin/widgets/recent-changes.blade.php`, `resources/views/partials/admin/blocks/create.blade.php`
  - The translation picker `resources/views/livewire/translation-picker*`
  - `src/Livewire/Admin/Concerns/HasBlockPlacement.php` (becomes a form card class)
- Create:
  - `src/Forms/Components/Terms.php`
  - `src/Content/Cards/BlockPlacementCard.php`
  - `src/Content/Cards/HomePageCard.php`
- Delete:
  - `src/Livewire/Admin/EntryFormPage.php`, `src/Livewire/Admin/EntryEditPage.php`
  - `src/Actions/Content/{CreateEntry,UpdateEntry,EntryWriter,LinkTranslations,UnlinkTranslation}.php`
  - `resources/views/livewire/admin/content/{create,edit}.blade.php`, `resources/views/partials/admin/content/entry-form*`
  - Their tests, moved onto the resource form.
- Test:
  - `tests/Feature/Admin/Content/ContentFormTest.php`
  - `tests/Feature/Admin/Content/ContentFormQueriesTest.php`
  - `tests/Feature/Admin/Content/LanguageMoveTest.php`
  - Updated: `ContentTypeSwitchTest`, `EntryTranslationsTest`, `EntryFormCardsTest`, `RichTextSourceTest`, `RichTextToolbarTest`, `tests/Feature/Admin/Blocks/BlockFormTest.php`, `tests/Feature/Content/ContentTypeLabelsTest.php`, `ContentTypePartsTest.php`, `TranslationCreateChoiceTest.php`

**Interfaces:**
- Consumes from Task 1: `kind()`, `targets()`, `isAvailable()`, `treeRelation()`, `addressWriter()`, `RecordAddress`, `storageColumn()`, `HasAuthor`, `HasTemplate`, the Translatable seams.
- Produces:
  - `abstract class ContentType extends Resource`, with `protected static string $model = Entry::class`.
    - Required methods: `key()` overrides the concrete parent method and is not abstract. `ContentTypes::register()` throws `LogicException("The content type [Class] must declare key().")` when the class does not declare it (`(new ReflectionMethod($type, 'key'))->getDeclaringClass()->getName() === Resource::class`). `hierarchical()` and `base()` are abstract.
    - `kind()` → `Content`.
    - `getEloquentQuery()` → `Entry::query()->ofType($this->key())`.
    - `targets()` → `["content.{$key}", 'content.*', '@records'|'@taxonomies'|'@blocks' as `content.@…`]`, the same strings `content` registries use today. `target()` → `"content.{$key}"`.
    - `isAvailable()` → `app(ContentTypes::class)->isActive($this->key())`.
    - `treeRelation()` → `hierarchical() ? 'parent' : null`.
    - `addressWriter()` → `EntryPaths` for a routable type, `null` for a `BlockType`.
    - `template(Model $record): ?string`.
    - `navigationIcon()`, `modelLabel()` and `pluralModelLabel()` read today's translation lines.
    - `form(): array` gives the common parts per `supports()`:
      - main column: title, address, body (`RichEditor::make('body')` configured by `bodyEditor()` and `bodyButtons()`), excerpt, then the mapped `fields()`;
      - side column: publication (status, date, Author when `HasAuthor`), image, parent, Template, a `Terms::make($taxonomy)` for each taxonomy, SEO.

      `fields()` names are mapped to `shared.<name>` for `shared()` fields and to `fields.<name>` otherwise. A shared field in `fields` or a local one in `shared` is refused at `register()`.
    - `table(): array`: the content columns. Task 3 fills them; here, title only.
  - `Terms::make(ContentType|string $taxonomy)`, a `Field`:
    - it keeps term ids;
    - a typed name creates a term inside `SaveRecord`'s transaction, through `alsoSave`;
    - it works in `FormPlace::Resource` only; the Forms spec gets a row for it.
  - Form cards are registered by `ContentServiceProvider` through `Hata::formCards()`:
    - `BlockPlacementCard` on `content.@blocks`, which saves through `SaveBlockPlacement` inside the transaction;
    - `HomePageCard` on `content.pages`: the badge, plus `deletionDenial()` of `PagesType` while the page is chosen.
  - `ResourceFormPage` gains three things:
    - When `kind() === Content`, a 404 unless `isAvailable()`, both in `mount()` and on every Livewire update (one guard in the `resource()` resolver).
    - Moving a record to another language: a language select on a saved record of a `Translatable` resource lists the languages its group lacks. Saving moves the record, maps the parent to its translation, makes the slug unique, and is refused while records are filed under it in its language. The rules are decision 63's.
    - A trashed record opens read-only, as it does today.
  - Routes, with `$contentTypes = app(ContentTypes::class)->pattern()`:
    ```php
    Route::livewire('content/{resource}', 'hata::admin.resources.index')->where('resource', $contentTypes)->name('content.index');
    Route::livewire('content/{resource}/create', 'hata::admin.resources.create')->where('resource', $contentTypes)->name('content.create');
    Route::livewire('content/{resource}/{record}/edit', 'hata::admin.resources.edit')->where('resource', $contentTypes)->whereNumber('record')->withTrashed()->name('content.edit');
    ```
    A block type's index route keeps redirecting to the Blocks page.

- [ ] **Step 1: Record the query baseline, before any change**
  - Add `ContentFormQueriesTest`. It opens `/admin/content/pages/{id}/edit` for a page with two translations, a parent, two terms and an author, counts queries with `DB::listen`, and asserts `<= N`.
  - Run it on the current code, write the number it measures into the test as `N`, and commit it alone:
  ```bash
  git commit -m "Tests: query baseline of the entry edit form"
  ```

- [ ] **Step 2: Write the failing tests**
  - `ContentFormTest`:
    - `/admin/content/posts/create` renders `ResourceFormPage`. Saving creates an `Entry` of type `posts` with `fields.subtitle` and `shared.gallery`, terms, author and template, through `SaveRecord`.
    - `route('admin.content.edit', ['resource' => 'pages', 'record' => $id])` equals `PagesType::getUrl('edit', ['record' => $id])`.
    - A form card registered on `content.*` shows, and one on `resources.*` does not.
    - The language card offers Choose, Create and Copy.
    - A trashed entry is read-only.
    - The placement card saves a placement for a block type.
    - The chosen home page cannot be trashed, and its denial message is shown.
    - Review Focus 3 through the content form.
  - `ContentTypeSwitchTest` is extended with Review Focus 4.
  - `LanguageMoveTest` covers a move to a free language, refusal to a taken one, refusal with children in its language, and the parent mapped.
  - The `ContentTypeLabelsTest` assertions move to `modelLabel()`, `pluralModelLabel()` and `navigationIcon()`. Registering a class without `key()` throws.

- [ ] **Step 3: Run them to make sure they fail**
  Run: `vendor/bin/pest tests/Feature/Admin/Content tests/Feature/Content/ContentTypeLabelsTest.php tests/Feature/Admin/Blocks/BlockFormTest.php`
  Expected: FAIL.

- [ ] **Step 4: Implement the class, routes, form, cards and language move; delete the files listed**
  - Today's side-column card order is kept.
  - `EntryAuthors`' rule for who may be an author becomes the Author select's options in `HasAuthor`'s form part.

- [ ] **Step 5: Run the tests**
  Run: `vendor/bin/pest tests/Feature/Admin tests/Feature/Content tests/Feature/Resources tests/Feature/Blocks tests/Feature/Forms`
  Expected: PASS, and `ContentFormQueriesTest` holds at or under `N`.

- [ ] **Step 6: Static checks, the specs, and commit**
  - Run pint and phpstan.
  - `content.md`: the Content types table gets the renamed methods, and the form is the resource form.
  - `resources.md`: the third kind, the language move, availability.
  - `blocks.md`: a block type's form is the resource form.
  - `forms.md`: `Terms`.
  - `admin-extensions.md`: targets per kind.
  ```bash
  git commit -m "Content: content types are resources; the entry form is the resource form"
  ```

---

### Task 3: The list, the trash and the remaining actions

Subagent: Opus. Reviewer: Opus.

**Files:**
- Modify:
  - `src/Livewire/Admin/ResourceListPage.php`
  - `src/Livewire/Admin/Concerns/{WithRecordTable,HasListExtensions}.php`
  - `src/Actions/Resources/{DeleteRecord,RestoreRecord,ForceDeleteRecord,EmptyRecordTrash,PruneRecordTrash,SetRecordStatus}.php`
  - `src/Support/Resources/RecordTrash.php`
  - `src/Content/ContentType.php` (`table()`, `filters()`)
  - `src/Providers/ContentServiceProvider.php` (column and filter registrations on `content.@taxonomies`)
  - The `hata:resources-prune-trash` command
  - Docblock marks on: `src/Livewire/Admin/Concerns/ListsEntries.php`, `src/Actions/Content/{TrashEntry,RestoreEntry,DeleteEntry,EmptyEntryTrash,BulkEntries,SetEntryStatus}.php`, `resources/views/partials/admin/content/{list-table,list-tabs,list-dialogs}.blade.php`
- Create: `src/Support/Resources/RecordTree.php`, which takes over `EntryListQuery`'s tree sort, depth and descendants count for any `treeRelation()`
- Delete:
  - `src/Livewire/Admin/EntryListPage.php`
  - `src/Support/Content/EntryListQuery.php`
  - `resources/views/livewire/admin/content/index.blade.php`
  - Their tests, after moving their cases
- Test:
  - `tests/Feature/Admin/Content/ContentListTest.php`
  - `tests/Feature/Resources/TreeListTest.php`
  - `tests/Feature/Resources/TreeTrashTest.php`
  - Updated: `tests/Feature/Resources/{ResourceListTest,TranslationListTest,TrashTest}.php`, `tests/Feature/Admin/Lists/{ContentColumnsTest,ListFiltersTest,BulkActionsTest,RowActionsTest}.php`

**Interfaces:**
- Consumes `treeRelation()`, `targets()` and `isAvailable()` from Task 1, and `ContentType` from Task 2.
- Produces:
  - `RecordTree::for(Resource $resource)` provides:
    - `sort(Builder $query): Builder`: depth-first order with one query and no per-row queries, done the way `EntryListQuery::sort('tree')` does it today;
    - `depths(Collection $records): array<int|string, int>`;
    - `descendantKeys(Model $record): list<int|string>`.
  - `ResourceListPage`:
    - A "Tree order" sort button appears when `treeRelation()` is set. It is the default order on "All" with no search, and indents rows by depth.
    - For a `Translatable` resource the list opens on "All languages" until a language is chosen. The session key is `"{$resource->target()}.locale"`.
    - It answers 404 when `! isAvailable()`.
    - The tabs (`all`, `published`, `drafts`, `scheduled`, `trash`) and their counts come from one query, which `Publishable` resources already get.
  - `DeleteRecord`, `RestoreRecord` and `ForceDeleteRecord`, when `treeRelation()` is set:
    - trashing takes the subtree (`descendantKeys`);
    - restoring brings trashed ancestors back first;
    - the confirmation text counts descendants (new keys `hata::resources.trash.with_descendants` in `en` and `uk`, with plural forms).
  - Content columns are declared in `ContentType::table()`: title with depth indent, language chips, status, author, updated. Terms columns and filters are registered on `content.@taxonomies` as today.
  - `PruneRecordTrash::handle()` and `hata:resources-prune-trash` skip resources of kind `Content`. `PruneEntryTrash` and `hata:content-prune` stay the entries' only prune.

- [ ] **Step 1: Write the failing tests**
  - `ContentListTest`:
    - `/admin/content/pages` renders `ResourceListPage` in tree order with indentation, opens on "All languages", and remembers a chosen language in the session.
    - The tabs and counts are right.
    - Search, bulk publish and unpublish, trash and restore, and empty trash all go through the resource actions.
    - A row action registered on `content.*` shows.
    - The term filter of `posts` narrows the rows.
    - Opening a block type's list address redirects to the Blocks page.
    - `AssertsListQueries`: the same count for 1 and 20 pages with translations, terms and authors, and `<=` today's content list count. Measure today's count first and write it into the test in this task's first commit, as Task 2 Step 1 does.
  - `TreeListTest` uses a workbench site resource with `publicAddress()->nestedIn('parent')`: tree order, depth, and the same query count for 1 and 20 rows.
  - `TreeTrashTest` is Review Focus 5, for the workbench resource and for `pages`.
  - The `TranslationListTest` expectation for the default language changes to "All languages".

- [ ] **Step 2: Run them to make sure they fail**
  Run: `vendor/bin/pest tests/Feature/Admin/Content/ContentListTest.php tests/Feature/Resources/TreeListTest.php tests/Feature/Resources/TreeTrashTest.php`
  Expected: FAIL.

- [ ] **Step 3: Implement `RecordTree`, the list rules, the tree trash and the content table; delete the files listed; mark the Blocks-only code**

- [ ] **Step 4: Run the tests**
  Run: `vendor/bin/pest tests/Feature/Admin tests/Feature/Resources tests/Feature/Content tests/Feature/Blocks tests/Feature/Console`
  Expected: PASS.

- [ ] **Step 5: Static checks, the specs, and commit**
  - Run pint and phpstan.
  - `resources.md`: the tree list, the tree trash (**a change for existing tree resources**), "All languages" as the default (**a change**), the prune skip.
  - `content.md`: the Admin section shrinks to what is content's own and points at resources.md.
  ```bash
  git commit -m "Content: the content list is the resource list; tree order and tree trash for every tree resource"
  ```

---

### Task 4: Docs, decision, generator and demo

Inline (me), no subagent.

**Files:**
- `docs/decisions.md`: decision 108, "Content types are resources over `entries`". It marks the parts of 57, 58, 63–67 and 84 that it supersedes, with dates.
- `CLAUDE.md`: the index line `108. Content types are resources over entries`, plus the decision 57/58 lines if their names change.
- `docs/specs/{content,resources,admin-extensions,blocks,languages,package}.md`: a final pass for consistency.
- `docs/theme-guide.md`, `stubs/` (the `hata:content-type` stub), `src/Support/Content/ContentTypeGenerator.php`: the renamed methods.
- `tests/Feature/Content/MakeContentTypeTest.php`
- The demo: `app/Hata/ContentTypes/{PostsType,AdvantagesType}.php` get the renamed methods. Fix the demo commands if they use removed classes.

- [ ] **Step 1:** Update the stub and the generator. Run `vendor/bin/pest tests/Feature/Content/MakeContentTypeTest.php`. Expected: PASS.
- [ ] **Step 2:** Write the docs and the decision, and run `vendor/bin/pest tests/Unit` (the translation parity and docs tests). Expected: PASS. Commit:
  ```bash
  git commit -m "Docs: decision 108, content types are resources; generator and theme guide on the renamed methods"
  ```
- [ ] **Step 3:** Demo:
  - Update the types, then run `php artisan migrate` in the demo (the demo-free-hand memory allows it).
  - Open `/admin/content/pages`, a post edit page and the Blocks page, and confirm each answers 200.
  - Commit in the demo repository.
- [ ] **Step 4:** Run `composer test`, then the MySQL and PostgreSQL suites in parallel. Expected: all green.
- [ ] **Step 5:** Final review by Fable on the whole branch. Then the owner checks it in the browser. The tag's release notes name the two behaviour changes for existing resources (tree trash, "All languages") and the renamed `ContentType` methods.
