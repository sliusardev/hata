# Resources: translations, publishing and trash (v0.12.0)

Date: 2026-12-10. Follows "Release 2" of `2026-12-07-resources-design.md`, renamed to today's API (Filament's names,
decision 94) and settled with the owner in conversation.

## Why

A site's own models (the demo's equipment catalogue) need what content records already have: a version per
language, draft and published, and a trash. The owner wants the language box of Joomla ("Associations") and
WordPress, which Hata's pages and posts already have (decisions 58, 63–67), now for any resource. The demo's
categories and equipment are the first users; the next release (public pages of resources) builds its per-language
addresses on this.

## Goals

- Three capabilities a site switches on per model, each a schema macro plus a model trait, independent of each
  other (a model may have any combination):

  | Capability | Migration | Model trait |
  |---|---|---|
  | Translations | `$table->translatable()` | `Hata\Resources\Concerns\Translatable` |
  | Publishing | `$table->publishable()` | `Hata\Resources\Concerns\Publishable` |
  | Trash | `$table->softDeletes()` | Laravel's `SoftDeletes` |

- A resource notices the trait and switches the matching admin parts on; the resource class itself needs nothing
  new (it may declare `shared()` fields).
- The admin screens look and behave like the content list and form, so an editor meets one way of working.

## Non-goals

