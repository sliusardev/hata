# Themes and Maintenance as Hata pages, tables of array records, card grids and record actions

Date: 2026-12-12. Status: approved by the owner 2026-12-12. Target release: v0.14.0.

## Why

The owner's goal for the admin (2026-12-11): every screen is built from Hata's own API, "одне спільне для всього",
with no one-off pages. Hata's own pages are the test and the showcase of that API: if Themes cannot be built from
`Hata\Pages\Page`, a site's or a module's page of the same kind cannot either. This is roadmap item 1 of 6 (then
`Tabs`, Users as a resource, Roles as a resource, Site settings as a page). It is done before the first real site,
while breaking changes cost nothing ([[no-compatibility-before-real-sites]]).

Filament 5 is the reference: its names, shapes and behaviour, unless Hata is forced to differ or differing is
clearly better, said where it happens.

## Goals

1. **Tables of records that are not Eloquent rows.** A page's table can show records from an array (files on disk,
   a manifest, an external API): `records()` as in Filament 5's custom data.
2. **Card grid layout** for the shared record table: `contentGrid()` as in Filament, with layout components (`Stack`,
   `Split`) to arrange a card's columns. Any `Page` table and any `Resource` list switches to it in code.
3. **Record actions declared in code** on a `Page` and on a `Resource`: `recordActions()` with an `Action` builder
   (Filament's names), shown in the "⋮" menu by default, or inline as buttons when declared so.
4. **Themes becomes a `Page`** whose cards are drawn by the shared table in grid mode over `records()`, with
   Activate (confirmed), Preview and Settings as record actions. Its callouts and the asset-links card stay as the
   page's own markup around `{{ $this->table }}`.
5. **Maintenance becomes a `Page`** with its own view (no table; its tabs stay as they are until the `Tabs` item).
6. Hata's own pages register through the same `Pages` registry as a site's, so a site can `modify()` or `remove()`
   them as it can any page.

## Non-goals

- `Tabs` as a form layout component (roadmap item 2); Maintenance keeps its hand-made tabs.
- The theme settings page (`themes/{key}`) stays its own Livewire component; only its route name changes. It moves
  onto a `Page` form when `Tabs` exists.
- Modal forms on actions (the later "actions with modals" item): actions here confirm or run, nothing more.
- Table search on pages (pages have none today) and bulk actions on pages.
- `Panel`, `Grid` and `View` layout components, `stackedOnMobile()`, record reordering.

## Anti-goals

- Two record types in site code. A column, filter or action is written once (`fn (Model $record)`) and works for a
  database table and an array table alike (the owner chose this over Filament's `array $record`, see Approaches).
- Any extra query or file read for pages that do not use the new features. A database table costs what it costs now.
- A Themes page that looks worse than today's ([[polished-client-facing-ui]]): the cards keep their look, width,
  screenshot, badges, fallbacks and buttons.
- Records taken from the client: an action's record is always looked up on the server.

## Approaches

The table engine is typed on `Model` throughout (`Column` readers, `RowAction` closures, the list registries,
`partials/admin/lists/records`). Three ways to feed it arrays were weighed:

- **A. Records are arrays, as in Filament 5.** Every column, filter and action accepts `Model|array`. Same API as
  Filament's docs, code copied from them runs unchanged; but every closure of a site or module must handle both kinds,
  extensions added through the registries to someone else's table must know where its records come from, and types
  loosen everywhere. About 4–5 ms faster per 1000 records read (measured, see Cost).
- **B. Arrays wrapped in an unsaved model (chosen by the owner).** The API is Filament's (`records()` returns an array
  keyed by record key, `contentGrid()`, `recordActions()`), but Hata wraps each array of the shown page in a
  `Hata\Tables\Record` (an Eloquent model that is never saved, made by cloning one prototype). Everything typed `Model`
  works unchanged; a column, filter or action is written once for both sources; a page can move from an array to a
  table without touching its columns; a page may give its own `Record` subclass with `$casts` and accessors; PHPStan
  keeps precise types. `$record['name']` works too (`ArrayAccess`). The cost: code copied from Filament's docs typed
  `array $record` fails with a `TypeError`, documented.
- **C. A Sushi-like model over in-memory SQLite.** Rejected: a dependency and a database per request for no gain.

Chosen: **B** (owner, 2026-12-12, after the measurements and the list of pluses and minuses). Deviation from
Filament: the record type (reason above), and Hata sorts, filters and paginates an array itself (Filament leaves it to
the closure) unless the closure returns its own paginator.

## Design

### 1. Records from an array (`Page::records()`)

```php
final class ThemesPage extends Page
{
    /** @return array<string, array<string, mixed>> */
    public function records(): array
    {
        return ['@builtin' => ['name' => ..., 'screenshot' => null, ...], 'aurora' => [...]];
    }
}
```

- `records(): array|Collection|LengthAwarePaginator|null` on `Page`; the default `null` means "the table reads
  `getEloquentQuery()`", as now. A page declares either `$model` + `getEloquentQuery()` or `records()`.
- The array's keys are the records' keys (strings or ints), as in Filament. Each value is an array of attributes.
- **Hata does the rest for an array or a Collection:** filters, then the chosen sort or `defaultSort()`, then the page
  slice (`perPage()`), all on the raw arrays; only the slice is wrapped. Sorting compares the column's raw value
  (`data_get`), nulls last, ties broken by the key (as the database tie-breaker does). `defaultSort()` on a page with
  `records()` defaults to "the array's own order" (no sort) rather than `[key, desc]`.
- **A paginator returned by `records()`** means the page did it all itself (an external API): Hata only wraps its
  items. The page reads the state it needs from its own properties (`$this->sort`, `$this->dir`, `$this->filters`,
  `$this->getPage()`, `$this->perPage()`); no argument injection (Hata's page methods take no arguments elsewhere
  either).
- **Wrapping:** `Hata\Tables\Record extends Model` (no table, `$guarded = []`, key type taken from the array key,
  `exists = false`). One prototype per request is made and cloned per record, then `setRawAttributes($attributes,
  true)` and the key set. `save()`, `update()`, `delete()` and `push()` throw a `LogicException` ("a record of an
  array table cannot be saved; save it where its data comes from"). A page may set `public static string $model` to
  its own subclass of `Record` (for `$casts`, accessors); any other class with `records()` is refused when the page
  registers.
- **Filters on an array:** `SelectFilter` with `options()` keeps records whose value equals the chosen option,
  `TernaryFilter` by truthiness, `DateFilter` by the range on a parsed date; a relation filter (`relationship()`) is
  refused when the page registers ("a relation filter needs a query"). These are the same filter definitions; each kind
  gets a second applier for a collection.
- **Columns on an array:** `TextColumn`, `IconColumn`, `ViewColumn` work as they are (they read `data_get`).
  `counts()` and related attributes (`maker.name`) are refused on an array table; `ImageColumn` is extended below.
- The computed paginator now named `records` on `Page` is renamed `getTableRecords()` (Filament's internal name), so
  `records()` is free for the site's data; `WithRecordTable::tableRecords(Builder …)` stays for a page's own query and
  gets a sibling for arrays (`tableRecordsFrom(array|Collection, …)`), which `getTableRecords()` uses.

### 2. Drawing the table: `{{ $this->table }}`

As `{{ $this->form }}` draws a page's form, `{{ $this->table }}` draws its declared table: filters (and the sort
select in grid mode), rows or cards, record actions, confirmations, pagination and the empty state. The default page
view (`partials/admin/page`) uses it; a page with its own view (Themes) puts it where it wants. `<x-hata::admin.table>`
stays for a page's own query and draws through the same partials.

### 3. Card grid (`contentGrid()`)

```php
public function contentGrid(): array|string|null
{
    return ['md' => 2, 'xl' => 3];   // Filament's form: columns per breakpoint (sm … 2xl, 1–12; one column below)
    // or 'cards'                     // Hata's addition: cards of a fixed width, as many as fit (auto-fill)
}

public function cardWidth(): ?string   // the width of 'cards'; null: the panel's hata.panel.card_width ('22rem')
{
    return null;
}
```

- **The card width is an option (owner, 2026-12-12)**, resolved as the content width is: the page's or resource's
  `cardWidth()`, else `config('hata.panel.card_width')` (published config, default `'22rem'`, today's Themes width),
  so a site changes every fixed-width grid in its config and one page in code. The value is a number with `rem`,
  `px`, `em` or `ch` (it goes into an inline style); anything else is refused with the owner named, as
  `maxContentWidth()` is. The config line is documented in `docs/specs/package.md` and `config/hata.php`.

- On `Page` and `Resource`; `null` (default) keeps the table. The fixed-width form exists because the owner chose
  fixed 22rem theme cards (commit 4d4f261); Filament has no such form. The breakpoint classes are compiled into
  `dist/` (a safelist of `sm:` … `2xl:` `grid-cols-1` … `12`), the fixed width is an inline `grid-template-columns`.
- **A card** draws the table's columns in their order, each on its own line, without labels (a card has no header).
  `Stack::make([...])` and `Split::make([...])` (`Hata\Tables\Columns\Layout\*`, Filament's names; `Split::from('md')`,
  `Stack::space()`, `->grow(false)` on a column) arrange them. Layout components are accepted only with
  `contentGrid()`; in table mode they are refused when the table is built (Filament allows them in rows; Hata keeps
  tables tabular until a case needs it).
- **Sort:** no column headers in grid mode, so a select of the sortable columns and a direction toggle stand in the
  toolbar beside the filters; same `sort`/`dir` in the address.
- **Linking:** the first text column is linked to the record's URL as in a table row (a resource: its edit page).
- **Selection (resources):** the checkbox sits in the card's top-left corner; select-all and the bulk bar as now.
- **Actions:** the "⋮" menu in the card's top-right corner; inline actions (below) in the card's footer, right-aligned.
- **`recordClasses()`** (Filament's name) on `Page` and `Resource`: `Closure(Model): string|array|null` classes for a
  row or a card (Themes: the accent ring of the active theme). Classes a site uses must exist in its own CSS; Hata's
  own are compiled into `dist/`.
- Resource extras in grid mode: the translation chips (`rowBelow`) are drawn under the card's first column, the
  Trash tab and its "Empty the trash" work as in the table.

### 4. Record actions (`recordActions()`)

```php
public function recordActions(): array
{
    return [
        Action::make('settings')->icon('adjustments-horizontal')->button()
            ->url(fn (Model $record): ?string => $record->settings_url)
            ->visible(fn (Model $record): bool => $record->settings_url !== null),
        Action::make('preview')->icon('eye')->button()
            ->action(fn (Model $record) => $this->preview($record->getKey()))
            ->visible(fn (Model $record): bool => $record->previewable),
        Action::make('activate')->button()->color('primary')
            ->requiresConfirmation()->modalHeading(...)->modalDescription(fn (Model $record) => ...)
            ->action(fn (Model $record) => $this->activate($record->getKey()))
            ->visible(fn (Model $record): bool => $record->activatable),
    ];
}
```

- `Hata\Tables\Actions\Action` (Filament's names): `make($name)`, `label()` (default: the owner's
  `hata_pages.<key>.actions.<name>` / `hata_resources.<key>.actions.<name>`, Hata's own pages their `hata::` lines),
  `icon()`, `color()` (`primary`, `danger`, default neutral), `url(Closure)` + `openUrlInNewTab()`,
  `action(Closure)`, `requiresConfirmation()`, `modalHeading()`, `modalDescription()` (string or closure),
  `modalSubmitActionLabel()`, `visible(Closure)` / `hidden(Closure)`, `authorize(string|Closure)`, and the display
  `button()`, `link()`, `iconButton()`.
- **Where it is drawn (decision 35 kept by default):** an action without `button()`/`link()`/`iconButton()` goes into
  the "⋮" menu, after Hata's own; one with them is drawn inline: in a table row before the "⋮" in the last cell, in a
  card in its footer. Filament's default is inline and its dropdown is `ActionGroup`; Hata's default stays the menu
  (decision 35, every table's look), inline is the opt-in.
- **Compiled into the row action registry** under the owner's target (`pages.<key>`, `resources.<key>`), as
  `table()` columns compile into the column registry: so a module adds, reorders or removes a page's or a resource's
  actions with `Hata::rowActions()` as it does a list's today, and the pages get the targets `pages.<key>`. `RowAction`
  gains what it lacks for this: an in-process `Closure` handler beside the class handler, `inline` display, `color`,
  `modalHeading`, a closure description, `hidden`. A closure handler is safe: the page or resource object is rebuilt
  on every request, so the closure never enters Livewire's state.
- **Running one:** the client sends the action's name and the record's key only. The server finds the record (a
  database table: `getEloquentQuery()` by key, so the page's scopes apply; an array table: the full `records()` array
  by key, or the current page when it returned a paginator), checks the page's permission (`GuardsPage`, every
  request), the action's `authorize()` and `visible()` again, then confirms (the shared dialog) or runs it. A record
  that is gone answers with a danger toast, never an exception page; a forged action name answers 404 and an action
  the record does not allow 403, as the lists do today.
- `action()` may return a string (shown as a success toast), redirect (`$this->redirectRoute(...)`), or throw
  `ProtectedActionException`/`ValidationException` (a danger toast), as a `RowAction` handler does now. After it runs
  the table is redrawn (an array table re-reads `records()`).

### 5. `ImageColumn` for a URL

`ImageColumn` takes a media id (as now) or a URL string (`http(s)://…` or a path starting with `/`), drawn as an
`<img>` with `loading="lazy"`. Filament's options that Themes needs, with Filament's names: `imageHeight()`,
`imageWidth()`, `square()`, `circular()`, `defaultImageUrl()`, plus Hata's `placeholder(icon, text)` view when there is
no image (the Themes card shows the swatch icon and "No screenshot"). In a card an image may span the card's width:
`->imageWidth('100%')->extraImgAttributes(['class' => 'aspect-[3/2] object-cover'])` or a Hata shorthand; the builder
picks the smallest API that draws today's Themes card faithfully.

`TextColumn` gains `weight()`, `size()` and `color()` (Filament's names; `color()` for text, the existing per-value
badge colours stay) for card titles and muted lines.

### 6. Themes as a `Page`

- `Hata\Livewire\Admin\ThemesPage extends Page` (it already is a class; the SFC `livewire/admin/themes/index.blade.php`
  goes, the view becomes plain Blade `hata::admin.themes.index`, overridable in `vendor/hata` like any view). `key()`
  `themes`, `title()` `hata::themes.title`, `navigationIcon()` `swatch`, group `administration`, sort 35,
  `permission()` `themes.manage` (registered by Hata's internal permissions; the registry does not register a group).
- `records()`: today's `themes()` computed, with the built-in views as the first record under the key `@builtin`
  (not a valid theme key, so it can never collide). Each record carries what its card shows: `name`, `meta` (version ·
  author), `description`, `screenshot` URL, `active` (badge state), `problem`, `fallbacks`, `settings_url`,
  `previewable`, `activatable`. No sorting, filters or pagination (`perPage()` large enough for every theme).
- `table()`: `ImageColumn::make('screenshot')` (the placeholder for the built-in card is the Hata logo, as now), a
  `Split` of the name and the Active badge, the meta line, the description, and a `ViewColumn` for the problem callout
  or the fallbacks list. `contentGrid()`: `'cards'` (the panel's card width). `recordClasses()`: the accent ring for the active usable theme.
- `recordActions()`: Settings (link button), Preview (button; runs `ThemePreview::start()` as the POST controller does
  now, then the same redirect), Activate (primary button, confirmed, `activate()` as now). The `?activate=<key>` of the
  preview strip still opens Activate's confirmation on load.
- The page's own view: the page header with the content-width toggle, the preview and broken-theme callouts,
  `{{ $this->table }}`, the empty note, and the asset-links card, as today. Everything listed in `docs/specs/themes.md`
  for the Themes page keeps working (activation guard, failures, links, preview), and the page looks the same.

### 7. Maintenance as a `Page`

`Hata\Livewire\Admin\MaintenancePage extends Page`: the logic of the 795-line SFC moves into the class (PHPStan reads
it; decision 32's reason), the markup into plain Blade `hata::admin.maintenance.index`. `key()` `maintenance`,
`title()` `hata::maintenance.title`, icon `wrench-screwdriver`, group `administration`, sort 40, `permission()`
`maintenance.run` (the reserved permission of decision 54 keeps its rules). No table, no form; its tabs, journal
(its own paginated query), log viewer and run POST are unchanged.

### 8. Hata's own pages in the registry, routes and menu

- Hata adds `ThemesPage` and `MaintenancePage` to `Pages` first (before `config('hata.pages')`), so a site's page with
  either key is refused with the existing message, and a site can `Hata::pages()->modify('themes', …)` or
  `remove('maintenance')` (a removed page has no route and no menu item; its permission stays).
- Routes become the pages' routes: `admin.pages.themes`, `admin.pages.maintenance`. The pages' other routes are named
  under the same prefix so `Pages::takenSegments()` ignores them and the menu marks the item current:
  `admin.pages.themes.settings` (`themes/{key}`), `admin.pages.themes.preview.stop` (DELETE, used by the site's
  preview strip; the POST start goes if Preview no longer needs it), `admin.pages.maintenance.run`,
  `admin.pages.maintenance.logs.chunk`. The convention is documented for modules: a page's extra routes are named
  `admin.pages.<key>.*`. Every `route('admin.themes…')`/`route('admin.maintenance…')` in Hata is updated.
- `Pages::RESERVED` loses `themes` and `maintenance` (they are now real pages); the test that checks the list against
  the routes follows.
- The menu items come from the page entries; `HataServiceProvider` no longer adds them by hand. A page's menu item
  marks itself current on `admin.pages.<key>` and `admin.pages.<key>.*`.

## Cost per request

- Database tables, resources and pages without the new methods: unchanged (no extra query, no extra file read;
  `recordActions()` and `contentGrid()` are plain method calls).
- An array table: `records()` once per render (and once more on an action call), sort/filter in memory
  (O(n log n)), wrapping only the page slice by cloning a prototype. Measured on this machine (PHP 8.5): 1000 records
  wrapped in ~0.5 ms; reading attributes ~2.5 µs per two reads, the same as a database table's models. Themes: the
  manifests are read as today; nothing more.
- Grid mode draws no more than a table: one card per record instead of a row. Rendering dominates either way (5000
  cells ≈ 100–250 ms estimated), which is why large per-page counts are discouraged in the docs.
- A record action: one lookup (a keyed query, or a key in the array) plus the action itself.

## Docs (same commits as the code)

- `docs/specs/hata-pages.md`: `records()`, `{{ $this->table }}`, `contentGrid()`, layout components,
  `recordActions()`, `recordClasses()`, extra routes `admin.pages.<key>.*`, Hata's own pages as examples.
- `docs/specs/resources.md`: `contentGrid()`, `recordActions()`, `recordClasses()`.
- `docs/specs/admin-extensions.md`: the targets `pages.<key>`, `RowAction`'s closure handler and inline display.
- `docs/specs/themes.md`, `docs/specs/maintenance.md`: the pages are `Page`s, new route names.
- `docs/specs/forms.md` is untouched; `docs/specs/package.md`: "Renamed in 0.14.0" (route names, `Page::records`
  computed → `getTableRecords()`).
- `docs/decisions.md`: decision 101, "Hata's own admin pages are `Page`s; tables take array records wrapped in an
  unsaved `Record`, a card grid and record actions declared in code" (the owner's choice of B and its reason, the
  deviations from Filament and why, decision 35 kept by default). CLAUDE.md: the index line and the Hata pages bullet.
- The site guide on the docs website follows the specs (synced at build time).

## Tests

Focused per task ([[focused-tests-per-change]]): array records (keys, sort, filters, pagination, paginator
pass-through, refused options, `Record` refuses saving, own `Record` subclass with casts); grid drawing (classes,
cards, sort select, selection, actions placement); record actions (lookup by key on both sources, scopes, visible and
authorize re-checked, forged key and name, confirmation, toasts, registry extension under `pages.<key>`); the existing
Themes and Maintenance tests moved to the new routes and classes and still passing; the menu, registry and reserved
segments. The full suite on the three databases before the release.

### Settled after the builder check

- **Resources in this release (owner, 2026-12-12).** `Resource` gets `contentGrid()`, `recordActions()` and
  `recordClasses()` now, and the resource list (`hata::admin.resources.index`) moves onto the shared table renderer
  (`{{ $this->table }}` and its partials) with its selection, bulk bar, translation chips, tabs and trash, so there is
  one renderer of rows and cards for every table in the admin. The list must keep every behaviour and test it has
  today; this is the largest part of the release.

My calls:

- **Lifecycle of record actions.** As a resource's columns are, a page's and a resource's `recordActions()` are
  compiled into the `RowActions` registry once, when the page or resource registers, from the instance the registry
  keeps; so a module's `add()`, `modify()`, `remove()` and the unmatched-call report work as for columns. When a page's
  action runs, its closures are rebound (`Closure::bind`) to the live Livewire component serving the request, so
  `$this` is that page (its state, `redirectRoute()`, toasts); `visible()`/`hidden()`/`url()` closures are rebound
  the same way when the table is drawn. A resource's closures keep the `Resource` as `$this` (it holds no state). On
  both, an action may return a string (a success toast) or a `RedirectResponse` (followed with `navigate`), or throw
  `ProtectedActionException`/`ValidationException` (a danger toast).
- **Hata's own record actions first.** A resource's `recordActions()` come after Hata's own items (Edit, publish,
  translations, restore, Delete) in the "⋮" menu, ordered from 200 in declaration order; a name that is one of Hata's
  own action keys is refused when the resource registers. Hata's own items are changed only through the registry, as
  today.
- **Hata's own pages and `remove()`/`modify()`.** `remove('themes')` or `remove('maintenance')` removes the page's
  route and menu item only; the pages' extra routes (theme settings, the preview stop that the public preview strip
  posts to, maintenance run and log chunks) are static routes in `routes/admin.php` and stay. The permission of
  Hata's own pages cannot be changed: `modify()` that changes it is refused, because their extra routes are guarded
  by the same fixed abilities and `maintenance.run` is the reserved permission of decision 54. Icon, label, group and
  order can be changed.

## Calls made by me, open to correction

1. `@builtin` as the key of the built-in views' card.
2. Layout components only in grid mode (refused in table mode).
3. `contentGrid()` also takes fixed-width cards (`'cards'`, width from `cardWidth()` or the panel config), to keep the Themes cards as the owner chose them.
4. Record actions stay in the "⋮" menu unless declared `button()`/`link()`/`iconButton()` (decision 35 by default);
   in a card the inline ones sit in the footer, the menu in the top-right corner.
5. `records()` takes no arguments; a page reads its sort, filters and page from its own properties.
6. Routes renamed to `admin.pages.themes*` / `admin.pages.maintenance*`; extra routes of a page named
   `admin.pages.<key>.*` by convention.
7. The Preview POST route is replaced by the action if nothing else uses it; the stop (DELETE) route stays.

## Left to the builder

- The exact Blade structure of a card and the CSS of the grid, within "the Themes page looks as it does today".
- The smallest `ImageColumn` sizing API that draws the full-width 3:2 screenshot (section 5).
- How `{{ $this->table }}` is implemented (an `Htmlable` like the form's, or a view the page includes).
- Whether `getTableRecords()` stays `#[Computed]`.
- The split of the work into tasks.
