# Resource Translations, Publishing and Trash Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let a site's resource model have translations (a row per language, linked by a group on the model's own table), publishing (draft, scheduled, published) and a trash, each switched on by a schema macro plus a model trait, with admin screens that work like the content list and form; give content and resources the same "Empty form / Copy" choice for a new translation; switch the demo catalogue onto all three.

**Architecture:** Three traits in `Hata\Resources\Concerns` (`Translatable`, `Publishable`) plus Laravel's `SoftDeletes`; the resource reads them once per resource (`Resource::isTranslatable()`, `publishes()`, `trashes()`). Saving stays in `SaveRecord` (locale, group, shared values to siblings); linking, status and trash are small actions in `Hata\Actions\Resources`. The translation UI pieces (chips, the language card's rows) become neutral partials fed with `TranslationSlot` rows that the content and resource pages each build, so both draw the same markup. The list's tabs become a shared partial fed with a tab list and counts.

**Tech Stack:** PHP 8.4, Laravel 13, Livewire 4 (SFC), Flux 2.21 free, Alpine, Tailwind 4 via vite-plus, Pest 5 on Testbench, Larastan level 7.

**Spec:** docs/superpowers/specs/2026-12-10-resource-translations-design.md

## Global Constraints

- Work on branch `resource-translations` from `main` (`main` holds the design commits; nothing pushed).
- Storage (owner's choice): `$table->translatable()` adds `locale` string(12) not null and `translation_group` ULID not null, unique (`translation_group`, `locale`), index (`locale`). `$table->publishable()` adds `status` string(16) default `draft` and nullable `dateTime('published_at')`, index (`status`, `published_at`). Trash is Laravel's `softDeletes()`.
- A new translation: "Empty form" (the default; a grey chip opens it) fills only the language, the shared fields from the group, and a relationship `Select` to a `Translatable` model with the related record's translation in that language (else empty). "Copy from <language>" (`&copy=1`) also fills every per-language value, media, gallery and relationship rows without ids; `unique()` fields stay empty in both. Content gets the same two choices.
- Relations stay inside a language: options, `exists`, search and `unique()` of a `Translatable` record are limited to its language by Hata itself (not through `scopeFor()`); a relationship value is never synced across a group; a non-translatable model's select to a `Translatable` one lists every language with the code after the label.
- `unique()` on a `Translatable` resource: within the language, trashed rows counted.
- A record whose stored related record is trashed keeps that value and saves; only a changed value must be a live record.
- Shared values: written to every row of the group (trashed included) in the save's transaction; not by a user without `<key>.edit` (their translation takes the group's values on its own row only). Group reads (chips, card, picker) go through `Resource::getEloquentQuery()`.
- No language move for a saved record in this release.
- Permissions: no new ones. `edit`: publish, unpublish, link, unlink, restore. `delete`: trash, delete for good, empty trash. Create a translation: `create`.
- With one content language: no card, chips, language filter or `locale` in addresses; records still get the default language.
- Switched-off languages as content (decision 69): records stay listed and editable, chips dimmed; new records and translations only in active languages.
- Trash days: `hata.content.trash_days` for both. Prune: `hata:resources-prune-trash`, `daily()`, plus the list prunes its resource at most once an hour (`Cache::add('resources.prune_trash.<key>', …)`).
- No query per row; a resource without the traits runs exactly the queries it runs today (`AssertsListQueries` and the existing query-count tests stay green unchanged).
- Names (Filament's where they exist, decision 94): row/bulk action keys `publish`, `unpublish`, `restore`, `force-delete`; column keys `translations`, `status`, `removal`; filter key `locale`.
- Translations: every new key in `resources/lang/en` and `resources/lang/uk` in the same commit; `TranslationParityTest` green.
- Specs updated in the same commit as the code they describe (`resources.md`, `content.md`, `forms.md`, `admin-extensions.md`, `languages.md`, `package.md`); decision 99 in `docs/decisions.md` and CLAUDE.md's index in Task 8.
- UI tasks (3, 4, 5, 6): implement → `npm run build` → commit `dist/` with the change → `cd /Users/vitalii/Herd/hata-demo && php artisan vendor:publish --tag=hata-assets --force` → tests → commit → end the report with a "What to click" list. Every screen polished in light and dark and on a phone (the owner shows the admin to clients).
- Tests: each task runs its own folders only; the full `composer test` (and MySQL, PostgreSQL) once, in Task 8.
- The demo (`/Users/vitalii/Herd/hata-demo`) is a separate repository with its own commits; nothing from it enters Hata.
- No compatibility shims (no real site yet).
- Commits end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Do not push.

## Review Focus

1. A forged request: `locale` not a site language or not active for a new record, `from` of another resource or out of `getEloquentQuery()`, a related id of another language, linking a record of another resource, a language the group holds (trashed counted) — each is a 404 or a field/danger error with nothing stored (Tasks 2 and 4 tests).
2. Shared values: a save by an editor reaches every sibling (trashed too) in one transaction; a creator-only translation does not change the siblings; a failing save leaves the siblings unchanged (Task 2).
3. Concurrency: two "Create translation" saves for the same language — the unique index refuses the second, shown as a field error, not a 500 (Task 2 test with a pre-inserted row).
4. Resources without traits: list and form query counts unchanged (Tasks 2, 5, 6 rerun the existing count tests).
5. Trash edges: a trashed record's page is read-only; a row action from the Trash tab loads through `onlyTrashed()`; force delete refused by a foreign key gives the "in use" toast; restore when the group's language has since been taken by a live record is refused with a message (Task 6).

---

### Task 1: Macros, traits and registration

**Files:**
- Create: `src/Resources/Concerns/Translatable.php`, `src/Resources/Concerns/Publishable.php`, `workbench/database/migrations/2026_12_10_000001_create_fixture_translation_tables.php`, fixtures `tests/fixtures/Resources/{Product,ProductCategory,ProductSpec,Inquiry,Note}.php` and `{ProductResource,ProductCategoryResource,InquiryResource,NoteResource}.php`
- Modify: `src/Providers/ResourcesServiceProvider.php` (macros), `src/Resources/Resources.php` (drop the `SoftDeletes` refusal; new refusals), `src/Resources/Resource.php` (capability methods), `src/Exceptions/ResourceRegistrationException.php`, `src/Forms/Components/Field.php` (`problemIn`: `shared()` allowed in a resource), docs `resources.md` (Registering, a new "Translations, publishing and trash" section's schema part), `forms.md` (`shared()`)
- Test: `tests/Feature/Resources/CapabilitiesTest.php`

**Interfaces:**
- Produces:
  - `Blueprint::translatable(): void`, `Blueprint::publishable(): void`; `Hata\Resources\Translations::fill(string $table, ?string $locale = null): void` (gives every row with an empty `translation_group` a new ULID and the language — default the site's default content language — 500 per chunk; for a migration that adds the columns to a table with rows: the site adds them nullable with `$table->translatable(nullable: true)`, calls `fill()`, then makes them not null in a second step; `translatable(bool $nullable = false)`).
  - `trait Translatable`: `bootTranslatable()` (on `creating`: empty `translation_group` → `Str::ulid()`, empty `locale` → `ContentLocales::defaultCode()`), `scopeInLocale(Builder, string)`, `groupRecords(): HasMany` (same table, `translation_group` = `translation_group`, this record included, trashed excluded), `translations(): Collection` (from loaded `groupRecords` when loaded, without this record), `translationIn(string $locale): ?static`.
  - `trait Publishable`: casts `status` → `Hata\Enums\EntryStatus`, `published_at` → `datetime`; `state(): EntryState`; `scopeInState(Builder, EntryState)`, `scopePublic(Builder)`, `isPublic(): bool`. One SQL definition of the states shared with `Entry::inState()` (extract `Hata\Support\Content\PublicationStates::apply(Builder $query, EntryState $state, string $qualifier)` and use it in both).
  - `Resource::isTranslatable(): bool`, `publishes(): bool`, `trashes(): bool` (from the model's traits, memoized per resource instance).
  - Refusals (`ResourceRegistrationException`): `shared()` on a resource whose model is not `Translatable` ("…add the Translatable trait and `$table->translatable()`, or remove shared()"); `shared()` on a relationship `Select` whose related model is `Translatable`; `shared()` on a `Repeater` (rows belong to each translation).
- [ ] **Step 1: Failing tests** in `CapabilitiesTest.php`: `it adds the translation columns and index` (Schema has `locale`, `translation_group`; inserting two rows with the same group and locale throws `UniqueConstraintViolationException`); `it adds the publishing columns`; `it fills a group and the default language on create`; `it lists a record's translations without a query per record` (eager `groupRecords` on 3 records, `DB::getQueryLog()` count); `it derives the state of a published record` (draft, published with a past date, with a future date → `Scheduled`, published with no date → `Draft`); `it scopes public records`; `it registers a model with soft deletes`; `it refuses shared on a model without translations`; `it refuses a shared relationship to a translatable model`; `it refuses a shared repeater`; `it backfills an existing table` (`Translations::fill('notes_backfill')` gives each row its own ULID and `en`).
- [ ] **Step 2:** Run `vendor/bin/pest tests/Feature/Resources/CapabilitiesTest.php` — FAIL.
- [ ] **Step 3:** Implement the macros, traits, `Translations::fill()`, capability methods and refusals; fixtures: `Product` (all three traits + `Searchable`; `name`, `slug` unique per (`locale`,`slug`), `code` shared, `category_id` → `ProductCategory`, `photo_id`, `summary`, specs), `ProductCategory` (`Translatable` only; `name`, `parent_id`, `position` shared), `ProductSpec` (rows), `Inquiry` (none; `product_id` → `Product`), `Note` (`SoftDeletes` only). The resources are not added to the default config; tests register them.
- [ ] **Step 4:** Run the test file and `tests/Feature/Resources` — PASS (the existing `SoftDeletes` refusal test is removed with the refusal).
- [ ] **Step 5:** Commit "Resources: translatable and publishable columns, their traits, and soft deletes allowed".

### Task 2: Saving translations: language, shared values, relations, linking

**Files:**
- Create: `src/Actions/Resources/LinkTranslation.php`, `src/Actions/Resources/UnlinkTranslation.php`, `src/Resources/NewTranslation.php`
- Modify: `src/Actions/Resources/SaveRecord.php`, `src/Resources/ResourceForm.php` (unique per language, exists rules), `src/Forms/Components/Relationships/BelongsToSelect.php` (language limit, trashed stored value, labels with codes), `src/Actions/Settings/RemoveContentLocale.php`, `src/Exceptions/ContentLocaleException.php`, `resources/lang/{en,uk}/resources.php`, `settings.php` as needed; docs `resources.md`, `languages.md`
- Test: `tests/Feature/Resources/TranslationSaveTest.php`, `tests/Feature/Resources/LinkTranslationTest.php`, `tests/Feature/Settings/RemoveContentLocaleTest.php` (add cases)

**Interfaces:**
- Consumes: Task 1's traits and capability methods.
- Produces:
  - `final readonly class Hata\Resources\NewTranslation { public function __construct(public string $locale, public ?Model $source = null) }` — the language of a new record and, for a translation, the record whose group it joins.
  - `SaveRecord::handle(HataUser $actor, Resource $resource, ?Model $record, array $data, ?Closure $alsoSave = null, array $children = [], ?NewTranslation $translation = null): Model`. For a new record of a translatable resource: `locale` from `$translation` (refused with a `locale` field error when it is not an active site language), `translation_group` from `$translation->source` (which must be a record of the resource inside `getEloquentQuery()`, else `AuthorizationException`) else new; a group that already holds the language (trashed counted, or the unique index refusing at insert) is a `locale` field error `hata::resources.translations.taken`. Shared fields: with `edit`, written to every row of the group (`withTrashed()`, one `UPDATE`) and their media usages synced per row; without `edit`, the new row takes the group's current shared values (read from the source) and the posted ones are ignored.
  - `BelongsToSelect` context: the record passed to options, rules and search may be an unsaved model with `locale` set (the form page builds it for a new record: `$resource->newModel()->setAttribute('locale', $locale)`); `exists` accepts the record's stored key even when that related row is trashed; options never list trashed rows; labels of a translatable related model chosen from a non-translatable record are `"<title> (<CODE>)"`.
  - `LinkTranslation::handle(HataUser $actor, Resource $resource, Model $record, Model $other): void` (needs `edit` on both; refuses another resource's record, a trashed one, one already in the record's group, a language the group holds → `ProtectedActionException` `hata::resources.translations.cannot_link` / `.taken`; rows locked in id order; `$other` alone joins and takes the group's shared values; `updated_at` untouched). `UnlinkTranslation::handle(HataUser $actor, Resource $resource, Model $record): void` (needs `edit`; refuses a trashed record and one alone in its group, `hata::resources.translations.alone`; new ULID).
  - `Resource::sharedDifferences(Model $record, Model $other): array<string, array{from: mixed, to: mixed}>` (the shared fields whose value `$other` would change on linking, by label) — for the link dialog.
  - `RemoveContentLocale` refuses while any registered `Translatable` resource has a record (trashed counted) in the language: `ContentLocaleException::resourceHasRecords(string $label, int $count)`.
- [ ] **Step 1: Failing tests** `TranslationSaveTest`: `it saves a new record in the default language`; `it saves a translation into the source's group`; `it refuses a language the group already has` (a trashed one too; and a row inserted between validation and insert → field error, not 500); `it refuses an inactive language for a new record`; `it writes shared values to every translation, trashed ones too`; `it keeps the siblings' shared values when a creator saves a translation`; `it rolls the siblings back when the save fails`; `it limits related options and exists to the record's language` (an English product cannot take a Ukrainian category id: field error); `it keeps a stored related record that is in the trash`; `it labels a translatable related record with its language for a model without translations` (`Inquiry`); `it checks unique within the language counting trashed rows`; `it does not sync a relation across the group`; `it runs the same queries for a resource without translations` (the existing count from `ResourceFormCoreTest`). `LinkTranslationTest`: link, the refusals listed above, linking takes shared values, `sharedDifferences()`, unlink, unlink alone refused, `updated_at` unchanged. `RemoveContentLocaleTest`: `it refuses to remove a language a translatable resource still uses`.
- [ ] **Step 2:** Run the three files — FAIL.
- [ ] **Step 3:** Implement as the Interfaces say.
- [ ] **Step 4:** Run the three files, `tests/Feature/Resources` and `tests/Feature/Settings` — PASS.
- [ ] **Step 5:** Commit "Resources: save a translation into its group, share values across it, keep relations in its language, link and unlink".

### Task 3: Shared translation markup, and "Empty form / Copy" for content

**Files:**
- Create: `src/Support/Admin/Translations/TranslationSlot.php`, `resources/views/partials/admin/translations/chips.blade.php`, `resources/views/partials/admin/translations/rows.blade.php`
- Modify: `resources/views/partials/admin/content/translation-chips.blade.php` and `translations-list.blade.php` (become thin callers or are removed in favour of the new partials), the content list and form pages that build them, `resources/views/livewire/admin/content/create.blade.php` (`copy` query), `src/Models/Entry.php` (`blankFor(string $locale): array`), `resources/lang/{en,uk}/content.php` (`translations.create_empty`, `translations.create_copy`); docs `content.md` (Translations list and chips; the create page's `copy`)
- Test: `tests/Feature/Content/TranslationCreateChoiceTest.php`; existing `tests/Feature/Content` translation tests stay green unchanged except data-test names the step below renames

**Interfaces:**
- Produces:
  - `final readonly class TranslationSlot { public function __construct(public Language $language, public string $state /* this|published|draft|scheduled|trashed|missing */, public bool $active, public ?string $title = null, public ?string $editUrl = null, public ?string $createUrl = null, public ?string $copyUrl = null, public bool $canChoose = false, public bool $canUnlink = false) }`.
  - `partials.admin.translations.chips` receives `$slots` (`list<TranslationSlot>`); `partials.admin.translations.rows` receives `$slots` and emits the browser events `choose-translation` (`locale`) and calls `unlink()` as the content form does today. "Create" is a small `flux:dropdown` with "Empty form" (`createUrl`) and "Copy from <language>" (`copyUrl`) when both exist, a plain link when only one does. Keep every existing `data-test` attribute; add `translation-create-empty-<code>` and `translation-create-copy-<code>`.
  - Content: `admin.content.create?from=&locale=` opens `Entry::blankFor($locale)` (title, body, excerpt, SEO, image empty; shared fields with the group's values; `parent_id` = the parent's translation; `terms` = their translations; author = actor; template = source's; `draft`); `&copy=1` keeps today's `copyFor()`. A grey chip links to the empty form.
- [ ] **Step 1: Failing tests** `TranslationCreateChoiceTest`: `it opens an empty form for a new translation` (title '', body '', shared field = group value, parent = translated parent); `it opens a copy with copy=1` (title = source's, slug ''); `it offers both choices in the language card` (`assertSeeHtml('data-test="translation-create-empty-uk"')` and `…copy-uk`); `it links a grey chip to the empty form`.
- [ ] **Step 2:** Run — FAIL.
- [ ] **Step 3:** Implement; the content pages build their slots (one helper on the content side, e.g. `EntryTranslationSlots::for(...)`, no extra query).
- [ ] **Step 4:** Run the new file and `tests/Feature/Content` — PASS. `npm run build`, commit `dist/`, republish the demo's assets.
- [ ] **Step 5:** Commit "Translations: one markup for chips and the language card, and a new translation starts empty or as a copy".

### Task 4: The resource form and list: language card, create, choose, chips, language filter

**Files:**
- Create: `resources/views/livewire/resource-translation-picker.blade.php` (or a shared generalization of `translation-picker` if it stays clean), `src/Resources/TranslationState.php`
- Modify: `src/Livewire/Admin/ResourceFormPage.php`, `src/Livewire/Admin/ResourceListPage.php`, `resources/views/partials/admin/resources/form.blade.php`, the resource list view, `src/Providers/ResourcesServiceProvider.php` (column `translations` order 5, filter `locale`), `resources/lang/{en,uk}/resources.php`; docs `resources.md`, `admin-extensions.md`
- Test: `tests/Feature/Resources/TranslationFormTest.php`, `tests/Feature/Resources/TranslationListTest.php`

**Interfaces:**
- Consumes: Tasks 1–3 (`NewTranslation`, `SaveRecord` signature, `LinkTranslation`, `UnlinkTranslation`, `sharedDifferences()`, `TranslationSlot`, the two partials).
- Produces:
  - `TranslationState::for(Resource $resource, Model $source, string $locale, bool $copy): array{data: array<string, mixed>, children: array<string, mixed>}` — the form state of a new translation: shared fields from the source; relationship `Select`s to `Translatable` models mapped to `translationIn($locale)?->getKey()`; with `$copy` every other value and the relationship rows without `id`; `unique()` fields empty.
  - Create page: `?locale=<code>` (an active language, else 404; default: the list's `locale` filter remembered in the session `resources.<key>.locale`, else the default language), `?from=<id>` (a record in `getEloquentQuery()`, else 404; when its group already holds the language, redirect to that record), `?copy=1`. A language select in the card for a new record without `from`. Saving passes `new NewTranslation($locale, $source)`.
  - Edit page: the card's slots (one query: the group through `getEloquentQuery()->withTrashed()`), "Choose" opens the picker (records of the resource in that language, alone in their group, within `getEloquentQuery()`, search through `Searchable` or a `LIKE` on the first `TextInput` field, 20 + 1), whose "Link" shows `sharedDifferences()` before a second click when not empty; "Unlink". Header chips beside the title.
  - A related list's "Add" (`asList()`) opens the child's create form with `locale` = the parent's when the child is translatable.
  - List: column `translations` (chips; eager `groupRecords:id,translation_group,locale,<title column>[,status,published_at]` once), filter `locale` ("All languages" + the site's languages; in the address as `filter[locale]`), both only for a translatable resource on a multilingual site.
- [ ] **Step 1: Failing tests** `TranslationFormTest`: `it creates a record in the chosen language`; `it opens an empty translation form from a record`; `it opens a copy with copy=1` (specs rows copied without ids, slug empty); `it maps the category to its translation`; `it redirects to the existing translation`; `it 404s for a source outside the resource's query`; `it links an existing record after showing the shared differences`; `it unlinks`; `it hides the language card on a one-language site`; `it adds a related record in the parent's language`; `it offers only active languages for a new record or translation, and keeps a record in a switched-off language editable`; `it marks a stored related record that is in the trash`. `TranslationListTest`: `it shows chips without a query per row` (`AssertsListQueries`); `it filters by language`; `it links a missing chip to the empty form`; `it shows nothing of translations for a one-language site`.
- [ ] **Step 2:** Run — FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run both files and `tests/Feature/Resources` — PASS. `npm run build`, commit `dist/`, republish the demo's assets.
- [ ] **Step 5:** Commit "Resources: the language card, new translations empty or copied, linking, chips and the language filter".

### Task 5: Publishing

**Files:**
- Create: `src/Actions/Resources/SetRecordStatus.php`, `resources/views/partials/admin/lists/tabs.blade.php` (generalized from `partials/admin/content/list-tabs`, which then calls it)
- Modify: `ResourceListPage` (tabs `all|published|drafts|scheduled|trash` as the model supports, `tab` in the address, counts in one query of scalar subqueries), `ResourceFormPage` and the resource form's Save card (status + date, Save labelled Publish / Schedule / Save draft as content's form script does), `SaveRecord` (status rules: `edit` needed to publish or schedule, a creator saves a draft; publishing without a date dates it now), `ResourcesServiceProvider` (column `status` order 30; row actions `publish` 15, `unpublish` 16; bulk `publish` 20, `unpublish` 21), lang files; docs `resources.md`, `admin-extensions.md`
- Test: `tests/Feature/Resources/PublishingTest.php`

**Interfaces:**
- Consumes: Task 1's `Publishable`, `Resource::publishes()`.
- Produces: `SetRecordStatus::handle(HataUser $actor, Resource $resource, Model $record, EntryStatus $status): void` (needs `edit`); as a row/bulk handler `__invoke(Model|Collection $records, HataUser $actor, ListContext $context): string` like `DeleteRecord`'s. `ResourceListPage::$tab` (`#[Url(except: 'all')]`), `counts(): array<string, int>`.
- [ ] **Step 1: Failing tests**: `it starts a new record as published for an editor and as a draft for a creator`; `it schedules with a future date`; `it publishes from the list and dates it now`; `it unpublishes in bulk`; `it counts the tabs in one query`; `it filters by tab`; `it refuses publishing without edit`; `it shows no tabs or status for a resource without publishing` (existing counts unchanged).
- [ ] **Step 2:** Run — FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the file, `tests/Feature/Resources` and `tests/Feature/Content` (tabs partial) — PASS. Build, commit `dist/`, republish.
- [ ] **Step 5:** Commit "Resources: draft, scheduled and published records, with tabs, a status column and publish actions".

### Task 6: Trash

**Files:**
- Create: `src/Actions/Resources/RestoreRecord.php`, `ForceDeleteRecord.php`, `EmptyRecordTrash.php`, `PruneRecordTrash.php`, `src/Console/Commands/ResourcesPruneTrashCommand.php`
- Modify: `DeleteRecord` (a `SoftDeletes` model: trash, media usages kept), `ResourceListPage` (Trash tab, `onlyTrashed()` query, prune on open, "Empty the trash"), `ResourceFormPage` (a trashed record: read-only, Restore and Delete for good in the header), `ResourcesServiceProvider` (column `removal` order 60 in the trash; row actions `restore` 10 and `force-delete` 20 visible only in the trash; bulk `restore`, `force-delete`), `HataServiceProvider` (schedule `hata:resources-prune-trash` `daily()`), lang files; docs `resources.md`, `admin-extensions.md`, `package.md` (command)
- Test: `tests/Feature/Resources/TrashTest.php`

**Interfaces:**
- Produces: `RestoreRecord::handle($actor, $resource, $record): void` (`edit`; refuses when a live record of the group now holds the language: `hata::resources.trash.restore_taken`); `ForceDeleteRecord::handle($actor, $resource, $record): void` (`delete`; only a trashed record; media usages and the row; a foreign key refusal → `hata::resources.messages.in_use`); `EmptyRecordTrash::handle($actor, $resource): int`; `PruneRecordTrash::handle(): int` (every `trashes()` resource, `deleted_at` older than `trash_days`, 200 per chunk, a transaction per chunk). Each also a list handler like `DeleteRecord::__invoke`.
- [ ] **Step 1: Failing tests**: `it moves a record to the trash and keeps its media usages`; `it lists the trash with the removal date`; `it restores`; `it refuses to restore into a taken language`; `it deletes for good and frees the media`; `it reports a record in use on delete for good`; `it empties the trash`; `it prunes after the trash days` (command prints "Removed N trashed record(s)."); `it opens a trashed record read-only`; `it runs row actions in the trash through onlyTrashed()`; `it deletes for good at once for a model without soft deletes` (today's behaviour kept).
- [ ] **Step 2:** Run — FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the file and `tests/Feature/Resources` — PASS. Build, commit `dist/`, republish.
- [ ] **Step 5:** Commit "Resources: the trash, restore, delete for good, empty and prune".

### Task 7: The demo catalogue (in `hata-demo`)

**Files (demo repository):**
- Create: a migration making `equipment_categories` and `equipment` translatable (`translatable(nullable: true)`, `Translations::fill()` with `uk`, then not null), publishable (existing rows `published`, dated now) and trashable; `slug` unique per (`locale`, `slug`).
- Modify: `app/Models/{Equipment,EquipmentCategory}.php` (traits), `app/Hata/Resources/EquipmentResource.php` (`model` and `photo` shared), `EquipmentCategoryResource.php` (`position` and `photo` shared), the demo's `lang/{uk,en}/hata_resources.php` as needed; check `QuoteRequestResource`'s equipment select shows codes.
- [ ] **Step 1:** Run the migration on the demo (`php artisan migrate`), open `/admin/resources/equipment` and a record signed in (the smoke script `scratchpad/smoke.php` pattern: every resource page 200).
- [ ] **Step 2:** Create through the admin one English category and two English products (one empty form, one copy), publish one, trash and restore one; check the theme's catalogue pages still render.
- [ ] **Step 3:** Commit in the demo repository "Catalogue: translations, publishing and trash".

### Task 8: Decision, release notes, full suite

**Files:** `docs/decisions.md` (99 "Resource translations are a row per language in a group held on the model's own table"), CLAUDE.md (index line 99; Resources bullet: the traits, actions, command), `docs/specs/package.md` (release notes 0.12.0; the new command in the commands list)
- [ ] **Step 1:** Write the decision and notes; check every spec named in the Global Constraints describes what was built.
- [ ] **Step 2:** `composer test` — PASS; then the suite on MySQL and PostgreSQL as before releases — PASS.
- [ ] **Step 3:** Commit "Document the resource translations release".