- Public pages, addresses and slugs per language of resources: the next release.
- Translating values inside one row (JSON per field, Filament's spatie-translatable plugin): rejected, see
  Approaches.
- Redirects, revisions, per-language permissions.

## Anti-goals

- A list or form that costs a query per row (chips, counts, relation labels).
- Translations that silently point across languages (an English product in a Ukrainian category).
- Two records of one group in the same language.

## Approaches

How a translation is stored (owner's choice: **one row per language**):

- **A. One row per language, linked into a group** (chosen). Each language has its own values, its own publication
  and, later, its own address; filters, sorts, `unique()` and search work on plain columns. Costs: relations must stay
  inside a language, and shared values are copied to every row of the group.
- B. One row, translatable fields stored as JSON per language (Filament + spatie-translatable). Simpler relations, but
  one publication for all languages, and sorting, searching and a unique slug per language over JSON are hard on
  SQLite, MySQL and PostgreSQL alike. Rejected.

Where the group lives (owner's choice: **two columns on the model's own table**):

- **1. `locale` and `translation_group` (ULID) on the model's table** (chosen), unique together. No join; the list,
  the language filter and "the other translations of this record" are one indexed query; linking and unlinking
  change one column.
- 2. A Hata table of groups, as `entry_groups`: a place for group-level data (content keeps block placements there),
  which resources do not need. Rejected: an extra table, a join and empty-group cleanup for nothing.
- 3. One shared polymorphic link table: no column on the model, but a join on every list query and no database
  guarantee of one language per group. Rejected.

The trash: a **Trash tab** as in the content list (owner agreed), not Filament's `TrashedFilter`, so both lists in the
admin look the same. The row and bulk actions take Filament's names (`restore`, `force-delete`).

## Translations

### Schema and model

- `$table->translatable()` adds `locale` (string 12) and `translation_group` (ULID), a unique index on
  (`translation_group`, `locale`) and an index on (`locale`). Registered beside `searchable()` in
  `ResourcesServiceProvider`.
- An existing table with rows can be made translatable by one migration of the site: the existing rows get the site's
  default content language and a group each. Hata gives the means (a macro option or a helper the migration calls);
  the exact form is left to the builder, and the demo is its first use.
- `Translatable` (requires `Model`): fills `translation_group` with a new ULID when a record is created without one;
  `scopeInLocale($locale)`; `groupRecords()` (relation: every record of the group, this one included; eager-loaded by
  the list); `translations()` (the others, from the loaded relation when there is one, never a query per record);
  `translationIn($locale)`. A record created without a `locale` (a seeder, an import, a single-language site) gets
  the site's default content language from the trait; the column is not nullable. A trashed translation still holds its language (the unique index counts it), as in
  content.
- Registration refuses `shared()` on a resource whose model is not `Translatable`, and `shared()` on a field that
  holds rows (as content does). `Field::problemIn()` learns that a resource field may be shared; the refusal names
  the trait to add.

### Shared fields

A `shared()` field has one value for all translations: saving a record writes the value to every record of its group
in the same transaction (one `UPDATE … WHERE translation_group = ?`, trashed rows included), and the media usages of
a shared media field follow on each row. The value stays a real column in every row, so filters and sorts work in any
language. A relationship `Select` to a `Translatable` model is never shared (registration refuses it): each
translation points at the record of its own language.

### Relations stay inside a language

- A relationship `Select` from a `Translatable` record to a `Translatable` model offers, checks (`exists`) and
  searches only records of the record's language. This is applied by Hata itself (not left to `scopeFor()`), for a
  new record from the language chosen on the form.
- `unique()` on a `Translatable` resource checks within the record's language only, counting trashed rows (as a
  database unique index would).
- A relationship value is never synced across a group: changing the Ukrainian product's category leaves the English
  one's alone.
- A record whose related record is in the trash keeps that value and still saves: the `exists` check accepts the
  value the record already stores even when it is trashed, and the select shows it marked "in the trash". Only a new
  choice must be a live record.
- A relationship `Select` from a model that is not translatable to a `Translatable` one (a quote request → equipment)
  offers records of every language, each label followed by its language code.
- A related list (`Repeater::relationship()->asList()`, a category's equipment) lists what points at the record, so
  it is naturally one language; its "Add" opens the child's create form in the parent's language.

### The form

- **Language card** in the aside, on a multilingual site only (with one content language nothing of this appears:
  no card, chips, filter or `locale` in addresses). It mirrors the content form's
  (`partials/admin/content/translations-list`), shared where the markup allows:
  - for a new record: a select of the language (default: the list's language filter, else the site's default);
  - for a saved record: its language, fixed. Moving a saved record to another language is not in this release
    (content has it): records of other resources may point at it, and keeping them in one language would need a
    reverse map of relations Hata does not build. A record in the wrong language is fixed by creating the right one.
  - a row per other language: the translation's title linking to its form with its state, or "Create" and
    "Choose" for a missing one; "Unlink" on a linked one.
- **Create** is a small menu with two choices (the owner's: Joomla starts empty, WordPress plugins copy):
  - **Empty form** (`?from=<id>&locale=<code>`): only the language, the shared fields (the group's values) and a
    relationship `Select` to a translatable model (the related record's translation in that language when there is
    one, else empty) are filled; texts, media, gallery and relationship rows start empty. A site that wants the same
    photo in every language marks it `shared()`.
  - **Copy from <language>** (`?from=<id>&locale=<code>&copy=1`): as the empty form, plus every per-language value of
    the source, media and gallery included, and relationship rows (specs) without their ids; `unique()` fields (a
    slug, a code) stay empty, since they name the record in its own language.
  Saving joins the record to the source's group; nothing is stored until Save; with publishing it starts as a draft
  with no date. A grey chip in the list opens the empty form; the copy is chosen in the language card.
- **Content gets the same menu** in this release: its language card's "Create" offers Empty form and Copy (today it
  only copies, `Entry::copyFor()`), and its grey chips open the empty form, so pages, posts and resources work alike.
  The empty form of a content record keeps the shared fields, the parent's translation and the type's defaults.
- **Choose** opens a picker of the resource's records in that language that are alone in their group (search by
  `getRecordTitle()` through the search index when the model is `Searchable`, else the first `TextInput` column's
  `LIKE`); linking moves only the chosen record into the group and gives it the group's shared values. Before linking,
  the dialog names the shared fields whose values the chosen record will take from the group, when they differ.
- Actions, each authorized (`edit` on every record it changes) and in one transaction with the rows locked:
  `Hata\Actions\Resources\LinkTranslation`, `UnlinkTranslation` (into a new group of its own; refuses a record alone
  in its group). Their rules follow content's `LinkTranslations`/`UnlinkTranslation`: refuse a
  trashed record, another resource's record, a language the group already holds (trashed counted); a unique-index
  refusal is the same overlap error. Linking is not an edit (`updated_at` stays).

### The list

- Translation chips beside the title (content's `translation-chips` partial, reused): the record's own language
  filled, an existing translation green (published, or any when the model is not `Publishable`) or amber (draft or
  scheduled), a missing one grey with a link that creates it. One eager load of `groupRecords` (id, group, locale,
  the title column, status and date when publishable) for the page.
- A language filter above the list: "All languages" (default; every record is a row, decision 67) or one language,
  in the address as `locale`.
- Hata's row action "Add translation" is not needed: the chips do it.

### Who may do what, and which records a group action sees

- "Create" a translation needs `<key>.create`. A translation saved by a user without `<key>.edit` does not write the
  shared values to the group (it stores them on its own row only, taken from the group), as content does for a
  creator's translation.
- "Choose" and "Unlink" need `<key>.edit` on every record they change: the current record and the chosen one.
- The chips, the language card and the "Choose" picker read the group through the resource's `getEloquentQuery()`, so
  a sibling the user's scoped query hides is not shown (its language shows as taken, without a link). Writing shared
  values reaches every row of the group whatever the scope: shared means one value for the group. This is deliberate
  and documented.

### Switched-off languages

As content (decision 69): records in a switched-off language stay in the list, the language filter and the chips
(marked as switched off) and stay editable; a new record or translation is offered only in the active languages.
Relationship options keep to the record's language whatever its state.

### Content languages

Removing a content language (`RemoveContentLocale`) is refused while any registered resource with a `Translatable`
model has records in it, trashed ones included: one `count` query per such resource, only when a language is
removed. The message names the resource and how many.

## Publishing

- `$table->publishable()` adds `status` (string 16, default `draft`) and `published_at` (nullable `dateTime`, as
  content: not `timestamp`), and an index on (`status`, `published_at`) — with `locale` first when the table is
  translatable is left to the builder's measure.
- `Publishable`: casts `status` to `Hata\Enums\EntryStatus` (reused: `Draft`, `Published`) and `published_at`;
  `state()` (`EntryState`: Draft, Scheduled, Published, derived as content's, from one shared definition);
  `scopeInState()`, `scopePublic()` (published, date reached, not trashed) and `isPublic()`.
- **Form:** the status and the date in the Save card, as content's; Save labelled by what it will do (Publish,
  Schedule, Save draft). A new record starts Published for a user with `edit`, as content (decision 64); with
  `create` alone it can save only a draft.
- **List:** tabs All, Published, Drafts, Scheduled (and Trash, below), each with its count from one query of scalar
  subqueries; a status badge column (Published green, Scheduled blue, Draft grey); "Publish" and "Unpublish" in the
  "⋮" menu and as bulk actions, immediate with a toast (`Hata\Actions\Resources\SetRecordStatus`; publishing with no
  date or a future date dates it now). They need `edit`.
- Publication is per row, so per language.

## Trash

- `ResourceRegistrationException::softDeletes` is removed: a model may use `SoftDeletes`.
- **Delete** moves the record to the trash: `DeleteRecord` becomes "trash" for such a model (the `deleting()` hook
  runs, media usages stay). Its translations stay where they are.
- **Trash tab** (only for a `SoftDeletes` model): records by `deleted_at`, newest first, with "Removed on <date>"
  (`deleted_at` + `hata.content.trash_days`, the one setting for both). Its "⋮": Restore (`edit`) and Delete for good
  (`delete`, confirmed); bulk Restore and Delete for good; "Empty the trash" (confirmed). A registered row or bulk
  action is not shown in the Trash tab unless it says so (as in content).
- **Delete for good** (`Hata\Actions\Resources\ForceDeleteRecord`): the record's media usages and the row, one
  transaction; a foreign key that still refuses is the existing "in use" refusal. What points at the record follows
  the site's own foreign keys (the demo's `nullOnDelete`).
- A trashed record's edit page is read-only with Restore and Delete for good in its header; a translatable relation's
  options never offer trashed records (the default scope does that).
- **Pruning:** `hata:resources-prune-trash` deletes for good what was trashed more than `trash_days` ago in every
  `SoftDeletes` resource, 200 per chunk, a transaction per chunk, the `deleting()` hook not run again; scheduled
  `daily()` next to `hata:content-prune-trash`, and the list prunes its own resource on open (throttled as content's),
  so no cron is required.

## Permissions

No new permissions: `<key>.edit` publishes, unpublishes, links, unlinks, moves language and restores; `<key>.delete`
trashes and deletes for good; a read-only resource shows none of it.

## Cost per request

- List: the page query, one eager load of the group's records (chips), one counts query for the tabs. No query per row.
- Form: the record, its group's records (one query), the usual relation option queries, now with a `locale` condition.
- Save with shared fields: one extra `UPDATE` for the siblings, plus their media usages when a shared media field
  changed.
- Nothing for resources without these traits: every check is on the trait, decided once per resource.

## Extending

The new row and bulk actions, columns (chips, status) and filters (language) are Hata's own registry entries under
`resources.*` with stable keys and orders, so a module can move or remove them (`docs/specs/admin-extensions.md`).

## The demo (in `hata-demo`, never in Hata)

- `equipment_categories` and `equipment` become translatable, publishable and trashable through a new demo migration;
  their `slug` becomes unique per (`locale`, `slug`), each translation with its own slug (never shared); the existing rows become Ukrainian (the demo's default), published,
  each in its own group.
- `EquipmentResource`: `model` and `photo` shared (the same model number and main photo in every language); name,
  summary, body, gallery, specs per language. `EquipmentCategoryResource`: `position` and `photo` shared.
- `QuoteRequestResource`'s equipment select shows every language with its code.
- A few English translations are made through the admin in the browser check, not by a command.

## Documents

`docs/specs/resources.md` (new sections Translations, Publishing, Trash; the refusal list; cost), `docs/specs/forms.md`
(`shared()` in a resource), `docs/specs/admin-extensions.md` (the new keys), `docs/specs/languages.md` (removing a
language), `docs/specs/package.md` (commands, the release note), `CLAUDE.md` (the new classes and decision 99), a
new decision 99 "Resource translations are a row per language in a group held on the model's own table".

## Left to the builder

- The exact form of the backfill for an existing table.
- The content form's change (the empty choice) is small and goes in the same release; `docs/specs/content.md` is
  updated with it.
- Calls made by me after the builder check (not discussed with the owner): no language move for a saved record;
  the locale default; a trashed related value stays valid; group reads through `getEloquentQuery()`, shared writes to
  the whole group; switched-off languages as content.
- How much of the content form's and list's partials and actions can be shared outright versus mirrored; sharing is
  preferred where it does not bend the content code.
- The names of small helpers, the test layout (fixtures in `tests/fixtures/Resources` with tables in
  `workbench/database/migrations`), and the order of work.
