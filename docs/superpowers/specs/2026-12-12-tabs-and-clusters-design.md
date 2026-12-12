# Tabs in forms, and clusters of pages

Date: 2026-12-12. Roadmap item 2 (after v0.14.0, roadmap item 1: Hata's own pages are `Hata\Pages\Page`). Target
release: v0.15.0 (minor: renamed routes, a theme-settings behaviour change).

## Intent

The owner wants the whole admin built from Hata's own API, "одне спільне для всього", before the first real site
exists (breaking changes cost nothing now). Today every tabbed screen is drawn by hand: Site settings, a theme's
settings, Maintenance and Blocks each have their own tab markup and their own switching. This project gives Hata two
shared tab mechanisms, both named after Filament's:

1. **`Tabs`/`Tab` inside a form**: a layout component of a form's schema; one form, one Save.
2. **A cluster of pages**: several `Hata\Pages\Page`s grouped under one menu entry and shown as tabs; each tab is a
   page of its own, with its own form or table, permission, address and Save.

The owner decided (2026-12-12): both levels are needed ("і в формі, і на рівні сторінки"); a tab with a form of its
own is a separate page in a group, not several forms in one Livewire component ("ідемо з варіантом групи
сторінок"); a theme's settings become one form with one Save over its tabs ("одна форма з одним Save").

## Goals

- `Tabs`/`Tab` usable in every form built on `Hata\Forms\Form`: a resource's form (`ResourceForm`) and a Hata page's
  `form()`; and in a theme's settings, whose tabs come from the manifest.
- Tabs nest (a `Tabs` inside a `Tab`), hold `Section`s and fields, and can be horizontal or vertical.
- A `Cluster`: a class declaring the menu entry; a page joins it with `cluster()`; the cluster's pages are its tabs.
- Hata's own one-off tabs move onto the shared mechanisms in this project: Maintenance (a cluster of three pages),
  a theme's settings (in-form `Tabs`), Blocks (the shared tab bar, see "Blocks").
- Everything extendable from code: a module adds a page to any cluster (Hata's included) like it adds a page; a
  module's form uses `Tabs` like a site's.

## Non-goals

- Site settings move later, in roadmap item 5 (they become a cluster of pages with forms then). This project only
  makes sure a cluster can carry them: per-page permission, a module adding a page, changed-only saving stays the
  page's own business.
- Content and block types' forms (`ContentType::fields()`) get no `Tabs` (nor `Section`) now: their form is its own
  layout and moves onto the shared form core with roadmap item 6.
- Resources inside a cluster (Filament allows it) are not built now; the design leaves room (`cluster()` on
  `Resource` later).
- No `Wizard`, `Fieldset`, `Grid`.
- No lazy loading of a hidden in-form tab: every tab's fields are in the one form (they must be, for one Save).

## Anti-goals

- A second way to draw tabs. After this project no admin screen draws its own tab bar.
- Extra queries or file reads for a page or form that uses no tabs, and for a cluster page beyond what the page itself
  costs (state the cost per request).
- A user seeing a tab whose page they may not open.

## Constraints

- Filament 5 names for the site-facing API (decision 94, memory): `Tabs::make(?string $label)->tabs([...])`,
  `Tab::make(string $label)->icon()->badge()->badgeColor()->schema([...])`, `Tabs::vertical()`,
  `->activeTab(int)`, `->persistTabInQueryString(?string $key = null)`, `->contained(bool)`; `Cluster` with
  `navigationIcon()`, `navigationGroup()`, `navigationSort()`, `title()`/navigation label, `subNavigationPosition()`
  (`SubNavigationPosition::Top|Start` — Filament's `End` is not built).
  Hata's API is instance methods where `Page` already uses them (`key()`, `title()`, …), so `Page::cluster(): ?string`
  returns the cluster's class, mirroring Filament's `$cluster` property.
- Field methods that do not apply in a place are refused (decision 97, `Field::problemIn(FormPlace)`); `Tabs` follows:
  allowed in `FormPlace::Resource`, `FormPlace::Page`, and in theme settings only through the manifest's tab map
  (a theme declares no `Tabs` object).
- Flux free only (no Pro components). Every new `hata::` key in `en` and `uk`. Specs updated with the code. `dist/`
  rebuilt and committed with any CSS/JS change, then republished in the demo.
- Livewire calls on a `Page` go through `Hata\Pages\BrowserCalls` (allowlist, v0.14.0): any new method a view calls
  on a page must be added there.
- No compatibility shims (memory): renamed routes/keys are renamed everywhere and listed under "Renamed in 0.15.0"
  in `docs/specs/package.md`.

## Approaches considered

For tabs at the page level, where each tab carries a form of its own:

1. **A cluster: each tab is a Hata page, grouped** (chosen). Reuses `Page` entirely (form or table, permission,
   route, `BrowserCalls`, the registries); only the open tab is loaded; per-tab permission is the page's own; a module
   adds a tab by adding a page. Switching is navigation (`wire:navigate`), so tabs share no unsaved state — they save
   separately anyway.
2. **One page with several forms** (Filament 5's page content schema): closest to Filament, but the form core holds
   one form per component (`data`, `$this->form`), so it would be rebuilt for keyed forms, each with its own state,
   validation and Save; and every tab lives in one component, so each would need lazy loading to keep the cost down.
   Rejected: the gain (shared state across tabs) is not wanted.
3. **One page, each tab a nested Livewire component**: lazy by nature, but nesting complicates saving, the
   leave-without-saving guard and tests. Rejected.

For tabs inside a form there was one sensible way (Filament's `Tabs` layout component, switched in the browser).
For a theme's settings: (a) in-form `Tabs`, one Save (chosen by the owner), or (b) keep the per-tab save of
decision 86 with its own markup (rejected: a second tab mechanism).

## Design

### 1. `Tabs` and `Tab` in a form

- Classes `Hata\Forms\Components\Tabs` and `Hata\Forms\Components\Tab`, beside `Section`. Like `Section`, they only
  arrange: a tab's fields are the form's fields as if listed one by one (names unique across the whole form, one
  `data` state, one `rules()`).
- `Tab::schema()` accepts fields, `Section`s and `Tabs` (nesting). `Section` keeps refusing a `Section` inside it,
  but may hold `Tabs`? — **No**: a section holds fields only, as today; tabs hold sections, not the reverse. (Builder's
  call if a real need appears; keep the rule simple.)
- `Tabs` sits in a form's top level, inside a `Tab`, and may be `aside()` like a `Section`? — `aside()` is not offered
  on `Tabs` (the side column is narrow); refused with the usual registration-time message.
- `Form::declaredFields()`/`fields()`/`arrange()` walk the tree (today they walk one level of `Section`). The
  narrowing by `$keep` (a field a user may not see, a module's removal) drops the field from its tab; a tab left with
  no fields is dropped; a `Tabs` left with no tabs is dropped — the same rule a `Section` has today.
- Drawing: one shared partial (`partials/admin/forms/tabs.blade.php`) used by `partials/admin/forms/fields.blade.php`
  wherever a `Tabs` is in the layout. Flux free has no tabs component, so the bar is Hata markup in Flux's look
  (the same look as the cluster's bar, one Blade component `<x-hata::admin.tabs>` for both — see 3). Switching is
  Alpine, no request. Every tab's fields are in the DOM (hidden with `x-show`, not `x-if`, so `wire:model` keeps
  every value for the one Save).
- Horizontal by default; `vertical()` draws the bar as a list on the left from `md` up and as a scrolling row on a
  phone (as Site settings do today).
- `activeTab(int)` (1-based, Filament's) picks the open tab on load; `persistTabInQueryString('key')` keeps the open
  tab in the address (`?key=tab-slug`, via `history.replaceState`, no request), so a reload or a shared link opens it.
  A tab's slug comes from its label (`Str::slug`), or `Tab::make()->id('prices')` when a label repeats.
- Errors: after a failed Save, a tab holding a field with an error shows a red mark (count) on its tab, and the first
  such tab (outer, then inner) opens before `adminForm` scrolls to the first error. The marks are computed while the
  form renders, from the error bag and the form's tree (each field's tab path), and written as data attributes on the
  tabs; Alpine opens the first marked tab on the existing `record-form-invalid` event. That event's payload is not
  changed (content and block forms share it). *(Controller's call.)*
- The open tab survives a Livewire morph (Alpine state on the tabs' root is kept by the morph; the builder proves it
  with a test of a failed Save on a non-first tab). *(Controller's call.)*
- `badge()`/`badgeColor()` on `Tab` (a string, int or closure, e.g. a count).
- Cost: building the tree is code only; a form without `Tabs` draws exactly as today.

### 2. A theme's settings on the shared form

- The manifest stays as it is (`settings` is a list of fields, or a map of tabs `key => [label, icon, fields]`).
  The settings page builds a `Hata\Forms\Form` in `FormPlace::ThemeSettings`: a list → the fields; a map → one
  `Tabs` with a `Tab` per manifest tab (`id` = the manifest key, so `?tab=<key>` keeps working as the persisted
  query key).
- One Save validates and stores every tab's fields (decision 86's "only the open tab" is superseded: a new decision
  says so). The lock-and-merge of `ThemeSettings::put()` stays, so concurrent saves still keep values of fields the
  form did not hold.
- The theme settings page stops drawing its own tab bar and list; the page's own markup keeps what is not the form
  (header, the active/preview notes, the back link).
- The move is complete (the owner, 2026-12-12: "переносимо повністю на спільну форму. Всюди має бути однакове
  АПІ"): the page draws, validates and saves through `Hata\Forms\Form` and `InteractsWithForm`, like a Hata page's
  form; no field markup of its own is left. What the form core lacks today is added to it, for every place where it
  applies, not as a theme-settings special case:
  - **Fields with a value per language** (`translatable()` in theme settings: the stored value is `locale => value`):
    the form core draws one input per content language (the look the theme settings page has today, moved into the
    shared field partials), validates each, and keeps the map in `data`. The same field method gives the same result
    in a Hata page's form (`FormPlace::Page`, stored where the page stores its state). In a resource
    `translatable()` keeps its meaning (a row per language, decision 99), which `problemIn()` already tells apart.
  - Rich text sanitising per field, editor images and media usages for the theme's settings row: the form core's
    existing paths (`dehydrate()`, `editorImageIds()`, `recordMediaUsages()`), with the settings row as the owner
    where today's page records them.
  - `ThemeSettings` keeps the storage: `put()` with its lock and merge, defaults, `get()` for themes. The page reads
    the row into `fill()` and hands `getState()` to `put()`.

### 3. Clusters of pages

- `abstract class Hata\Pages\Cluster`: `key()` (default: from the class name, `MaintenanceCluster` → `maintenance`),
  `title()`, `navigationIcon()`, `navigationGroup()`, `navigationSort()`, `subNavigationPosition()` (default `Top`),
  `maxContentWidth()`/`contentAlignment()` as a page's. A cluster has no permission of its own: it is visible to a
  user who may open at least one of its pages.
- `Page::cluster(): ?string` (default `null`) names the cluster's class. Registering a page whose cluster class is not
  a `Cluster` is refused at registration (`InvalidArgumentException` naming the page), like the other page refusals.
- Clusters need no registry of their own: the `Pages` registry knows each page's cluster; the cluster is instantiated
  once per request when its pages are registered (code only). Its menu entry replaces the pages' own entries: one
  `AdminMenu` item per cluster, current on any of its pages' routes. `navigationSort()` of a page orders the tabs.
- Routes: a page in a cluster is served at `<admin path>/<cluster key>/<page slug>` and keeps its route name
  `admin.pages.<page key>` (page keys stay unique across Hata). `Page::slug()` (Filament's `$slug`) defaults to the
  key; a page in a cluster usually sets a short one (`actions`). Cluster keys and page keys share one space of
  address segments: a cluster's key may be no page's key and no reserved segment, and the reverse.
  *(Controller's call.)* The cluster's own address `<admin path>/<cluster key>`
  redirects to the first tab the user may open (403 when none). A cluster key is checked against `Pages::RESERVED`
  and against page keys, so a cluster and a page never share a segment.
- The tab bar is one Blade component `<x-hata::admin.tabs>` (also used by in-form tabs and Blocks), drawn by the
  cluster page's layout above the page's content (Top) or as a side list (Start); a tab is a link with
  `wire:navigate`, current by route; the tabs a user may not open are not drawn. The page header shows the cluster's
  title with the page's title (as Filament's breadcrumb). A page's own view does nothing to get the bar.
- A page in a cluster takes its menu place from the cluster: its own `navigationGroup()`, `navigationIcon()` and
  `navigationParentItem()` are ignored (documented). The cluster's menu item has the cluster's key
  (`Hata::menu()->modify('maintenance', …)` reaches it). A cluster whose pages the user may open none of has no menu
  item and its address is 403; with exactly one tab the user may open, no tab bar is drawn (the header still shows
  the cluster's title). Width and alignment: the page's own `maxContentWidth()`/`contentAlignment()` win, then the
  cluster's, then the panel config. *(Controller's calls.)*
- Hata's own pages may sit in Hata's own clusters; a module's page may join a Hata cluster (`cluster()` naming it)
  and a site's page too. The own-page lock (v0.14.0: own keys and permissions) applies to the pages and also
  covers their cluster (`modify()` cannot move a Hata page out of or into a cluster); a Hata cluster's key is locked
  like an own page's key (no site page or cluster may take it, also after its pages are removed). *(Controller's
  call.)*
- `hata:page` gains `--cluster=` to write `cluster()` (and `hata:cluster` writes a cluster class into
  `app/Hata/Clusters`) — generators are `hata:` commands (memory).
- Cost: a cluster page costs its page's cost plus drawing the bar from the registry already built (no query; the
  permission checks are `Gate` checks on the user already loaded, one per tab).

### 4. Maintenance as a cluster

- `MaintenanceCluster` (key `maintenance`, icon `wrench-screwdriver`, group `administration`, sort 40) with three
  Hata own pages, three small classes sharing a trait for what they share (the last-run banner, the confirmation
  dialog of a run): keys `maintenance-actions`, `maintenance-journal`, `maintenance-logs`, slugs `actions`,
  `journal`, `logs` (`admin/maintenance/actions`, …); each `permission()` `maintenance.run`. The page key
  `maintenance` disappears (the cluster takes the segment); `admin/maintenance` redirects to the first tab.
  *(Controller's calls.)*
- Kept routes are renamed under their pages: the run `POST admin/maintenance/run` →
  `admin.pages.maintenance-actions.run`, the log chunk → `admin.pages.maintenance-logs.chunk`; the run controller
  redirects to the Actions page (or back when the page was removed, as now).
- The reserved permission, the run journal, the log viewer and every existing assertion stay; tests move to the new
  routes.

### 5. Blocks

- The Blocks page's two tabs (All blocks `hata::admin.blocks.index`, Positions `hata::admin.blocks.positions`) are
  Livewire SFC pages built on the content list engine, not Hata pages; making them pages belongs with roadmap item 6.
  In this project they draw their tab bar with `<x-hata::admin.tabs>` (the same markup and look), so no admin screen
  keeps its own tab markup.

## What is left to the builder

- How the per-language inputs are laid out in the shared partials (start from today's theme settings look).
- The exact Alpine shape of the tab state, the slug rule for labels with non-Latin letters (Ukrainian labels: use the
  tab's index when the slug comes out empty, or require `id()`), and where the error marks are computed.
- The split of `MaintenancePage` into three pages and their shared code.
- Whether the side-list (`Start`) cluster bar reuses the vertical in-form tabs' markup (preferred) or the Site
  settings' current `flux:navlist` look.
- Test files and their names; every new behaviour above has a test (nesting, narrowing, error marks, persisted tab,
  a cluster's menu entry and redirect, hidden tabs without permission, a module's page joining a Hata cluster, the
  refusals).

## Docs

- A new decision (102): tabs in forms and clusters of pages, the owner's choices above, decision 86's per-tab save
  superseded for a theme's settings, the Filament names and the deviations (`Start`/`Top` only; instance methods).
- Specs: `docs/specs/forms.md` (Tabs/Tab; the "not yet in Hata" table loses `Tabs`), `hata-pages.md` (clusters),
  `themes.md` (settings: one Save), `maintenance.md` (the cluster), `blocks.md` (shared tab bar), `admin-menu.md`
  (cluster entries), `package.md` ("Renamed in 0.15.0", `hata:cluster`, `hata:page --cluster`); CLAUDE.md's index
  and bullets.
