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
