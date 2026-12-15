# Builder field — design (v0.25.0)

Branch `builder-field`. Decision 113 (to write). Owner approved the approach and the outline 2026-12-15; the plan is
appended to this document once the design is approved.

## Intent

A site wants pages an editor assembles from parts: a landing made of a hero, a text, cards, a FAQ, a gallery and a
call to action, in the order the editor chooses. Hata has two neighbours and neither fits. A `Repeater` holds rows of
one shape only, and its rows take neither rich text nor a list. Blocks ([blocks](../../specs/blocks.md)) are records
placed in a theme's positions between pages, not the content of one record.

So Hata gets Filament's `Builder`: a form field whose value is an ordered list of blocks, each of a kind declared in
code with its own fields. It is optional: a field a site adds to its own content type, resource or page. Hata's own
screens do not use it.

The owner's first page is the landing above. It needs what a row refuses today: `RichEditor` (the text block, a FAQ
answer) and a `Repeater` inside a block (cards, FAQ). So the work is mostly in the core of rows, and a plain
`Repeater` gains rich text in its rows from the same change.

## Goals

1. **`Builder` and `Builder\Block`**, Filament's names and meaning, on one row core shared with `Repeater`.
2. **Rows take rich text.** `RichEditor` may be a sub-field of a `Repeater`'s row and of a block.
3. **One level of rows inside a block.** A block may hold a plain `Repeater`; that repeater's rows hold what a row
   holds (rich text included), never rows of their own.
4. **Row actions by path.** Add, move, remove, clone and collapse address a list by its path from the field
   (`content`, or `content.2.items`), checked on the server against the form's schema.
5. **Public side in one line**: `@hataBuilder($record, 'content')` draws each block through the theme's
   `builder/<type>.blade.php` with values ready to print.
6. **Search**: `Builder::searchable()` puts the text of its blocks into the record's search index.
7. **Check:** the demo's pages get a `Builder` with the six blocks and a landing template in waiz, built and drawn
   end to end.

## Non-goals

- Drag-and-drop ordering (arrows, as `Repeater` today; later, for both).
- `Builder` in a theme's settings, in a `Repeater`'s row or in a block (no builder inside a builder).
- A second level of rows (a `Repeater` in a row of a block's `Repeater`).
- A relationship field in a block; `Link` in a block of a resource's or a page's form (refused there today for rows).
- `shared()` or `translatable()` on a `Builder`: blocks belong to each translation, as rows do.
- Filament's `blockPreviews()`, `blockPickerColumns()`, `addBetweenAction`, `reorderableWithDragAndDrop()`,
  per-block `columns()`. Add when a site asks.
- Editing a block in a modal; block kinds stored as records.
- A visual (front-end) page builder.

## Anti-goals

- A form with 20 blocks that mounts 20 editors or grows slow: a collapsed block mounts no editor.
- A public page that runs a query per block.
- A block's values lost because its kind was removed or renamed in code.
- A path from the browser that reaches state outside the field's own lists.

## Constraints

- Flux free only; Livewire 4; plain Blade on the public side (CLAUDE.md).
- Filament 5 is the reference for names and behaviour; a deviation is stated with its reason.
- No compatibility layer: `Repeater`'s internals and the row actions' signatures may change freely (only the demo
  exists). The stored shape of a `Repeater` does not change.
- No migration: the value sits where a `Repeater`'s would (`entries.fields`, a resource's JSON column with an `array`
  cast, a page form's state).
- Every new key in `en` and `uk`; specs forms, content, resources, hata-pages, themes and the website guide in the same
  commits; theme guide if the starter gains a `builder/` folder.

## Approaches

- **A. Blocks inline in the form, on a shared row core (chosen by the owner).** `Builder` and `Repeater` are two
  fields over one core; the core learns rich text in rows and one nested list. One JSON value, no table, no query;
  works wherever a `Repeater` works; `Repeater` improves too. Cost: the row actions change from "a field's name" to
  "a path", and the editor must follow its row.
- **B. A list of cards, each block edited in a modal.** The editor-in-a-row problem disappears (one block open at a
  time), but every edit is an extra click, the page is never seen whole, it leaves Filament's model, and a nested
  list still needs paths. Little saved.
- **C. Blocks as records** on the existing blocks engine. Rich text and lists work already (each block has its own
  form), but the editor walks between pages, a landing is 6–20 records with their own translations and trash, the
  public page runs more queries, and resources cannot use it. It is a second blocks feature, not a `Builder`.

## Design

### Declaring

```php
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;

Builder::make('content')->blocks([
    Block::make('hero')->icon('photo')->schema([
        MediaFile::make('image')->accept('image'),
        TextInput::make('title')->required(),
        Textarea::make('text'),
        Link::make('button'),
    ]),
    Block::make('text')->schema([RichEditor::make('text')]),
    Block::make('faq')->schema([
        TextInput::make('heading'),
        Repeater::make('items')->schema([TextInput::make('question'), RichEditor::make('answer')])->maxItems(20),
    ]),
])->minItems(1)->maxItems(30)->collapsed()->cloneable()->searchable();
```

`Builder` (a `Field`):

| Method | Meaning |
|---|---|
| `blocks(array $blocks)` | the kinds; names unique, `[a-z0-9_-]+` (a view file name) |
| `minItems(int)`, `maxItems(int)` | the number of blocks (max 50 unless set; `required()` asks for one) |
| `collapsible(bool = true)` | blocks fold; **on by default** (Filament: off; here it is what keeps editors unmounted) |
| `collapsed(bool = true)` | blocks start folded when the form opens (a new block opens) |
| `cloneable(bool = true)` | a block's menu gets Duplicate |
| `addActionLabel(string)` | the Add button's text |
| `searchable()` | the blocks' text goes into the search index (below) |

`Repeater` gains the same four, with Filament's names: `collapsible()` (on by default too), `collapsed()`,
`cloneable()` and `itemLabel(string|Closure)` (the row's header; without it "Row n" and the row's first non-empty
text value, as a block's header below). The rows of a `Repeater` inside a block start folded whenever the block is
drawn (a new row opens), whatever `collapsed()` says, so opening a FAQ block with 20 answers mounts no editor. (My
call, from the reviewer's question: without it the first anti-goal fails one level down.)

`Block` (not a `Field`; a named schema):

| Method | Meaning |
|---|---|
| `make(string $name)` | the kind's name, stored as `type` |
| `schema(array $fields)` | its fields |
| `label(string\|Closure)` | the kind's name in the picker and the header; a closure gets `?array $state` (Filament) |
| `icon(string)` | a Heroicon name for the picker and the header |
| `maxItems(int)` | the most blocks of this kind in one field |

A block's label without `label()`: the site's translation (same place as the field's own labels, key
`…fields.<field>.blocks.<block>.label`; sub-field labels `…blocks.<block>.fields.<name>`; builder's call on the exact
key shape per place, following how repeater sub-field labels resolve today), else the headline of the name. The
header of a block shows the kind's label and, after it, the block's first non-empty `TextInput`/`Textarea` value cut
to a line ("Hero · Welcome"); a `Repeater`-only block shows its row count.

### What a block and a row may hold

- **A `Repeater`'s row:** what it holds today, plus `RichEditor`.
- **A block:** what a row holds, plus one or more plain `Repeater`s (not `relationship()`), whose rows follow the
  rule above.
- Still refused in both: `Builder`, `MenuItems`, `Placeholder`, relationship fields, `shared()`, `translatable()`,
  and everything `Field::problemInRow()` names (`aside()`, `disabled()`, closures on `required()`, `hidden()`,
  `visibleJs()`, state hooks, `columnSpan()`, the search index methods on a sub-field).
- A sub-field named `_key` or `type`… is fine inside `data` (the block's values are under `data`, so no name clashes
  with `type`); `_key` stays reserved.
- `canBeNested()` becomes a question with a context (in a row / in a block / in a row of a block) rather than one
  boolean; the builder picks the shape (e.g. `problemInRow(RowPlace $place)`), keeping one place that answers and
  messages that name the fix, as today.

### Stored shape

```json
[
  {"type": "hero", "data": {"image": 12, "title": "Welcome", "text": null, "button": {…}}},
  {"type": "faq",  "data": {"heading": "FAQ", "items": [{"question": "…", "answer": "<p>…</p>"}]}}
]
```

Filament's shape. Each value through its field's `toStorage()` (rich text cleaned by `BodySanitizer` with that
field's buttons, as on its own). The form's state adds `_key` to every block and row (never stored) and keeps the
block's folded state out of the stored value.

**A block of an unknown kind** (removed or renamed in code) is kept: `toForm()` carries it as it is stored,
`toStorage()` writes it back untouched, it is not validated, counts toward `maxItems`, may be moved and removed, is
drawn in the form as a muted card "Unknown block (<type>)", and is skipped on the public side, by search and by media
tracking (its values' meaning is unknown). (My call: code-first sites rename things in git; losing content on the
next save would be the worse failure.)

### Row core

One base both fields extend or one trait both use (builder's call), holding what `Repeater` has today and what the
two share: the row key, reading a list defensively, and the walks over sub-values for `rulesAt()`, `toStorage()`,
`toForm()`, `emptyRow()`, `holdsMedia()`/`mediaIds()`/`withoutMedia()`, `holdsLinks()`/`links()` and the new
`searchText()`. `Builder` picks the sub-fields per item by its `type`; `Repeater` has one set. Every walk recurses
one level for a `Repeater` in a block. `HasManyRepeater` is not touched.

Three places in `Form` look at top-level `RichEditor` fields only and must go through the walks once an editor can
sit in a row: `editorImageIds()` (the images an editor shows), `richTextNames()` (the leave-page warning) and
`mediaIds()` (which leaves rich-text images out of the pickers' preloaded files: a row's editor images are left out
the same way).

Validation: `Builder::rulesAt()` gives the list's rules (`array|list|min|max`), `*.type` in the declared names (an
unknown kind is exempt, above), a rule for each block kind's `maxItems`, and each block's sub-field rules **per
item** at `<attribute>.<index>.data.<name>` for the items of that kind. `rulesAt()` receives no state today, so the
per-item rules come from Laravel's `Rule::forEach()` on `<attribute>.*` (it sees each item and returns the rules of
its kind), keeping the signature. Errors show under the input inside the block; a folded block with an error
opens, and its header is marked.

### Row actions by path

`HasRepeaterRows` becomes the row actions of every list of a form: `addRow($path, ?string $type = null)`,
`removeRow($path, $index)`, `moveRow($path, $index, $direction)`, `cloneRow($path, $index)` (names: builder's call;
`BrowserCalls` is updated with them). `$path` is the field's name, or `<builder>.<index>.<repeater>` for a list
inside a block. The server resolves the path against the schema (field → block of that item's `type` → repeater) and
refuses anything else, a read-only field, an index outside the list, a type that is not a declared block, and a
count over `maxItems` (the field's and the block kind's). The browser never sends a property path. The actions
change only the form's state, as today. Clone copies the values and gives new `_key`s (the block's and its rows').

They work wherever `InteractsWithForm` is used (content records, resources, Hata pages, the profile page).

### The editor in a row

Today the editor reads its property once inside `wire:ignore`, so after a move it would write to its old index. The
fix is in keys, not in the editor: every row and block is keyed by its `_key` (as now), and the editor's wrapper is
keyed by the row's key **and its index**, so a move, a removal above it or a clone makes Livewire drop that editor
and mount a new one bound to the new path with the current value. An editor whose row did not change place is not
remounted. (If Livewire's `wire:model` on a re-keyed `wire:ignore` island proves unreliable, the fallback is the
editor reading its path from a reactive attribute; builder's call after a spike in the first task.)

Folded blocks and rows: a body is not rendered while it is folded (server-side `@if`, the folded set kept in the
component's state by `_key` at both levels, not in the stored value; the fold action takes the same path as the
other row actions), so a folded block mounts no editor and no picker. With
`collapsed()`, opening a 20-block form mounts none. Folding is a Livewire round trip; that is the price of not
rendering the bodies. Validation errors open the blocks that hold them.

### The form view

One view for both fields' lists (`fields/repeater` grows into it, or a shared `fields/rows` partial under both;
builder's call): header with the label and "n / max", the cards, the Add control. For a `Builder`:

```
Content                                             4 / 30
┌ ▸ [photo] Hero · Welcome to us                    ↑ ↓ ⋮ ┐
├ ▾ [text]  Text                                    ↑ ↓ ⋮ ┤
│   ┌ editor ───────────────────────────────────────┐     │
│   └───────────────────────────────────────────────┘     │
├ ▸ [cards] Cards · 3 rows                          ↑ ↓ ⋮ ┤
├ ▸ [?]     Unknown block (pricing)                 ↑ ↓ ⋮ ┤
└ [+ Add block ▾]  → dropdown of the kinds (icon + label) ┘
```

`⋮` is a `flux:dropdown` (decision 35): Duplicate (when `cloneable()`), Remove. Remove asks nothing (nothing is
stored before Save, as for rows today). A kind that reached its `maxItems` is disabled in the picker. A nested
`Repeater` is drawn by the same partial inside the block, one visual level lighter. Read-only forms show the blocks
without actions. Polished as a client-facing screen: proportional fields, cards, dark mode.

### Where it works

| Place | `Builder` | Stored in |
|---|---|---|
| Content type (pages, a site's types, block types, `HomeType`) | yes | `entries.fields` |
| Resource | yes; no `Link` in a block | a JSON column, `array` cast |
| Hata page form | yes; no `Link` in a block | the form's state, as the page stores it |
| Theme settings | refused (`usableInThemeSettings()`), as `Repeater` | — |

`problemIn(FormPlace)` and the tables in the forms spec ("Where each method applies") gain the `Builder` rows. A new
translation gets a copy of the blocks, as of rows (same code path as `Repeater`: check `LinkTranslation` and the
content side). Media in blocks is recorded as usages and cleaned when a file is deleted, links in blocks are
tracked, through the walks above.

### Public side

`@hataBuilder($record, 'content')` (and `Hata::builder($record, 'content')` returning an `HtmlString` for code)
draws the field's blocks in order. `$record` is an `Entry` or a resource's model. For each block of a known kind:

1. the view: the theme chain's `builder/<field>/<type>.blade.php`, else `builder/<type>.blade.php` (through
   `ThemeViews`, as any theme view). Block names are unique only inside one field, so two fields may each have a
   `hero` with different sub-fields: the shared file serves the common case (one builder on a site, or kinds that
   mean the same everywhere), the field's folder is the way out when they differ. (My call.) With none, the block is
   skipped, and with `app.debug` an HTML comment names the missing file. Hata ships no
   built-in block views (the kinds are the site's).
2. the variables: each sub-field by its name, resolved as `BlockFields` resolves a block type's fields today
   (`MediaFile` → `Media|null`, `Gallery` → list of `Media`, `Link` → `{url, label, current}|null`, `RichEditor` →
   `HtmlString`, a `Repeater` → list of rows resolved the same way, others as stored), plus `$block` (`type`,
   `index`, `first`, `last`) and `$record`.

The resolver is `BlockFields`' value code lifted to one place both use (DRY), with `Builder` added to it, so a block
type (`Hata\Content\BlockType`) holding a `Builder` field also hands its view the resolved list.

**Cost per request:** no query for the blocks themselves (the record is loaded); one query for all the field's media
(`Builder::mediaIds()` → one `whereIn`), reusing the page's already-loaded pictures where the page loads them; links
resolved through `MenuResolver` in its batched way (one query for linked entries, one per linked resource), only when
a block holds a `Link`. A record without the field, or with no blocks, costs nothing. Stated in the specs' "Cost per
request".

`DisplayFields` (the generic "print a record's fields" rows) keeps skipping a `Builder`, as it skips a plain
`Repeater`: the page places it with the directive.

### Search

`Builder::searchable()` (and the same on a plain `Repeater`, since the walk is shared; my call: it is free) adds the
field's `searchText()` to the record's search text: the `searchText()` of every `TextInput`, `Textarea` and
`RichEditor` value in its blocks and their rows, joined by spaces. It goes through the existing index (decision 84,
content; a `Searchable` model for a resource, where `ReindexResourceSearch` covers it). Sub-fields still may not
declare search themselves.

### Documentation and the demo

- Specs: forms (the field, "Where each method applies", "Not yet in Hata" row removed, rows' new rules, cost),
  content (the editor of rows and blocks), resources, hata-pages, themes (`builder/` folder, the directive, the
  variables), blocks (a block type with a `Builder`). Website: the forms guide and the themes guide. Theme guide and
  the starter stub: a `builder/` example if the starter shows a `Repeater` today (builder checks).
- Decision 113: "`Builder` is a field on the row core shared with `Repeater`; rows take rich text; blocks are drawn
  by theme views".
- Demo: the demo's pages type (a subclass of Hata's `PagesType` in `App\Hata`, as it has for posts) gains
  `Builder::make('content')` with the six landing blocks; waiz gets `builder/{hero,text,cards,faq,gallery,cta}` and a
  page template `templates/landing.blade.php` that calls `@hataBuilder($record, 'content')`; one landing page filled
  in both languages. (My call: a landing is a page at a page's address, not a new type with its own base path.)

## Left to the builder

- Base class or trait for the row core; the shape of the "may it sit here" question.
- Names of the row actions and of the view partials.
- Where the folded set lives in the component and how errors open blocks.
- The exact translation key shapes for block and sub-field labels in each place.
- The editor re-binding technique, after the spike.
- Task split (expected: 1 row core + paths + rich text in rows; 2 `Builder` field, form view, places, validation;
  3 public side, search, media/links; 4 docs, decision, demo; then the final review and the three database suites).

## Tests (focused, per task)

Unit: the walks (`toStorage`/`toForm`/rules/media/links/search) for a builder, a repeater with rich text, a repeater
in a block, an unknown kind. Feature: the row actions by path (every refusal), save and reload in a content type, a
resource and a page; a new translation's copy; media usage and cleanup; the public directive (order, missing view,
unknown kind, query count); search finds a block's text; `problemIn` refusals with their messages. Translation parity.

---

# Builder Field Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Filament-like `Builder` form field (blocks of declared kinds) on a row core shared with `Repeater`, whose
rows now take rich text, fold and clone; drawn on the public side by theme views.

**Architecture:** An abstract `RowsField` holds everything a list of items needs (keys, walks for rules, storage,
media, links, search); `Repeater` and `Builder` only say which fields an item has and where its values sit. The
form's row actions address a list by a path resolved on the server against the schema. The public side resolves
values with the code lifted out of `BlockFields` and draws `theme::builder.<field>.<type>` / `theme::builder.<type>`.

**Tech Stack:** PHP 8.4, Laravel 13, Livewire 4 SFC, Flux free, Pest on Testbench.

**Spec:** the design above, in this file. Approved by the owner 2026-12-15.

## Global Constraints

- Branch `builder-field`. Version v0.25.0. Decision 113, added to `docs/decisions.md` and the CLAUDE.md index in Task 4.
- Flux free only. No new npm or Composer dependency. No migration. `HasManyRepeater` is not touched.
- The stored shape of a `Repeater` does not change. A `Builder` stores `list<array{type: string, data: array}>`.
- `_key` (`RowsField::ROW_KEY`) lives only in the form's state, never in storage.
- No compatibility shims: old row action names and `canBeNested()` are removed, not aliased.
- Every new translation key in `resources/lang/en` and `resources/lang/uk` in the same commit.
- Every task updates the specs it touches in the same commit (forms, content, resources, hata-pages, themes, blocks).
- Per task run only its own and nearest test files, `vendor/bin/pint --dirty`, and
  `vendor/bin/phpstan analyse <touched paths> --memory-limit=1G`. Folders and the three database suites only in Task 4.
- UI first: Tasks 1 and 2 get the screen right in the demo (https://hata.test) before their view tests are written.
- Commits end with `Co-Authored-By: Claude Fable 5.2 <noreply@anthropic.com>` (or the implementing model's line).
  No merge, push or tag without the owner's yes.

## Review Focus

1. **A path or index from the browser that does not fit the schema** (index past the end, a path into another
   field, `content.0.title`, a `type` that is not a declared block, a read-only form): nothing changes, no exception.
   → Task 1 `RowActionsByPathTest`, Task 2 `BuilderRowActionsTest`.
2. **A stored value that is not what the field writes** (an item that is a string, no `type`, `data` a string, a
   nested list that is null): the form opens, Save keeps what is valid, the public side skips the item.
   → Task 1 `RowsFieldWalksTest`, Task 2 `BuilderFieldTest`, Task 3 `BuilderPublicTest`.
3. **Typing in an editor, then moving, removing or cloning a row above it before Save:** the text stays with its
   row. → Task 1 browser check and `RichTextInRowsTest` (state after `moveRow`).
4. **A media file deleted while a row of a block's repeater holds it:** that value is emptied, the block and its
   other values stay. → Task 2 `BuilderMediaTest`.
5. **A block's theme view throws, or does not exist:** the other blocks are drawn, the page answers 200, the failure
   is reported as a block view's is today. → Task 3 `BuilderPublicTest`.

## File Structure

| File | Responsibility |
|---|---|
| `src/Forms/Components/RowPlace.php` (new) | enum `Row`, `Block`, `BlockRow`: where a sub-field sits |
| `src/Forms/Components/RowsField.php` (new) | abstract base of `Repeater` and `Builder`: items, keys, limits, fold/clone flags, every walk |
| `src/Forms/Components/Repeater.php` | one schema for every item; `itemLabel()`; `relationship()` |
| `src/Forms/Components/Builder.php` (new) | items by `type`; `blocks()`; unknown kinds kept |
| `src/Forms/Components/Builder/Block.php` (new) | a kind: name, schema, label, icon, `maxItems` |
| `src/Forms/RowsPath.php` (new) | resolves `content` / `content.2.items` against a form and its state |
| `src/Livewire/Admin/Concerns/HasRows.php` (replaces `HasRepeaterRows.php`) | the row actions and the folded set |
| `resources/views/partials/admin/content/fields/rows.blade.php` (new) | the one list editor; `repeater.blade.php` and `builder.blade.php` include it |
| `src/Support/Content/FieldValues.php` (new) | a stored value → what a view prints (lifted from `BlockFields`) |
| `src/Support/Content/BuilderBlocks.php` (new) | draws a record's `Builder` field through theme views |

---

### Task 1: Row core, rich text in rows, row actions by path (Opus + reviewer)

**Files:**
- Create: `src/Forms/Components/RowPlace.php`, `src/Forms/Components/RowsField.php`, `src/Forms/RowsPath.php`,
  `src/Livewire/Admin/Concerns/HasRows.php`, `resources/views/partials/admin/content/fields/rows.blade.php`
- Modify: `src/Forms/Components/Repeater.php`, `Field.php` (`canBeNested()` → `canSitIn()`, `problemInRow()`),
  `RichEditor.php`, `MenuItems.php`, `Placeholder.php` and any other `canBeNested()` override;
  `src/Forms/Form.php` (`richTextNames()`, `mediaIds()`, `editorImageIds()`, `attributeLabels()`);
  `src/Forms/Concerns/InteractsWithForm.php`; `src/Pages/BrowserCalls.php`; `src/Resources/ResourceForm.php:547`,
  `src/Actions/Resources/SaveRecord.php:612`, `src/Support/Content/DisplayFields.php:244`, `src/Blocks/BlockFields.php`
  (readers of `subFields`); `resources/views/partials/admin/content/fields/repeater.blade.php`;
  `resources/lang/{en,uk}/content.php` (`form.repeater.*`); delete `HasRepeaterRows.php`
- Test: `tests/Feature/Forms/RowsFieldWalksTest.php`, `RowActionsByPathTest.php`, `RichTextInRowsTest.php`; update
  `RepeaterFieldTest.php`, `FieldPlacesTest.php`

**Interfaces — Produces:**

```php
enum RowPlace { case Row; case Block; case BlockRow; }

// Field
public function canSitIn(RowPlace $place): bool            // default true; RichEditor true; MenuItems, Placeholder,
                                                           // relationship fields false; a plain Repeater only in Block
public function problemInRow(RowPlace $place = RowPlace::Row): ?string   // today's messages, "row" or "block" by place

abstract class RowsField extends Field
{
    public const string ROW_KEY = '_key';
    public int $maxRows = 50;  public int $minRows = 0;  public bool $maxRowsGiven = false;
    public bool $isCollapsible = true;  public bool $startsCollapsed = false;  public bool $isCloneable = false;

    public function minItems(int $min): static;   public function maxItems(int $max): static;
    public function collapsible(bool $on = true): static;   public function collapsed(bool $on = true): static;
    public function cloneable(bool $on = true): static;

    /** The fields of an item, or null when the item's kind is unknown. @return list<Field>|null */
    abstract public function fieldsOf(array $item): ?array;
    /** An item's values by sub-field name (a row itself; a block's `data`). */
    abstract public function dataOf(array $item): array;
    /** The item with these values in place of its own. */
    abstract public function withData(array $item, array $data): array;
    /** A new item of the form's state, with its key; `$type` is a block's name, null for a row. */
    abstract public function emptyItem(?string $type = null): ?array;
    /** The header of an item: its label and its first non-empty text value. */
    abstract public function itemHeader(array $item, int $index): string;

    /** @return list<array<array-key, mixed>> the value's items that are arrays, in order */
    public function items(mixed $value): array;
    /** A copy of a form item with new keys, its nested rows' too. */
    public function cloneItem(array $item): array;
    /** Every `_key` of the value's nested rows (a block's repeaters). @return list<string> */
    public function nestedKeys(mixed $formValue): array;
    public function searchText(mixed $stored): string;   // TextInput, Textarea, RichEditor values, joined by ' '
    // rulesAt, toStorage, toForm, holdsMedia, mediaIds, withoutMedia, holdsLinks, links: final, over the three
    // abstract methods, recursing one level into a RowsField sub-field
    /** The images in the value's rich text sub-fields (BodySanitizer::mediaIds). @return list<int> */
    public function editorImageIds(mixed $formValue): array;
    /** The media of the value's pickers, without rich text images. @return list<int> */
    public function pickerMediaIds(mixed $formValue): array;
    public function holdsRichText(): bool;
}

// Repeater extends RowsField: schema(), relationship(), itemLabel(string|Closure $label): static
// ($label closure gets ?array $state); $subFields stays public.

final readonly class RowsPath
{
    public RowsField $field;      // the list's own field (a Builder, a Repeater, or a block's Repeater)
    public string $statePath;     // relative to the form's state: 'content' or 'content.2.data.items'
    public Field $root;           // the top-level field (for read-only and hidden checks)
    /** Null for anything that is not a list of this form at this state. */
    public static function resolve(Form $form, array $state, string $path): ?self;
}

// trait HasRows (component)
public array $foldedRows = [];                       // _key => true
public function addRow(string $path, ?string $type = null): void;
public function removeRow(string $path, int $index): void;
public function moveRow(string $path, int $index, int $direction): void;
public function cloneRow(string $path, int $index): void;
public function toggleRow(string $path, int $index): void;
abstract protected function rowsForm(): Form;        // InteractsWithForm gives $this->form
abstract protected function rowsReadOnly(Field $root): bool;
```

`$path` grammar: `<name>` or `<name>.<int>.<name>` (a block's repeater; resolved through the item's `fieldsOf()`),
nothing else. `addRow` refuses over `maxRows`; `cloneRow` refuses unless `isCloneable` and under `maxRows`; a new or
cloned item is open, a cloned item's nested rows folded. `InteractsWithForm::fill` folds every key of a field with
`startsCollapsed` and every `nestedKeys()`. A validation failure opens the items its error keys name.

- [ ] **Step 1: Spike the editor in a row (throwaway, in the demo).** Allow `RichEditor` in a demo repeater by hand,
  key the sub-field wrapper `wire:key="{{ $model }}-{{ $rowKey }}-{{ $index }}-{{ $subField->name }}"`, type into two
  rows, move, remove above, Save. Expected: each text stays with its row and is stored. If the remounted editor shows
  a stale value, switch to the fallback in the design ("The editor in a row") and note which was used in the forms
  spec. Discard the demo change.
- [ ] **Step 2: Write `RowsFieldWalksTest`** (red). Cases, on a `Repeater` with `TextInput title`, `RichEditor text`,
  `MediaFile image`: `toStorage` cleans the row's HTML (`<p onclick="x">a</p>` → `<p>a</p>`) and drops `_key`;
  `toForm` adds a 10-char `_key` per row; `items('x')`, `items([1, 'a', ['title' => 't']])` give `[]` and one row;
  `mediaIds` holds the picker's id and the editor image's id, `pickerMediaIds` only the picker's, `editorImageIds`
  only the editor's; `withoutMedia` empties `image` and keeps `title`; `searchText` is `'t a'`; `rulesAt('f')` has
  `f.*.text`; `schema([Repeater::make('x')])` and `schema([MenuItems::make('m')])` throw `InvalidArgumentException`.
- [ ] **Step 3: Implement `RowPlace`, `RowsField`, `Field::canSitIn()`/`problemInRow(RowPlace)`; move `Repeater`
  onto the base; replace every `canBeNested()`.** Run `vendor/bin/pest tests/Feature/Forms/RowsFieldWalksTest.php
  tests/Feature/Forms/RepeaterFieldTest.php tests/Feature/Forms/FieldPlacesTest.php` → PASS.
- [ ] **Step 4: Point the readers of `subFields` at the base** where they should cover any `RowsField`
  (`Form::attributeLabels()`, `BlockFields`, `DisplayFields`); make `Form::richTextNames()` include a `RowsField`
  with `holdsRichText()`, `Form::mediaIds()` use `pickerMediaIds()`, `Form::editorImageIds()` add
  `RowsField::editorImageIds()`. Test in `RichTextInRowsTest`: `editorImageIds()` of a state with an image in a row's
  editor returns its id; `mediaIds()` does not.
- [ ] **Step 5: Write `RowActionsByPathTest`** (red), on a Hata page fixture with a repeater `rows`: `addRow('rows')`
  adds an open row; `moveRow('rows', 0, 1)` swaps values and keys; `removeRow('rows', 5)`, `addRow('title')`,
  `addRow('rows.0.title')`, `addRow('rows.0.items')`, `addRow('nope')` change nothing and throw nothing; `addRow` at
  `maxItems` changes nothing; `cloneRow` without `cloneable()` changes nothing, with it adds a row with equal values
  and a different `_key`; `toggleRow` flips `foldedRows[<key>]`; a read-only form refuses all five.
- [ ] **Step 6: Implement `RowsPath`, `HasRows`; wire `InteractsWithForm` and `BrowserCalls`; delete
  `HasRepeaterRows`.** `grep -rn "RepeaterRow" src resources tests` → no match. Tests PASS.
- [ ] **Step 7: Build `fields/rows.blade.php`** (the design's "The form view", without the block picker): header
  `label · n / max`; per item a card keyed by `_key` with fold chevron, `itemHeader()`, ↑ ↓, and `⋮`
  (`flux:dropdown`: Duplicate when cloneable, Remove); the body under `@unless(folded)`; sub-fields keyed as the
  spike settled; errors mark a folded item's header. `repeater.blade.php` becomes an include of it. Texts under
  `hata::content.form.rows.*` (move `form.repeater.*`; add `duplicate`, `expand`, `collapse`), en + uk. Check in the
  demo: a block type with a repeater (Slider) adds, moves, folds, clones, saves, in light and dark.
- [ ] **Step 8: `RichTextInRowsTest`** — Livewire test on a content type fixture whose repeater has a `RichEditor`:
  set two rows' text, `moveRow`, save, the stored order and HTML match; a folded row's body is not in the HTML
  (`assertDontSeeHtml('data-test="field-rows-1-text"')`); a validation error in a folded row unfolds it.
- [ ] **Step 9: Specs** — forms ("Repeater": new methods, rich text allowed, the fold rule; "Containers"/rules text
  on `canSitIn`; "Not yet in Hata"), content ("Fields" → "Repeater": the editor and its actions), hata-pages
  (browser calls). `vendor/bin/pint --dirty`; `vendor/bin/phpstan analyse src/Forms src/Livewire src/Pages src/Blocks
  src/Support/Content src/Resources src/Actions/Resources --memory-limit=1G` → no errors.
- [ ] **Step 10: Commit** `Rows: one core for lists of a form; rich text in rows; row actions by path; fold and clone (v0.25.0, task 1)`.

---

### Task 2: `Builder` and `Block` (Opus + reviewer)

**Files:**
- Create: `src/Forms/Components/Builder.php`, `src/Forms/Components/Builder/Block.php`,
  `resources/views/partials/admin/content/fields/builder.blade.php`,
  `tests/fixtures/Content/LandingType.php` (a content type with the example `Builder` of the design)
- Modify: `rows.blade.php` (block picker, block header with icon, unknown-kind card), `Field::problemIn()` and
  `Resources.php` (the `Link`-in-a-row refusal covers a block's fields and its repeaters' rows),
  `Form::attributeLabels()` and the label resolvers of each place (content type, resource, page),
  `resources/lang/{en,uk}/content.php`
- Test: `tests/Feature/Forms/BuilderFieldTest.php`, `BuilderRowActionsTest.php`, `BuilderMediaTest.php`,
  `tests/Feature/Content/BuilderInContentTypeTest.php`, `tests/Feature/Resources/BuilderInResourceTest.php`,
  `tests/Feature/Pages/BuilderInPageTest.php`; `FieldPlacesTest.php`

**Interfaces — Consumes:** `RowsField`, `RowPlace`, `RowsPath`, `HasRows` (Task 1).

**Interfaces — Produces:**

```php
final class Block
{
    public readonly string $name;                    // /^[a-z0-9][a-z0-9_-]*$/, else InvalidArgumentException
    /** @var list<Field> */ public array $fields = [];
    public ?string $icon = null;  public ?int $maxItems = null;
    public static function make(string $name): static;
    public function schema(array $fields): static;   // each: canSitIn(RowPlace::Block), problemInRow(RowPlace::Block),
                                                     // not shared/translatable/_key/twice; a Repeater's own rows
                                                     // re-checked with RowPlace::BlockRow
    public function label(string|Closure $label): static;   // Closure(?array $state): string
    public function icon(string $icon): static;
    public function maxItems(int $max): static;
    public function labelFor(?array $state, ?string $translated): string;   // label(), else $translated, else Str::headline
}

class Builder extends RowsField
{
    /** @var array<string, Block> by name */ public array $blocks = [];
    public ?string $addActionLabel = null;
    public function blocks(array $blocks): static;            // names unique, else InvalidArgumentException
    public function addActionLabel(string $label): static;
    public function block(string $type): ?Block;
    public function countOf(mixed $value, string $type): int;
    public function view(): string;                           // 'builder'
    // fieldsOf(): the block's fields by $item['type'], null when unknown
    // dataOf(): is_array($item['data'] ?? null) ? $item['data'] : []
    // canBeShared(): false; usableInThemeSettings(): false; canSitIn(): false everywhere
}
```

Stored item: `['type' => string, 'data' => array]`; form item adds `_key`. Unknown kind: `toForm()` keeps
`type`/`data` as stored plus `_key`; `toStorage()` writes them back untouched; no rules, media, links or search for
it. Rules: `"{a}" => ['array','list','min:…','max:…']`, `"{a}.*" => Rule::forEach(...)` returning, for a known type,
`['type' => ['required','string']] + each sub-field's rulesAt("data.<name>")`, and one closure rule on `{a}` failing
with `hata::content.form.builder.too_many_of` when a kind exceeds its `maxItems`. **Verify first** that
`Rule::forEach` accepts keyed nested rules that themselves hold `*` (a repeater in a block); if it does not, give
`Form::rules()` the state and build the rules per index, and say so in the commit.
Labels: a block's `…fields.<field>.blocks.<block>.label`, its sub-field `…fields.<field>.blocks.<block>.fields.<name>`,
a nested row's `….fields.<repeater>.fields.<name>`, under each place's own root (as that place resolves a field's
label today); missing → `Str::headline`.

- [ ] **Step 1: `BuilderFieldTest`** (red). `blocks([Block::make('Hero')])`, two `hero`, a block holding a `Builder`,
  a `MenuItems`, a `Repeater` holding a `Repeater` → `InvalidArgumentException`. With the design's example:
  `toStorage` of `[hero{title:' A '}, text{text:'<p onclick>x</p>'}, faq{items:[{question:'q',answer:'<p>a</p>'}]}]`
  gives the stored shape with no `_key` at either level and cleaned HTML; `toForm` gives keys at both levels;
  an item `['type' => 'pricing', 'data' => ['x' => 1]]` survives `toForm` → `toStorage` unchanged; items `'str'`,
  `['data' => []]`, `['type' => 'hero', 'data' => 'x']` → dropped, dropped, a hero with empty values. Validation
  (through `Form::validateState`): hero without `title` → error key `content.0.data.title`; a faq row's `question`
  over a `max:5` rule → `content.2.data.items.0.question`; `minItems(1)` on `[]`; `Block::maxItems(1)` with two
  heroes; an unknown kind passes. `searchText` → `'A x q a'`. `nestedKeys` lists the faq rows' keys.
- [ ] **Step 2: Implement `Block` and `Builder`.** Tests PASS.
- [ ] **Step 3: Places.** `FieldPlacesTest`: a `Builder` is accepted in a content type, a block type, a resource and
  a page; refused in theme settings, with `shared()`, with `translatable()`; a block with a `Link` (and a block's
  repeater with a `Link`) refused in a resource and a page with the message the repeater's `Link` gets today, naming
  the block; accepted in a content type. Implement in `problemIn()` / `Resources`.
- [ ] **Step 4: `BuilderRowActionsTest`** (red → green, no new code expected beyond `emptyItem($type)`):
  `addRow('content', 'hero')` adds an open hero with defaults; `addRow('content')`, `addRow('content', 'nope')`,
  `addRow('content', 'hero')` at the kind's `maxItems` change nothing; `addRow('content.2.items')` adds a faq row;
  `addRow('content.0.items')` (a hero) and `addRow('content.9.items')` change nothing; `cloneRow('content', 2)` copies
  the faq with new keys at both levels, its rows folded; an unknown-kind item can be moved and removed, not cloned.
- [ ] **Step 5: The view, in the demo first.** `builder.blade.php` includes `rows` with the picker (a `flux:dropdown`
  of kinds, icon + label, a kind at its `maxItems` disabled; `addActionLabel` or `hata::content.form.builder.add`),
  the block header (icon, kind label, `·` first text value or "n rows"), the muted "Unknown block (<type>)" card with
  only ↑ ↓ and Remove, a nested repeater one level lighter. For the check: add the design's six landing blocks as
  `Builder::make('content')` to the demo's pages type (`App\Hata`; create the `PagesType` subclass and its config
  entry if the demo has none). Check at https://hata.test: add each kind, fold, move, clone, edit a FAQ answer in a
  nested row, save, reload; light and dark; a narrow window. Commit the demo separately in the demo repository.
- [ ] **Step 6: `BuilderInContentTypeTest`** on `LandingType`: create, save and reload round-trips the three kinds;
  the page shows the picker's kinds and, with `collapsed()`, no `data-test="field-content-0-title"`; a failed save
  opens the block with the error; **a new translation gets a copy of the blocks** (and editing the copy leaves the
  source as it was). `BuilderInResourceTest` (a JSON column on a fixture model, `array` cast) and `BuilderInPageTest`:
  save and reload.
- [ ] **Step 7: `BuilderMediaTest`:** saving a hero image, a text block's editor image and a gallery inside a nested
  row records three media usages for the field; deleting the nested row's file empties that value only (the block,
  the row and its other values stay); a link in a block is tracked as a row's link is.
- [ ] **Step 8: Specs** — forms (the `Builder` section after `Repeater`, both tables of "Where forms are used" and
  "Where each method applies", the label keys, "Not yet in Hata" row removed), content, resources, hata-pages. Pint,
  PHPStan on touched paths.
- [ ] **Step 9: Commit** `Builder: a field of blocks of declared kinds, on the row core (v0.25.0, task 2)`.

**Checkpoint for the owner:** the editor in the demo. Work goes on into Task 3 meanwhile.

---

### Task 3: Public side and search (Opus + reviewer)

**Files:**
- Create: `src/Support/Content/FieldValues.php`, `src/Support/Content/BuilderBlocks.php`
- Modify: `src/Blocks/BlockFields.php` (delegates to `FieldValues`), `src/Hata.php` (`builder()`),
  `src/HataServiceProvider.php:822` (the directive), `src/Models/Entry.php` / `ContentType::searchableFields()` and
  `ResourceForm::searchTexts()` only if a `RowsField` is filtered out today, `Field::problemIn()` (`searchable()` on
  a `RowsField` follows the same place rules as any field), `src/Themes/ThemeViews.php` (`coverage()` if it lists
  folders)
- Test: `tests/Feature/PublicSite/BuilderPublicTest.php`, `tests/Feature/Content/BuilderSearchTest.php`,
  `tests/Feature/Blocks/` nearest existing `BlockFields` test

**Interfaces — Consumes:** `Builder`, `Block`, `RowsField::fieldsOf()/dataOf()/items()/mediaIds()/links()`.

**Interfaces — Produces:**

```php
final class FieldValues   // constructed with the loaded media (Collection<int, Media>), MenuResolver, BodyRenderer
{
    public function value(Field $field, mixed $stored): mixed;
    // BlockFields' match, plus: a Repeater → list of rows by sub-field name; a Builder →
    // list<array{type: string, data: array<string, mixed>}> of known kinds only
}

final class BuilderBlocks
{
    /** The field's blocks drawn in order; empty for a record without the field, a value without blocks. */
    public function render(Model $record, string $field): HtmlString;
}

// Hata::builder(Model $record, string $field): HtmlString
// @hataBuilder($record, 'content')  →  echo app(BuilderBlocks::class)->render($record, 'content')
```

The field is found through the record's own form: an `Entry` by its type's `valueFields()` and `fieldValue()`, any
other model through `Resources::forModel()` and its attribute; a name that is not a `Builder` there → empty, and an
`InvalidArgumentException` when `app.debug` is on. Views, first that exists: `theme::builder.<field>.<type>`,
`theme::builder.<type>`. Data: each sub-field by name (through `FieldValues`), `block` (`object{type, index, first,
last}`), `record`. Rendered with `Hata\Blocks\BlockView` (it keeps the page's view state), each in its own
`try`: a failure goes to `Themes::renderFailed()` and yields `''`; a missing view yields `''`, or
`<!-- hata: no view builder/<type> -->` under `app.debug`. Media: one `Media::whereIn` over the field's
`mediaIds()`; links: resolved in one batch as `Blocks::batch()` does for a block. Nothing is queried for a field
without blocks.

- [ ] **Step 1: `BuilderPublicTest`** (red), with a test theme holding `builder/hero.blade.php`
  (`<h2>{{ $title }}</h2>@if($image)<img src="{{ $image->url() }}">@endif`), `builder/faq.blade.php` (loops
  `$items`, prints `{!! $item['answer'] !!}`) and `builder/content/text.blade.php`: blocks come out in stored order;
  `text` uses the field's folder; `$block->first`/`last` are right; a kind without a view prints nothing (the comment
  with debug on); an unknown kind and a malformed item are skipped; a view that throws leaves the others drawn and
  the page 200; a record with no blocks runs **0** queries, one with three images in different blocks **1**
  (`DB::enableQueryLog`); `Hata::builder($entry, 'title')` is empty; the same for a resource's record.
- [ ] **Step 2: Implement `FieldValues` (move the code out of `BlockFields`, which keeps its public API), then
  `BuilderBlocks`, the helper and the directive.** `vendor/bin/pest tests/Feature/PublicSite/BuilderPublicTest.php
  tests/Feature/Blocks` → PASS.
- [ ] **Step 3: `BuilderSearchTest`:** a `LandingType` record whose builder is `searchable()` is found in the admin
  list by a word of a hero title, of a text block and of a nested FAQ answer, and not by a word of an unknown-kind
  block; without `searchable()` it is not; `hata:content-reindex-search` fills it for a record saved before; a
  searchable `Repeater` behaves the same; a `Searchable` resource model the same. Implement what is red.
- [ ] **Step 4: Demo.** waiz: `builder/{hero,text,cards,faq,gallery,cta}.blade.php` and `templates/landing.blade.php`
  with `@hataBuilder($record, 'content')`, markup only, no comments (theme code style); rebuild the theme's CSS; fill
  one landing page in uk and en. Check https://hata.test/<landing> in both languages.
- [ ] **Step 5: Specs** — themes (the `builder/` folder, lookup order, the variables contract, the directive, cost per
  request), blocks (a block type with a `Builder`: `fields` holds the resolved list), forms ("Reading the values",
  "Cost per request", search), content (search). Pint, PHPStan on touched paths.
- [ ] **Step 6: Commit** `Builder: blocks drawn by theme views (@hataBuilder), searchable rows (v0.25.0, task 3)`.

---

### Task 4: Docs, decision, website, release checks (inline, then the final review)

**Files:** `docs/decisions.md` (113), `CLAUDE.md` (index line 113), `docs/theme-guide.md` and `stubs/` theme starter
(a `builder/` example only if the starter shows a `Repeater` today), `website/` guides (forms guide: a "Page from
blocks" walk-through with the landing example; themes guide: `builder/` views), `docs/specs/package.md` (v0.25.0
notes: row action names changed, `canBeNested()` gone, nothing to migrate).

- [ ] **Step 1:** Write decision 113 and the index line; the website guides; the theme guide/starter if it applies.
- [ ] **Step 2:** `npm run build` only if a `resources/js` or `resources/css` file changed in Tasks 1–3; then
  republish in the demo (`php artisan vendor:publish --tag=hata-assets --force`).
- [ ] **Step 3:** `composer test` (Pint, PHPStan, Pest on SQLite), and the MySQL and PostgreSQL suites alongside
  (about 10 minutes). Expected: green on all three.
- [ ] **Step 4:** Final review of the branch (Fable: this touches the form core), fix wave, rerun what the fixes touch.
- [ ] **Step 5:** Owner's browser pass over the demo editor and the landing; then ask for merge, push and tag v0.25.0.
