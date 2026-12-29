# Admin extension points

> The admin address is `config('hata.panel.path')`; `/admin` stands for it. Design: `docs/superpowers/specs/2026-11-25-admin-extension-points-design.md`; the reasons are decision 81 in `docs/decisions.md`.

A site or a module adds, reorders, changes and hides parts of the admin **without editing or overriding a Hata file**, so `composer update` keeps bringing fixes. Hata's own parts are registered through the same API, so a site can reorder or hide any of them by key.

Release 1 (v0.4.0) covers four registries: the sidebar menu, the desktop top bar, the dashboard widgets and the site
settings sections (since v0.17.0 the settings sections are pages of a cluster, see "Settings pages"). Release 2 (v0.5.0) adds five **targeted** registries (list columns, list filters, row actions (record actions since v0.30.0), bulk
actions and form cards, see "Targets") and the content type's `without()`. Release 3 (v0.9.0) adds the targets
`resources.*` and `resources.<key>` of the resources ([resources](resources.md)), the registry of Hata pages
([hata-pages](hata-pages.md)), information cards and the form area `top`, and one entry point, `Hata::`. Admin assets
(`AdminAssets`) stay as they were. The public pages of resources (v0.13.0, decision 100) bring the same style to the
public site: a registry of public sources and two targeted registries of hooks ("Public pages: sources", "Public pages:
view data and head", "Public pages: events").

## The shared base

`Hata\Support\Admin\Registry\Registry` is the base of every registry (`AdminMenu`, `AdminTopbar`, `DashboardWidgets`, `Channels`); each is a singleton. Entries are `final readonly` classes implementing `Hata\Support\Admin\Registry\Entry` (`key`, `order`, `permission`) and using `HasChanges`, which gives `with(...)`: a copy with some constructor arguments changed.

| Method | Meaning |
|---|---|
| `add($entry)` | Adds an entry. The same key replaces the earlier entry and keeps its place among equal orders. |
| `remove($key)` | Hides the key for good, whether its entry is added before or after the call (Hata's, a module's or a lazy one). To replace an entry, `add()` one with the same key. |
| `modify($key, fn ($entry) => $entry->with(...))` | Changes an entry. Applied when the registry is read, in the order the calls were made, so it may precede the `add()` of the entry. |
| `has($key)`, `find($key)` | Whether the key is registered and not removed; the entry with its modifications, or null. |
| `all()` | Every valid entry by `order`, ties in insertion order, removals and modifications applied. |
| `entriesFor($user)` | `all()` limited to what the user may see (the top bar and the dashboard wrap it as `for($user)`; the menu's `for($user)` returns its groups instead). |

```php
Hata::menu()->modify('pages.media', fn (AdminMenuItem $item) => $item->with(order: 5));
Hata::dashboard()->remove('recent-changes');
```

**Permission.** `null` means everyone who reaches the page; a string is a gate ability (`Gate::forUser($user)`); a `Closure(HataUser): bool` decides itself (an entry of a list or a form registry also receives the list's or form's context as the closure's last argument; see Lists and Form cards). Hata's admin menu items also need `admin.access`; a module's should too.

**Order.** An integer; lower comes first, ties keep insertion order. Hata's own entries use steps of 10 (the tables below), so a site slots between them with `15`.

**Keys.** Lowercase letters and digits joined by hyphens or dots (`^[a-z0-9]+([.-][a-z0-9]+)*$`); a module prefixes its keys (`shop-orders`). Two registries widen this: admin menu items also allow underscores and hyphens anywhere in a segment (`[a-z0-9_-]+` joined by dots), because content type keys have that alphabet (`content.<type>`); a page's key (settings pages included) stays hyphens-only, because it is part of its address.

**`modify()` and `remove()` of a key that is not there are skipped, never a mistake.** Some entries exist only at read time and depend on data (a content type switched off in the settings has no menu item; a lazy provider may add nothing). `php artisan hata:admin` lists every call that matched nothing, so a typo is still easy to find.

**Registration mistakes** (a bad key, an undefined route, a component Livewire cannot resolve, a column span that is not allowed, a widget position or side that is unknown, an item in an undeclared menu group) throw a `LogicException` naming the registry and the key in `local` and `testing`, so a module's own tests catch them. Elsewhere the entry is left out and one warning per message per process is logged. The menu checks the routes of every item, not only of those the user sees, so a mistake shows to the developer whoever is signed in.

A `modify()` closure must return an entry of the same class with the same key (`$entry->with(...)` does). Anything else (another key, null, another type) is a registration mistake: it throws in `local` and `testing`; elsewhere the entry stays as it was and one warning is logged ("left unchanged").

**No work at boot.** Registering stores objects; nothing (routes, components, translations) is resolved until a page reads the registry, and the registries make no queries.

**Provider order.** `HataServiceProvider::register()` registers Hata's own entries in an application `booting` callback, which runs before any provider's `boot()`. A site's or module's `boot()` therefore always meets Hata's entries, and `remove()` and `modify()` work in any call order.

## `Hata::` and the site's provider

`Hata\Hata` is the one entry point: a plain class with static methods that resolve the singletons (not a facade, so
PHPStan and the IDE see the real types): `Hata::menu()`, `Hata::topbar()`, `Hata::dashboard()`,
`Hata::pages()` (the Hata pages, settings pages too), `Hata::resources()` (the resources, for a module), `Hata::assets()`,
`Hata::publicSources()` (the public sources), `Hata::channels()` (the ways messages leave the site, also listed in `hata.channels.classes`, [channels](channels.md)), `Hata::payments()` (the payment services, also listed in `hata.payments.providers`, [payments](payments.md)), `Hata::outbox()` (the messages the site writes, [outbox](outbox.md)), `Hata::panel($id)`, `Hata::panels()` and `Hata::currentPanel()` (the
panels, [panels](panels.md)) and, aimed at a target, `Hata::columns($targets)`,
`Hata::filters($targets)`, `Hata::tabs($targets)` (a list's tabs), `Hata::recordActions($targets)`,
`Hata::bulkActions($targets)`, `Hata::toolbarActions($targets)`, `Hata::headerActions($targets, ?$page)`, `Hata::formActions($targets)` (v0.30.0, "Actions" below), `Hata::formCards($targets)` and `Hata::widgets($targets)` (header and footer widgets of any admin screen, [widgets](widgets.md));
`Hata::relations('<resource key>')` adds a relation manager (a class or a `RelationGroup`) to any resource's edit page
with `->add(OrdersRelationManager::class)` and removes one by its relationship with `->remove('orders')`, after the
resource's own `getRelations()`; the result is checked when the resource is first found ([resources](resources.md),
"Relation managers");
for the public pages `Hata::publicViewData()` and `Hata::publicMeta()`, aimed with `on($targets)`.
`Hata::menu()`, `topbar()`, `dashboard()` and `assets()` are the admin panel's; another panel's are
`Hata::panel('<id>')->menu()` etc., or `$panel->menu()` in its provider's `boot()`. `Hata::resources()` and
`Hata::pages()` are the global definitions; a registration there appears in the admin ([panels](panels.md)).
`app(AdminMenu::class)` and the other container spellings keep working. Before v0.9.0 these methods lived on another
class (`docs/specs/package.md`, "Renamed in 0.9.0"; decision 91).

`php artisan hata:install` writes `app/Providers/HataProvider.php` from `stubs/hata-provider.stub` and lists it in `bootstrap/providers.php`. It is the site's file: its `boot()` starts with one active line, `Hata::assets()->add('build', ['resources/css/admin.css'])` (the site's own admin CSS, [widgets](widgets.md), "Your own classes in the admin"; since v0.27.0), and every other example is commented out (the menu, the top bar, `Hata::dashboard()->add(…)` and `->remove('recent-changes')`, `Hata::widgets('resources.users')->add(WidgetEntry::make(…))` and `->footer()`, the lists, the form cards, …); the installer never overwrites it, and Hata never changes it again. The stub imports the classes its examples use; Pint may remove the imports while every example is commented out. A site installed before v0.4.0 runs `php artisan hata:install` again (it skips what is done) or copies the stub. A module registers in its own provider's `boot()` the same way.

**`php artisan hata:admin`** prints the plugins of each panel that has any ([panels](panels.md), "Plugins") and, per registry, what is registered (key, order, permission, the route or component),
the entries that were left out with their problem, and the `modify()` and `remove()` calls that matched nothing
("Unmatched:"). For each targeted registry it prints one table per target that received a call (`List columns [resources.users]`,
`List columns [content.posts]`, `Form cards [profile]`, …), listing what that list or form resolves, Hata's own entries
included, so a site sees what a narrower target inherited from `content.*`. It also lists the refused `modify()` results
("Unchanged:"). The public side is listed the same way: "Public sources" (each source's key, order and its bases in the
default language, `/` for the root), "Channels" (each type with its class) and one table per target that received a call for `Public view data [<target>]` and
`Public head [<target>]`; a registered resource's own target is shown under its name in the Resources block, with its
list and form registries. It is read-only, never throws (a check that fails is listed under "Left out:") and logs
nothing. It does not yet mark which entries a `modify()` or `remove()` changed (planned). Known gap: it does not report
an admin menu item in an undeclared group or under a missing parent; those show up when the menu is built. A target
nobody called is not listed, so Hata's own `content.*` columns are what a fresh site sees (the users list's columns are `UserResource::table()`, listed under its resource).

**`php artisan hata:widget Orders [--stats|--chart|--table|--notice] [--resource=key]`** writes `app/Hata/Widgets/OrdersWidget.php` (and, for a plain widget, `resources/views/hata/widgets/orders.blade.php`; never over an existing file) and prints the line to add to `HataProvider` or to the resource ([widgets](widgets.md), "The generator"). It does not edit the provider: a printed line is easier to place by hand than a generated edit is to review. It replaced `hata:dashboard-widget` in v0.27.0, with no alias.

## Menu

Details, `AdminMenuItem` and the group API: `docs/specs/admin-menu.md`. Hata's own keys:

| Kind | Key | Order | Notes |
|---|---|---|---|
| Group | `platform` | 10 | |
| Group | `content` | 100 | collapsible |
| Group | `forms` | 150 | collapsible |
| Group | `administration` | 200 | collapsible |
| Group | `account` | 300 | |
| Group | `data` | 700 | collapsible, label "Data"; shown only when it has items (registered by `ResourcesServiceProvider`) |
| Item | `dashboard` | 100 (default) | group `platform` |
| Item | `content.<type>` | 100, 101, … by registry order | group `content`, lazy; taxonomies are nested under their type; never a block type |
| Item | `blocks` | 800 (`BlocksCluster::navigationSort()`) | group `content`, lazy, no children: the entry of Hata's own Blocks cluster ([blocks](blocks.md), "Admin"); shown to those who may open one of its tabs; route `admin.clusters.blocks` (the redirect to All blocks or Positions); current on both tabs and on block forms (`BlocksResource::activatesClusterMenu()`) |
| Item | `pages.media` | 900 | group `content`, lazy: the media library is Hata's own Hata page ([media](media.md)), current on crop and the two batch pages too |
| Group | `messaging` | 160 | collapsible, "Messages and channels" |
| Item | `forms` / `form-messages` | 10 / 20 | group `forms` |
| Group | `payments` | 155 | collapsible, "Payments" |
| Item | `payments` / `payment-gateways` | 10 / 20 | group `payments` |
| Item | `channels` | 20 | group `messaging` |
| Item | `users` / `roles` / `redirects` / `settings` | 10 / 20 / 25 / 30 | group `administration` |
| Item | `pages.features` | 32 | group `administration`, lazy: Hata's own Hata page ([features](features.md)), there once a feature is declared |
| Item | `pages.themes` / `maintenance` | 35 / 40 | group `administration`, lazy: the Themes page is Hata's own Hata page, current on `admin.pages.themes.*`; `maintenance` is the menu entry of Hata's own Maintenance cluster (its three pages, [hata-pages](hata-pages.md)), current on its pages |
| Item | `profile` | 10 | group `account` |
| Item | `resources.<key>` | the resource's `navigationSort()` (100) | group `data` by default, lazy; one per resource ([resources](resources.md)) |
| Item | `pages.<key>` | the page's `navigationSort()` (100) | group `data` by default, lazy; one per Hata page ([hata-pages](hata-pages.md)) |

**Collapsible groups.** A group registered with `collapsible: true` folds in the sidebar. The open and closed state is kept per browser in `localStorage` under `hata.menu.collapsed` (a list of group keys) and is applied by an inline script before the first paint, so there is no flash. The group that holds the current page is always open. Cost: none on the server.

## Top bar

Desktop only (`lg` and up): a bar across the top of the content area, the height of the sidebar header. On a phone its items are not shown (a second header row would cost space), and "View site" stays at the bottom of the sidebar there. That mobile link is fixed markup, not a registry entry, so `Hata::topbar()->remove('view-site')` affects the desktop bar only. The bar and the mobile header are one header element: the items show from `lg`, the menu toggle and the user menu below it, and a panel's bell ([notifications](notifications.md)) at every size, after the spacer and before the `end` items. A bar with no visible item and no bell is not drawn on the desktop at all. Its items are plain links (no `wire:navigate`), so a link may leave the admin.

`TopbarItem` entries, two kinds:

- `TopbarItem::link($key, $label, $icon, route: '', routeParameters: [], url: null, newTab: false, permission: null, order: 100, side: 'end', localized: false)`: a ghost button with the icon and the label (`$label` is a translation key or a plain string). It points to a route (built with `route()`, never by hand) or to a plain `url`. With `localized: true` the route is a public one registered with `Route::localized()`, built with `ContentLocales::route()` in the default content language (with its prefix while the site's addresses carry it), as Hata's own `view-site` item is, so it never lands on a redirect.
- `TopbarItem::component($key, $component, permission: null, order: 100, side: 'end')`: a Blade component name rendered with no attributes but a `wire:key` (`'shop::topbar-cart-status'`). Something that needs live data is a Livewire component placed inside that Blade component, at its own cost.

`side` is `start` or `end`; items are ordered within each side. A link with neither a route nor a url, an undefined route and an unknown side are registration mistakes. No query.

| Key | Order | Side | What |
|---|---|---|---|
| `view-site` | 100 | end | the public site (route `home`), opens in a new tab |

## Content width and alignment

The central area of every admin page (its header, table or form and their cards; never the sidebar or the top bar)
has a width and an alignment (decision 93). Two settings, the more specific one winning:

| Level | Width | Alignment | Applies to |
|---|---|---|---|
| a resource, a content type, a page | `maxContentWidth()` | `contentAlignment()` | its list, create and edit pages (a resource's replaced pages too); a page's own view |
| the panel | `hata.panel.max_content_width` | `hata.panel.content_alignment` | every admin page, Hata's own (dashboard, users, roles, site settings, media, themes, maintenance, blocks) included |
| the page itself | its own width | `left` | when neither sets one |

- **Width:** `'full'` or one of `'3xl'`, `'4xl'`, `'5xl'`, `'6xl'`, `'7xl'`, `'screen-2xl'` (Tailwind's max-widths,
  written out as classes in `Hata\Support\Admin\ContentWidth::SIZES`, so the build keeps them). Null (the methods'
  and the config's default) means "the next level's". A page's own width is today's: a list full, a two-column form
  (a content form; a resource's form with a side column) `7xl`, a one-column resource form `3xl`, a Hata page as it
  was (a user form `3xl`, as every resource form without a side column, a role form `3xl`, Site settings `5xl`, Themes `7xl`, …).
- **Alignment:** `'left'` (as before) or `'center'`.
- **Mistakes:** any other value throws an `InvalidArgumentException` when the page renders, naming its source: "The
  config value hata.panel.max_content_width is [8xl]: use 'full' or one of '3xl', …", "The resource [equipment]
  contentAlignment() is [right]: use 'left' or 'center'."
- **The toggle:** a small icon button in the page header, before the header actions (`<x-hata::admin.page-header>`
  draws it; `:width-toggle="false"` leaves it out), cycles **left → center → full** with a tooltip naming the state
  and the next one. Its accessible name tells the state ("Page width: Centered. Click for full width",
  `hata::common.content_width.label`): the button holds one `sr-only` text per state and the same CSS that picks the
  icon hides all but the current one, so the name follows the state without a script (an `aria-label` set from JS
  would be morphed back by a Livewire update). The choice is kept in the browser's `localStorage` under
  `hata.content-width.<section>`, one per section: `resources.<key>`, `content.<type>`, `pages.<key>`, and Hata's own
  `dashboard`, `users`, `roles`, `settings`, `media`, `themes`, `maintenance`, `blocks` (a section's list and forms
  share it; a block type's create and edit forms use `blocks`, All blocks', while still taking the block type's
  own `maxContentWidth()` and `contentAlignment()`). With nothing stored the page starts in the state its settings
  give: `full` when the resolved width is `'full'`, else the resolved alignment.
- **What each state draws:** the area always carries one bound class, `max-w-<size>`. The size is the resolved width
  when that is a size; when the resolved width is `'full'`, it is the page's own width (a form's `7xl` or `3xl`, a
  Hata page's own), or `7xl` for a page that is full by its nature (a list, the dashboard, media). `left` keeps the
  area at that bound against the left edge; `center` keeps the bound and adds `margin-inline: auto`; `full` removes
  the bound (`max-width: none`), and that of a column marked `data-content-grow` inside it (`resources/css/app.css`).
  So `'full'` in code only changes the starting state: toggled to left or center, such a page takes its own width.
- **Full on a two-column form:** the main column grows; the side column keeps its `20rem`. A column inside the area
  marked `data-content-grow` (the Site settings and theme settings forms) loses its own bound too.
- **No flicker, no request:** `<x-hata::admin.content>` draws the area with its bound class and the data attributes
  `data-content-width` (the storage key) and `data-content-width-default` (the starting state), and an inline script
  inside it sets `data-hata-content` on `<html>` from `localStorage` before the page is painted (on `<html>`, so a
  Livewire update of the page never resets it); `resources/css/app.css` centres the area or lifts its bound from
  that attribute and shows the toggle's icon and tooltip line for the state. The click is `resources/js/content-width.js`.
  No query, no Livewire round trip.
- **A page with its own markup** (a page's `render()`, a resource's replaced page) wraps it in
  `<x-hata::admin.content :width="$this->contentWidth()">` (a `Page`) or `:width="$resource->contentWidth()"` (with
  the page's own width as the argument: `$resource->contentWidth('7xl')`), and puts `<x-hata::admin.content-width-toggle />`
  in its header when it does not use `<x-hata::admin.page-header>`. `<x-hata::admin.content section="reports"
  natural="5xl">` follows the panel's settings alone. One of `width` and `section` is required: without either the
  area throws an `InvalidArgumentException` (inside the view's exception), since it would have no key to keep the
  choice under.
- **Cost:** reading two config values and the declaring object's two methods per page render; no query.

## Dashboard widgets

The dashboard is a Hata page (`Hata\Pages\Dashboard`) since v0.27.0, and widgets are drawn on every admin screen:
the widget base, the ready kinds (stats, chart, table, notice), the dashboard, its filters and its replacement per
panel, header and footer widgets, `Hata::widgets()`, the generator `hata:widget` and the site's own admin CSS are in
[widgets](widgets.md). `Hata::dashboard()` stays a registry on the shared base (above): its entries are
`Hata\Widgets\DashboardWidget`, added as an entry or by class (`Hata::dashboard()->add(OrdersWidget::class)`), and
Hata's own are `content` and `recent-changes` ([widgets](widgets.md), "The dashboard registry").

## Drag to reorder

One drag for every list whose order the server keeps (decision 114): the menu editor's tree (with levels), the rows of
a `Repeater`, a `Builder` and a relationship `Repeater` ([forms](forms.md), "Reordering rows") and the blocks of a
position ([blocks](blocks.md), "Positions"). It was built from the menu editor's drag, which now runs on it unchanged.

- **The core** is `resources/js/sortable-core.js`, a chunk of its own, imported by the first such list that starts on
  the page: a page without one never loads it. A press on a row's handle becomes a drag after 5 px; the row (with
  levels, the item with its children) is lifted out, a copy of its bar follows the pointer (`[data-ghost-title]`, and
  optionally `[data-ghost-leads]`, `[data-ghost-count]`) and a dashed place of its height shows where it lands; with
  levels the pointer's shift right or left picks the level within the neighbours and the depth limit; the page scrolls
  near the window's edge; Escape puts everything back; right to left is followed. The browser never reorders the list:
  the drop is handed to the component (`sorted({id, from, to, parent, position})`), which asks the server, and the list
  is put back as drawn, so the answer finds its own markup. A drop is dropped when Livewire redrew the list during the
  drag (its row, its place or another row is no longer in the page): the indexes counted are no longer the ones on
  screen. A failed import of the chunk is forgotten, so the next press loads it again.
- **`resources/js/sortable.js`** exports `sortable(options)`, the part a component spreads into its own data
  (`sortOptions`, `sorting`, `sorter`, `sortPending`, `sortInit()` that loads the core and `sortDestroy()`, which the
  component's own `init()` and `destroy()` call, named apart so a component with its own `init()` keeps both,
  `dragStart($event)`, `dragCancel()`, `sortSent(request)`, which holds every new drag until the drop's `$wire`
  request is answered, and `sorted()`; options `row` (`[data-sort-row]`), `title` (`[data-sort-title]`), `leads`, `levels` (false), `maxDepth`),
  and `sortableRows({action, args = [], byId = false, mount, context, ...options})`, the component of a flat list,
  registered as Alpine data `sortableRows` (`app.js`, with its `init()` and `destroy()`): the drop calls
  `$wire[action](...args, from, to)`, or with `byId` `$wire[action](...args, id, to)` (the row's `data-id`), or with
  `mount` mounts that runner action, `$wire.mountAction(mount, {item, position: to}, context)`, through `sortSent()`.
  Hata's lists: `sortableRows({mount: 'reorder', context: {placement: 'field', form: 'data', path}, byId: true})` (a
  form list, by the row's `_key`), `sortableRows({mount: 'reorder', context})` (a relationship `Repeater`, by index),
  `sortableRows({action: 'moveTo', args:
  [position], byId: true})`; the menu editor spreads `sortable({row: '[data-menu-row]', title: '[data-menu-title]',
  leads: '[data-menu-leads]', levels: true, maxDepth})` and loads the core only for an editable tree (`reorders`).
- **The markup.** Inside the component: the list `x-ref="list"` with the rows as its direct children (`data-sort-row`,
  `data-sort-title` on the row's heading, `data-id` for `byId`, `data-level` with levels, and the class
  `data-[dragging]:hidden`), the templates `@include('hata::partials.admin.sortable.templates', ['leads' => false,
  'count' => false, 'tag' => 'div'])` (the dashed place and the ghost; every parameter given, since an include sees its
  parent's variables) and on each row's handle `@include('hata::partials.admin.sortable.handle', ['test' => …,
  'handleLabel' => …])` (a button with `x-on:pointerdown="dragStart($event)"`, `touch-none`, its accessible name
  `handleLabel` or "Drag to move", `hata::content.form.menu.drag`; the keyboard below). Keep up and down buttons beside it for phones, calling the
  same server action. Draw the component and the handles only where something can move (two rows or more, an
  editable form), and key the list's element by that (`wire:key="…-{{ $reorders ? 'sortable' : 'still' }}"`), so a
  second row added makes the list anew and its component starts.
- **The keyboard and screen readers**, in every drag list (the menu editor, rows, relationship rows, Positions,
  `sortableTree`). On the focused handle (`x-on:keydown="dragKey($event)"`, `x-on:blur="dragBlur()"`, thin stubs in
  the main bundle that hand the key to the lazy chunk's `keyPress()` / `keyBlur()`; before the chunk is loaded a key
  only loads it) Enter or Space takes the item up (what a screen reader's browse mode sends), and so does the first
  arrow, which also moves it (`keyGrab()`: the item stays in sight, ringed by `[data-sort-grabbed]`, so the focus
  stays; during a pointer drag the keys do nothing). The arrows move a thin marked place by a row (`keyStep()`,
  scrolled into view), in a tree right and left change its level (mirrored right to left) within the same rules as a
  drag; Enter or Space drops it (`keyDrop()`, which hands the move to `sorted()` as a drop does), Escape or leaving the
  handle puts it back, and so does a Livewire morph of the component (its `morphed` hook: the rows the move was
  counted on are gone). Once the server answers any drop, by the keyboard or the pointer, the focus returns to the
  moved item's handle (`sortRefocus({id, to})`: by its `data-id`, else its new index; a page that moves an item itself
  calls it too, as Positions' undo does). The handle carries `aria-roledescription`
  (`hata::common.sortable.handle`) and `aria-describedby` = the list's `sortHelpId`, and the templates partial draws
  the list's instructions (`hata::common.sortable.help`, `help_tree` for a tree) and its live region
  (`x-ref="sortLive"`, `role="status"`, `aria-live="polite"`), whose lines (`grabbed`, `position*`, `moved*`,
  `cancelled` of `hata::common.sortable`) are its `data-*`, filled in by `sortable.js`. No query and no request until
  the drop; a module's list gets it from the two partials.
- **A module's list.** A module's own Livewire page orders a flat list with `x-data="sortableRows({action: 'moveItem'})"`
  (or `byId: true`) and the two partials above; its server action moves the row and checks access as any action does.
- **A module's tree.** `sortableTree({action, args = [], maxDepth = 3, ...options})`, registered as Alpine data
  `sortableTree` (`app.js`), is the menu editor's drag with levels on, as a component of its own (the menu editor is
  unchanged: it spreads `sortable()` itself). Options: `action`, the page's method; `args`, the values passed before
  the drop's own; `maxDepth`, the deepest level (1 is the top); `row`, `title`, `leads` as for `sortable()`. The rows
  are one flat list in tree order, each with its level and its children right after it; a row is lifted with its
  children, the pointer's shift picks its level, and the drop calls `$wire[action](...args, id, parent, position)`:
  `id` the row's `data-id`, `parent` the `data-id` of its new parent (`''` for the top level), `position` its index
  among that parent's children, counted without the item (the menu editor's `placeMenuItem()`). The server moves the
  item with its children, refuses a move under itself or its own descendants (a forged request) and checks the depth
  and access; the list is then redrawn from the answer.

  ```blade
  <div x-data="sortableTree({ action: 'placeCategory', maxDepth: 3 })">
      @include('hata::partials.admin.sortable.templates', ['leads' => false, 'count' => true, 'tag' => 'div'])
      <div x-ref="list">
          @foreach ($rows as $row) {{-- the tree flattened in order: id, title, level --}}
              <div wire:key="category-{{ $row['id'] }}" data-sort-row data-id="{{ $row['id'] }}"
                   data-level="{{ $row['level'] }}" class="flex items-center data-[dragging]:hidden"
                   style="margin-inline-start: calc({{ $row['level'] - 1 }} * var(--sort-indent, 1.75rem))">
                  @include('hata::partials.admin.sortable.handle', ['test' => 'category-handle', 'handleLabel' => null])
                  <span data-sort-title>{{ $row['title'] }}</span>
              </div>
          @endforeach
      </div>
  </div>
  ```

  ```php
  public function placeCategory(string $id, string $parent, int $position): void
  {
      // authorize; refuse $parent === $id or a descendant of $id; check the depth;
      // then set the parent and renumber the parent's children with $id at $position
  }
  ```

  With `count => true` the ghost shows how many items travel with the row. The indent per level is
  `var(--sort-indent, 1.75rem)`: a deep tree sets `--sort-indent` on the list (any length; with `class="@container"`
  on the list a `cqi` formula such as the menu editor's `clamp(0.75rem, calc((100cqi - 14rem) / (depth - 1)),
  1.75rem)`), and the drag measures that step when it lifts a row, so the pointer's shift per level is the step drawn. The fixture in
  `tests/Feature/Admin/SortableTreeTest.php` is a working example.
- **Cost.** No query and no request of its own: one small script, lazy, and the server action the buttons already call.

## Settings pages

Site settings are a cluster of pages (`Hata\Pages\SettingsCluster`, decision 105), so there is no registry of their own and no `Hata::settings()`: a settings tab is a page on the pages registry (`Hata::pages()`, [hata-pages](hata-pages.md)). A site or module adds a tab with a `Hata\Pages\SettingsPage` listed in `config/hata.php` -> `pages` or added with `Hata::pages()->add()`; the page contract and a worked example (the fixture `tests/fixtures/ShopSettingsPage.php`) are in [package](package.md#adding-a-settings-section), the saving rules in [site-settings](site-settings.md). Hata's own tabs are changed as any page: `Hata::pages()->remove('mail-settings')`, or `modify()` for the entry's order (their permission and cluster are locked).

```php
Hata::pages()->add(ShopSettingsPage::class);                                    // a new tab, key shop-settings
Hata::pages()->remove('mail-settings');                                          // hide Hata's Email tab
Hata::pages()->modify('media-settings', fn ($entry) => $entry->with(order: 5));  // move it up
```

| Key | Order |
|---|---|
| `site-settings` | 10 |
| `languages-settings` | 20 |
| `content-types-settings` | 30 |
| `access-settings` | 40 |
| `mail-settings` | 50 |
| `appearance-settings` | 60 |
| `media-settings` | 70 |

## Tests

`tests/Feature/Admin/` holds the base and the targeted base (`Registry/`), the menu, the top bar, `Lists/` (columns, filters, a module's record and bulk actions, `AssertsListQueries` itself) and `Forms/` (entry and user form cards, `FormExtensions`); the profile and registration cards are in `tests/Feature/Settings/ProfileCardsTest.php` and `tests/Feature/Auth/RegistrationCardsTest.php`, the type's parts in `tests/Feature/Content/ContentTypePartsTest.php`, the list tabs (`Hata::tabs()`) in `tests/Feature/Tables/ListTabsTest.php` and `tests/Feature/Pages/PageTabsTest.php`, the dashboard and Hata's widgets in `tests/Feature/Widgets/`, the information cards in `tests/Feature/Admin/Forms/InfoCardsTest.php`, a resource's extensions in `tests/Feature/Resources/`; the installer's provider step, whose test checks that every class the stub imports exists and that the stub with its examples uncommented is valid PHP, is in `tests/Feature/Install/`. A module tests its own registrations the same way: a mistake in a registration throws in `testing`, and a list's cost is asserted with `AssertsListQueries` (below).

## Targets (release 2)

A **targeted** registry (`Hata\Support\Admin\Registry\TargetedRegistry`) holds entries aimed at a list or a form instead of one admin-wide list. `Hata::columns('content.posts')` returns a `TargetScope` whose `add()`, `remove()` and `modify()` are recorded for that target (the scope returns itself, so calls chain); an array of targets records each call for every one of them.

| Target | Aims at |
|---|---|
| `profile` | the signed-in user's profile page, `/settings/profile` ([account](account.md); form cards only in practice, drawn in the card frame) |
| `register` | the registration form (form cards only in practice) |
| `content.*` | every content list and entry form |
| `content.@records` | the lists and forms of ordinary types (records with addresses: pages, posts, a site's own types) |
| `content.@taxonomies` | the lists and forms of taxonomies |
| `content.@blocks` | All blocks (`BlocksResource`, every block type in one list, a resource group) and the forms of block types (since v0.7.0; [blocks](blocks.md)). The list resolves `content.*` and `content.@blocks` only, so **an entry aimed at one block type (`content.<key>`) reaches that type's form, never the list**. A block has no address, so an entry built on `Entry::url()` belongs on `content.@records`, which blocks never read |
| `content.<type key>` | one type (`content.posts`), key `[a-z0-9_-]+` |
| `resources.*` | every resource's list and form ([resources](resources.md)) |
| `resources.<key>` | one resource's list and form (`resources.equipment`), key `[a-z0-9-]+`; Hata's users list and user form (create and edit) are `resources.users` (a core resource, [users](users.md)), the roles list and role form `resources.roles` ([roles](roles.md)) |
| `pages.*` | every Hata page's table ([hata-pages](hata-pages.md)); columns, filters, record and toolbar actions only: a page's table selects no rows, so `Hata::bulkActions('pages.…')` is a registration mistake |
| `pages.<key>` | one Hata page's table (`pages.reports`), key as a page's (lowercase letters, digits and single hyphens): its `table()` and `filters()` are compiled here when the page registers, so a module adds, changes or removes a page's columns and filters as a resource's |
| `relations.*` | every relation manager's table ([resources](resources.md), "Relation managers"): columns, filters, tabs, row and bulk actions |
| `relations.<resource key>.<relationship>` | one manager's table (`relations.categories.equipment`): the related resource's entries (its declared ones and a module's on `resources.<related key>`, never `resources.*` or `content.*`) or the manager's own `table()` and `filters()` are compiled here as its own, and its built-in record and bulk actions (`edit`, `delete`, `detach`, `restore`, `forceDelete`, …, after its `recordActions()` and `bulkActions()` maps) before them, so a module adds, changes or removes them by name (`Hata::recordActions('relations.machines.parts')->remove('delete')`, `Hata::bulkActions(…)`); its header actions (`create`, `attach`, `associate`, after its `getHeaderActions()` map) through `Hata::headerActions('relations.machines.parts')` (and `relations.*`). Not a target of `Hata::formCards()`, `Hata::widgets()` or the public hooks |

| `widgets.<key>` | one table widget's table (`widgets.latest-orders`, the widget's `key()`): read by `Hata::columns()`, `Hata::recordActions()` and `Hata::toolbarActions()` only, every other registry refuses it ([widgets](widgets.md), "TableWidget"; since v0.27.0) |

`Hata::widgets()` (header and footer widgets, [widgets](widgets.md)) takes the targets above but `profile`, `register`
and `widgets.<key>`, plus the create and edit pages (`resources.<key>.create`, `resources.<key>.record`,
`content.<type>.create`, `content.<type>.record`, each its own chain) and `pages.theme-settings`; it refuses
`pages.dashboard`.

Any other target is a registration mistake (`LogicException` in `local` and `testing`, one logged warning per process elsewhere, and the call is skipped). `Registry` and `TargetedRegistry` report mistakes through one trait (`ReportsMistakes`).

**Resolving.** Nothing is decided when a call is made: the calls are recorded in order, and a list or form asks `resolve($target)`, which replays the chain of the target (`content.posts` is `content.*`, then `content.@records`, `content.@taxonomies` or `content.@blocks`, then `content.posts`; `resources.equipment` is `resources.*`, then `resources.equipment`; `pages.reports` is `pages.*`, then `pages.reports`) into a fresh registry: all `add()` calls first, then the `modify()` calls, then the `remove()` calls, each from the widest target to the narrowest, within a target in call order. So a narrower target overrides a wider one's entry of the same key, and removes or changes it for itself only, whatever order the providers booted in; `Hata::columns('content.posts')->remove('author')` hides the column on the posts list and leaves the pages list alone. A removal applies from any target of the chain, so **a `remove()` on a wide target also hides the key that a narrower target adds again** (`content.*` removing `views` hides a `views` that `content.posts` adds); to show an entry on one type only, add it to that type instead of removing it widely. The result is memoized until the next call, and `chain()` reads the content types, so it must run when a list opens, never at boot. `modify()` and `remove()` of a key that is not there are skipped and shown by `hata:admin`, as in release 1.

**Keys.** Each registry has its own alphabet (`…Registry::keyPattern()`), because the keys are used differently:

| Registry | Key alphabet | Why |
|---|---|---|
| columns | lowercase letters and digits joined by hyphens, underscores or dots | the key is the `?sortBy=` value (`created_at`) |
| filters | joined by hyphens or underscores, no dots | the key is a Livewire model path (`filters.<key>`) and a `?filter[key]=` value |
| record, bulk, toolbar, header, form actions | camelCase letters and digits (`forceDelete`) | names travel in `wire:click` calls |
| form cards | joined by hyphens or underscores, no dots | the key is a segment of `extensions.<key>.<field>` |

**Labels.** A `label` (and a filter's option labels, an action's `modalDescription`) is a translation key or plain text and passes through `__()`, which returns an unknown key unchanged: a site writes `'Views'`, a module `'shop::lists.views'`.

## Lists (release 2)

Every content list, All blocks and every resource's list, the users list included (all are `hata::admin.resources.index`, `ResourceListPage`) take the four list registries through the trait `Hata\Livewire\Admin\Concerns\HasListExtensions`. A page names its target in `listContext()` (a `ListContext`: `target`; `type`, the one content type, null for users and for All blocks, which holds several; `types`, the content types the list holds in its current view: `[type]` on a content list, the listed block types on All blocks (the one narrowed to with `?filter[type]=`, else every active block type the user may view: `ResourceGroup::listedMembers()`), none for users; the open `tab`'s key and `trash`, whether that tab is a `Tab::trash()` (what `isTrash()` answers, whatever the key; an explicit argument, false by default, which the edit page passes for a trashed record's actions); `resource`, the `Resource` on a resource's list (the group on All blocks; a record's own is `resource->recordResource($record)`), else null; `locale`, the one language a translatable resource's list shows, else null; `isTrash()`, `isTaxonomy()`, and `supports($part)`, whether one of `types` has a form part, which Hata's status and author columns read) and supplies `recordQuery()` and `forgetList()`. A column or filter written for one type (`$context->type->…`) should allow `type` to be null on `content.@blocks`. The first column of each list (the name or title with its link, the tree indent, the language chips and badges) and the "⋮" column are fixed and cannot be registered or removed.

**Building entries.** The column, filter and form card entries take their required arguments first and then the same tail in the same order: `visibleIn`, `permission`, `order`, then each entry's own options. Give the tail as **named arguments** (`permission: 'posts.edit', order: 45`), as every example here does. A `permission` closure receives the user and, as its last argument, the list's `ListContext` `fn (HataUser $user, ListContext $context): bool`; a closure that takes fewer arguments ignores the rest.

**The list's own access.** Before any record, bulk or toolbar action runs (or opens its modal), the list checks again what its `mount()` checks (`authorizeList()`: on a resource's list, the users list included, the resource's list access; on a content list that the type is on and `viewAny` for it), so a user who lost the list's permission while the page was open gets a 403 and the handler never runs.

### Columns

`Hata::columns('resources.users')`, `content.*`, `content.posts`, … (`TableColumns`). A `TableColumn(key, label, value, with = [], sort = null, visibleIn = null, permission = null, order = 100, visibleFrom = null, align = 'start', tooltip = null, wrap = false, lineClamp = null, class = null, cover = false, heading = null)`:

| Argument | Meaning |
|---|---|
| `value` | a `Closure(Model, ListContext): string\|Htmlable\|null` (a string is escaped) or the name of a Blade view rendered with `record` and `context` |
| `with` | an array for `->with()` or a `Closure(Builder)` (`withCount`, `addSelect`), applied once to the page's query, never per row |
| `sort` | a `Closure(Builder, 'asc'\|'desc')`; makes the column sortable by its key |
| `visibleIn` | a `Closure(ListContext): bool`; null is every tab |
| `permission`, `order` | a string ability or a `Closure(HataUser, ListContext): bool`, and the order; a column the user may not see is neither drawn nor loaded nor sortable |
| `visibleFrom`, `align` | `md`, `lg`, `xl` or `2xl`; `start`, `center` or `end` |
| `heading` | a `Closure(ListContext): ?string` naming the column on one list in place of `label` (null keeps the label), asked once per render: a taxonomy's terms column is headed by the taxonomy's `pluralModelLabel()` in the request's language |
| `tooltip`, `wrap`, `lineClamp` | a `Closure(Model, ListContext): ?string`, the native `title` of a `Closure` value (escaped; an empty one is none); the cell's text wraps (cells stay on one line otherwise); at most that many lines of a `Closure` value, the rest hidden (give `wrap: true` with it). A resource's `TextColumn` fills them from `limit()`, `words()`, `lineClamp()`, `wrap()` and `tooltip()` ([resources](resources.md)) |

**What a row carries.** A users row is the whole `users` row, with `roles` loaded (`UserResource::getEloquentQuery()`). A content row is the whole `entries` row (the resource list's query), with what the columns load: the title column's `image` (a constrained select, a type with the image part), `author` (`author.name`), the group's records for the language chips, `terms` for a type with taxonomies (a taxonomy's row has `term_records_count` instead). Anything else comes through the column's `with`: `with: fn ($query) => $query->withCount('comments')` for a count. A site column's `with` for a relation the list already loads replaces the list's own constrained load, so name another relation or add a `Closure`. An unknown or hidden `?sort=` falls back to the list's default. A registered sort on a tree's list is flat: the tree order and its indent come back with "Tree order". Registered sorts are never on JSON `fields` keys (decision 57).

A content type's own columns are its `ContentType::table()`, compiled under `content.<key>` like a resource's (when its list first resolves the target: `TargetScope::addLazy(Closure)` records entries made on the first `resolve()`, once per process): `title` (10, the thumbnail, the title, the home badge, the address; sortable), `author.name` (20, a type with authors, from `lg`), `date` (30, published on, else made on; sortable, the default order of a flat type) and `updated_at` (40, sortable, from `lg`); a site hides one per type with `Hata::columns('content.posts')->remove('author.name')`, or overrides `table()` in its own type. Hata's other content columns are registered the same way (`HataServiceProvider::registerListColumns()`, `ContentServiceProvider`), so a site can reorder or hide them (the users list's columns are `UserResource::table()`: `email` / `roles` / `locale` / `created_at` at orders 20 / 30 / 40 / 50 under `resources.users`, which a site hides or reorders the same way):

| Target | Key | Order | Shown |
|---|---|---|---|
| `content.@records` | `terms_<taxonomy>` (`terms_categories`, `terms_tags`) | 15 | one per taxonomy, in registration order, on the list of a type it classifies while it is active; headed by its `pluralModelLabel()`, showing only its terms. Every one eager-loads the same `terms` (a constrained select), so the page's terms of all taxonomies are one query. Made when a records list first resolves (`addLazy()`) |
| `content.@taxonomies` | `records` | 20 | how many records use the term |
| `content.*` | `status` | 18 | not in the trash and the type publishes |
| `content.*` | `removal` | 60 | the trash tab |
| `content.@blocks` | `type` | 12 | while the list holds two or more types, from `md`: the block's type label, from the registry |
| `content.@blocks` | `position` | 14 | always (block types only): the block's position (a subquery on `block_placements`, no query of its own) |
| `content.@blocks` | `author` | 40 | a block type with authors, from `lg` |
| `content.@blocks` | `date` | 50 | not in the trash; sortable, from `lg` |

Hata's resource row and bulk actions (Edit, View, View on site, Delete, Publish, Unpublish, Restore, Delete for good) and the language filter are registered on `resources.*` and `content.*` alike ([resources](resources.md), "The list"); each acts on a record through `recordResource($record)`, so on All blocks (a resource group) through the record's own block type. All blocks' Type and Position filters are registered on `content.@blocks` (`Hata\Content\BlockListFilters`, [blocks](blocks.md), "All blocks").

### Filters

`Hata::filters(…)` (`TableFilters`). A `TableFilter(key, label, options, apply, visibleIn = null, permission = null, order = 100, placeholder = null, applyToCollection = null, persistsOnClear = false, rowsOnly = false)`: `options` is a `Closure(ListContext): array<string, string>` (value => label), called once per render; `apply` is a `Closure(Builder, string)`. A filter is drawn as a native `flux:select` whose empty option names it ("Stock: all", as the taxonomy filters do; `placeholder`, a translation key or plain text, names it otherwise, as Hata's "All languages"), after the list's own filters; a change resets the page and the selection. `permission` is a string ability or a `Closure(HataUser, ListContext): bool`. Each taxonomy adds a filter keyed by its own key to `content.@records` when it registers (`Hata\Content\TermFilter`, `?filter[categories]=<term id>`, order 20): shown on the list of a type it classifies while it is on and `hasListFilter()`; its options are the live terms of the language the list shows (`ListContext::$locale`, the list's valid language filter, null for every language), else of every language of the site with a language code after each on a site of several, in tree order, at most `TermFilter::OPTIONS` (300), one query per render; several narrow to the records filed under all their terms. One rule decides what a registered filter does: **a visible filter holding a value that is one of its options** (`activeListFilters()`). Only such a value reaches `apply`, and only such a value makes the list filtered (the "Clear filters" button of the empty state and, on a content list, the tree indent, which goes flat as with the search, because a filter can hide a row's parent); a forged `?filter[key]=` value, a key no visible filter has, an array or a scalar `?filter=` is ignored, and a filter the user may not see is neither drawn nor applied. Two flags (decision 114; a resource's `Filter::persistsOnClear()` and `rowsOnly()`, [resources](resources.md), "The list"): `persistsOnClear` keeps the value through Clear filters and does not count as filtering (All blocks' Type); `rowsOnly` narrows the rows only, so the tabs' counts and "Empty the trash" ignore it (All blocks' Position). A publishing list's tab counts follow its registered filters but a `rowsOnly` one (its language is the registered filter `locale`), never the search. The page's `filters` property, `listFilters`, `listFilterOptions` and `applyFilters()` come from the trait.

### Actions (v0.30.0)

Every action of the admin is a `Hata\Actions\Action` (Filament's API: `make()`, `label()`, `icon()`, `color()`,
`button()`/`link()`/`iconButton()`, `url()`/`openUrlInNewTab()` or `action()`, `visible()`/`hidden()`/`disabled()`,
`authorize()`, `requiresConfirmation()`, `modalHeading()`/`modalDescription()`/`modalSubmitActionLabel()`,
`schema([...])` or `steps([...])` for a form in the modal, `fillForm()`, the lifecycle hooks, `halt()`/`cancel()`,
`successNotificationTitle()`/`failureNotificationTitle()`, `successRedirectUrl()`; `Hata\Actions\BulkAction` for the
bulk bar; `Hata\Actions\ActionGroup::make([...])` for a dropdown). Names are camelCase (`^[a-z][a-zA-Z0-9]*$`, they
travel in `wire:click`): `forceDelete`, `viewOnSite`. Whether an action fits a place is `problemIn(ActionPlace)`: a
`BulkAction` only in `Bulk`, a notification's action only links or closes, and so on; a misfit is a registration
mistake (thrown in `local`/`testing`, logged elsewhere) when the list is first compiled. A `danger` action that runs
(`action()`, not a link) asks first even without `requiresConfirmation()`, as Hata's row and bulk actions always did;
`requiresConfirmation(false)` runs it at once, and `requiresConfirmation(fn (…): bool => …)` asks only when the closure
says so: the action's `modalHeading()` and `modalDescription()` then open nothing by themselves (v0.51.0). **Only Hata's trash actions show on a trash tab** (restore, delete for
good and "Empty the trash" of a resource's list and of a relation manager, marked internally): a site's or a
module's action is never drawn or run there, whatever its `visible()` says (a forged call is a 403). The old row
actions' own `view()` (a custom row-item view) is gone: an action is drawn by Hata's `button`/`link`/`iconButton`
views.
An action's form is validated with the action's record (a rule closure's `$record`, as the modal draws it), and
its fields' `live()`/`afterStateUpdated()` run on every component with the runner (a page, a resource's list, a
relation manager, a table widget) over `mountedActionsData.<n>`, with that action's record and `$get`/`$set` over its
state. A mounted action is its own copy, so a row's modal names its own record whatever rows were drawn after it; a copy
binds to itself the closures bound to the action it copies (a ready action's `setUp()` ones, in a property or a list
of them such as its hooks), each closure's binding read once (a copy costs about 3 µs, 6 µs for a ready action). A
step's Next that fails shows on the step's fields and keeps the page form's errors; Enter goes to Next before the last
step. `cancelParentActions()` on a footer action closes the actions below it when it is closed. Footer actions are
checked as header ones (`problemIn(ActionPlace::Header)`: never a `BulkAction`, each links, runs or opens a modal). A
mounted action that became hidden, refused or gone (its record left the view) leaves the stack at the next render.
`BulkAction::chunkSelectedRecords($size)` calls the closure once per chunk of the selection (`$records` the chunk;
`before`/`after` once; the last result is the toast); the chunks are cut in memory from the selection, which is
read in one query and is at most one page of the list: a selection of more than `BulkAction::MAX_RECORDS` (1000) keys
is refused with a 422 before any query. `halt()` or `cancel()` while the modal is filled (`beforeFormFilled()`,
`mountUsing()`, `fillForm()`, `afterFormFilled()`) works as at the call: `halt()` leaves it mounted with what was
filled, `cancel()` closes it (Filament's). `mergeArguments([...])` while the modal is filled is kept with the mounted
action, so the submit's `$arguments` hold it: what the dialog was opened with, to compare with the record at the submit.
It goes through the browser, as any argument does.

One registry per placement, aimed at the usual targets (`resources.*`, `resources.<key>`, `content.*`,
`content.<type>`, `pages.<key>`, `relations.*`, `relations.<resource>.<relationship>`, `widgets.<key>` for record
and toolbar actions):

```php
Hata::recordActions('resources.machines')
    ->add(Action::make('datasheet')->icon('document')->url(fn (Machine $record): string => '/datasheets/'.$record->id))
    ->modify('delete', fn (Action $action) => $action->authorize(fn (Machine $record): bool => ! $record->locked))
    ->remove('viewOnSite');
Hata::bulkActions('content.posts')->add(BulkAction::make('feature')->requiresConfirmation()->action(fn (Collection $records) => …));
Hata::toolbarActions('pages.reports')->add(Action::make('import')->schema([...])->action(fn (array $data) => …));
Hata::headerActions('resources.machines', page: 'edit')->add(Action::make('print')->url(fn (Machine $record) => …));
```

**Button or "⋮" in a page header** (v0.32.0). A header action (`getHeaderActions()`, `Hata::headerActions()`) chooses
where the shared page header draws it: `inMenu()` always an item of the header's one "⋮" menu, `inMenu(false)` always a
button, not called a button from `sm` up and an item of "⋮" on a phone (a `primary` one stays a button); `getInMenu()`
reads it (`?bool`). Only the page header reads it; in a row, the selection bar or the toolbar it changes nothing. An
`ActionGroup` in a page header in its default "⋮" look (not `button()`, not `dropdown(false)`) is no menu of its own:
its actions join the header's one "⋮", set apart by a line (`ActionGroup::mergesIntoHeaderMenu()`); a `button()`
group stays a group. Hata's built-in View on site, Replicate, Delete and Delete for good stand in "⋮" by default on a
record's edit page; a module brings one back as a button with
`Hata::headerActions('resources.<key>', page: 'edit')->modify('delete', fn (Action $action) => $action->inMenu(false))`
([resources](resources.md), "The header's "⋮" menu", which has the order and the markers). Folding costs nothing on the
server: a folded action is drawn as its button and as its item, both mounting the same action.

**`ReplicateAction`** (v0.32.0) is a ready action like the others: off by default in a resource's rows and edit
header, on with `'replicate' => true` in the resource's map ([resources](resources.md), "Replicate").

`add()` takes an action and an order (100 by default: after the owner's built-ins, which are below 100, and before
the owner's own, from 200); an action of the same name replaces it. `modify()` gets a copy of the action (by its
parameter's type, or as `$action`), changes it in place or returns another of the same class and name; it reaches
Hata's built-ins and the owner's own actions by name. `remove()` drops one by name. A call that matches nothing is
skipped quietly. A list is compiled by `Hata\Actions\ActionList::compile($base, $map, $placement, $targets, $owner)`:
the owner's base list (Hata's built-ins), then the owner's override map (`recordActions()`, `bulkActions()`,
`toolbarActions()`, `getHeaderActions()`, `getFormActions()`: an unkeyed `Action` is added; a string key names a built-in, with `false`
to drop it, `true` to turn an optional one on, or a closure to change it; any other key or value is refused), then
the registries of the targets, in order; the result is cloned per request. A Hata page's and a resource's maps are
checked when it registers (`Pages::register()`, `Resources::register()` through `ResourceListActions::check()`, both
on `ActionList::check()`, which reads the maps without building or copying an action: microseconds a resource, so a
public request pays nothing for its resources' actions), so a mistake refuses it then, naming it; a resource's map may name any built-in a resource's list may have
(`ResourceListActions::NAMES`), one it does not have (`restore` without a trash) being skipped.

**The runner.** Every Livewire component that draws actions uses `Hata\Actions\Concerns\InteractsWithActions`:
the browser calls only `mountAction($name, $arguments, $context)`, `callMountedAction()`, `unmountAction()` and
`mountedActionStep($step)`. The context names the placement (`header`, `record`, `bulk`, `toolbar`, `form`, `field`,
`widget`, `modalFooter`) and, for a row, the table and the record key, for a field action the bound form (`data`
or `mountedActionsData.<n>`) and the field's path (a field's own actions and a list's row actions, compiled by the
runner from the field: [forms](forms.md), "Field actions"); anything else is a 404. On every call the
action is found again in the server's own list for that context: an unknown name or a link is a 404; a hidden,
unauthorized or disabled one is a 403; a row's record is read through the list's own query (`findListRecord()`,
`keyFits()`), so a record outside the view answers "This record no longer exists." and runs nothing; a bulk action
gets only the selected keys inside the list's query, and an empty result runs nothing. An action without a modal
runs at its mount; with one, `mountedActions` (locked) holds the stack and `mountedActionsData.<i>` its form state,
validated on its own (the page's own form, its errors and unsaved edits are untouched). An extra footer action
mounts on top; cancelling it returns to the one below with its data kept. A returned string is the success toast
(escaped); `ProtectedActionException` and a `ValidationException` without a form become a danger toast (a
`ValidationException` on a form's fields shows on them; with a form, an error whose key is no field of it, a
unique column or a language the form does not ask for, is a danger toast of its first message, the dialog staying
open with what was typed, since v0.32.0). A list's checkboxes and bulk bar show only while a bulk
action is visible to the user. Views: `<x-hata::actions.button :action :context />`, `<x-hata::actions.group>`,
`<x-hata::actions.modal />` (drawn once per component), `partials/admin/lists/record-actions`, `bulk-actions`.

Tests use the macros of `Hata\Actions\Testing\TestsActions`: `mountAction($name, arguments:, record:, table:)`,
`callAction($name, data:, record:, records:, arguments:)`, `setActionData()`, `callMountedAction()`,
`assertActionExists/DoesNotExist/Visible/Hidden()`, `assertActionMounted()`, `assertActionHalted()` (`halt()` ran in
the last call),
`assertHasActionErrors()`, `assertActionDataSet()`.

**On the users list a site's bulk action receives whoever was selected, including super admins and the actor.** It
must apply the protection rules itself with `Hata\Support\Permissions\AccessRules` (decision 21). Hata's own bulk
Delete there is the resources' one, which checks `UserResource::can('delete')` per selected user and keeps the ones
it refuses.

### Tabs

`Hata::tabs('resources.machines')`, `content.*`, `content.posts`, `pages.reports`, `pages.*`, … (`TableTabs`, its
registry `TabRegistry`; since v0.28.0) changes the tabs over a list's table after the list's own `getTabs()` map
([resources](resources.md), "The list", "Tabs"): a tab is a `Hata\Tables\Tab`, keyed by the key it is held under.

```php
Hata::tabs('resources.machines')
    ->add('archived', fn (): Tab => Tab::make('Archived')->modifyQueryUsing(fn (Builder $query) => $query->where('archived', true))->badge())
    ->modify('published', fn (Tab $tab): Tab => $tab->icon('check-circle'))
    ->remove('scheduled');
```

`add()` takes the key and a closure that returns the tab (anything else is a registration mistake); an added tab
with the key of an existing one replaces it in its place, a new one comes after the list's tabs (a trash tab is still
drawn last). `modify()` receives the tab and returns it (a tab is a fluent object: the registry hands the closure a
copy per read, so a change never sticks to the registered tab); `remove()` drops a built-in or own tab. Keys are
lowercase letters and digits joined by hyphens, underscores or dots (they are `?tab=` values). A tab's `visible()`
and `hidden()` decide who sees it (its `permission` is always null). A module's tab with `badge()` and no argument is
counted in the list's one count query; on a page's table of `records()` it is refused, as the page's own.

### Cost

A column, filter, record action or bulk action costs **at most one query per page, never one per row**: columns load through `with` once, filter options are called once per render, a record action's `visible()`/`authorize()` must not query, a bulk action runs once. Hata's own lists are asserted with `Hata\Testing\AssertsListQueries` (`assertListQueriesStable($seed, $render)`: seeds one record, renders once to warm the caches, counts the queries, seeds up to twenty records, counts again, and fails when the two differ). A query log the test had switched on stays on. A site or module uses the same trait in its tests: register the column under test, then seed **the list's own records** (the rows the column is drawn for), so a query per row shows.

```php
uses(AssertsListQueries::class);

test('the orders column on the users list costs no query per row', function () {
    Hata::columns('resources.users')->add(new TableColumn(
        key: 'orders',
        label: 'Orders',
        value: fn ($user) => (string) $user->orders_count,
        with: fn ($query) => $query->withCount('orders'),
    ));
    $this->actingAs(User::factory()->withRole('admin')->create());

    $this->assertListQueriesStable(
        seed: fn (int $count) => User::factory()->count($count)->has(Order::factory())->create(),
        render: fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html(),
    );
});
```

## Form cards (release 2)

`Hata::formCards(…)` (`FormCards`) adds a card to a form after Hata's own blocks (they stay as they are). A `FormCard($key, ExtensionClass::class, permission = null, order = 100, area = 'main')`: on the entry form `main` is drawn below the SEO card and `side` at the end of the sidebar; on a resource's form `main` after the fields and the related lists, `side` at the end of the side column, and `side-top` in the side column right after the Publication card (before the language card; a block's Placement is there). The area `top` (every form) is drawn above the form's fields: on the entry form above the first card of the main column, on a resource's form (the user form included) at the top of the main column, on the profile page and registration before their fields. The profile page and registration have one column: they draw every `top` card, then their fields, every `main` card, then every `side-top` and `side` card (after the email field). A card that picks records passes `holdsLinks: true` (the form then mounts the record picker, as for the Placement card). With `heading:` (a translation key or a text; `icon:` and `description:` beside it) Hata draws the card's heading, which folds the card in the browser, kept folded or open under `hata.collapsed.<form target>.card.<key>` and open while the card holds an error (`collapsible: false` keeps it unfolding; the Placement card has a heading); without one the card's view draws its own and the card does not fold. `FormCard::info()` takes the same arguments. The entry form and a resource's form draw a card in Hata's card frame (`partials/admin/forms/cards`); **on `profile` and `register` the cards are drawn bare**, because the fields of those forms are bare, so one card view serves `resources.users`, `profile` and `register`. **The area `modal`** (v0.32.0) takes the card out of the form's flow on a resource's or a content type's form: the page header offers it before Save (a button labelled with its `heading` and `icon`, after Hata's side cards in a dialog and the `inModal()` sections) and opens it in a flyout drawn inside the record form, so the form's Save saves it and the flyout's "Done" only closes it ([resources](resources.md), "Side cards in a dialog"). Such a card needs a heading. `inMenu:` (`?bool`, `FormCard::info()` too) chooses its place in the header: `true` an item of the header's "⋮" on every width, `false` a button on every width, `null` (the default) a button from `sm` up and an item of "⋮" on a phone. A form with no such header (a Hata page's form, the profile page, registration) draws a `modal` card as a `side` one. The extension must be a class extending `FormExtension`, else it is a registration mistake; the constructor itself refuses an area other than `top`, `main`, `side-top`, `side` and `modal`, a `modal` card without a heading, `inMenu` on a card outside the `modal` area, and a card with both or neither of an extension and a view (`InvalidArgumentException`). `permission` is null for anyone (a guest on registration), an ability checked through the Gate for the actor (never for a guest), or a `Closure(?HataUser, FormContext): bool` (the actor, null for a guest, and the form's context, so a card can differ by create and edit or by type).

### `FormExtension`

The class (`Hata\Support\Admin\Forms\FormExtension`) is resolved from the container on every call and keeps no state:

| Method | Meaning |
|---|---|
| `fill(?Model $record, FormContext $context): array` | the initial values, once when the form opens (on create `$record` is null); one query at most |
| `rules(FormContext $context): array` | rules by field, relative to the card; called several times per save, so it **must not query** (build a `Rule::in()` list from a constant or a cached value) |
| `view(): string` | the Blade view drawn inside the frame |
| `save(Model $record, array $values, FormContext $context): void` | stores the validated values inside the form's transaction |

`FormContext` has `target`, `type` (the `ContentType`, null outside the entry form), `actor` (null for a guest on registration), `resource` (the `Resource` on a resource's form, else null), `locale` (the record's language on the entry form, else null) and `isCreate()`.

**The view** receives `$key`, `$values` (the card's own), `$field` (a `Closure(string): ComponentAttributeBag`) and `$errorName` (a `Closure(string): string`). Bind an input with `<flux:input :attributes="$field('birthday')" />`; `{{ $field('birthday') }}` does not work, because Blade spreads only `{{ $attributes }}` inside a component tag. The error element reads `<flux:error :name="$errorName('birthday')" />`. `$field` gives `wire:model="extensions.<key>.<field>"` in a Livewire form and `name="extensions[<key>][<field>]"` plus the old input as `value` on registration. A `value` marks an input only: **mark a select's option, a radio or a checkbox from `$values`** (`:selected="($values['gender'] ?? '') === 'female'"`), which on registration hold the old input after a failed post, and in a Livewire form the card's current values. A message is named after the field (`tags.*` is "tags"). Interactivity is Alpine only; a read-only form disables the card's inputs.

**Validation and saving.**

- A card's values are untrusted. **Only the top-level keys named by `rules()` reach `save()`** (`tags.*` lets the whole `tags` value through, checked by its rules); a named field that was not posted is null, and every named field is in the card's values from mount. A card the actor may not see is neither drawn, validated nor saved, whatever is posted.
- **Validation belongs in `rules()`**: the card's errors and the form's own are shown together and any error stops the whole save, so nothing is written. Do not validate in `save()`.
- `save()` runs inside the form's transaction, after the record is written and before any redirect (the edit page stays, decision 65). **Whatever `save()` throws rolls the record back.** Hata wraps it in `Hata\Exceptions\FormCardFailed` (`FormCardFailed::guard()`), so an action's own catches (a taken slug, a taken language) never take a card's failure for the record's. The page then shows a `ValidationException` (keys relative to the card, or full `extensions.` paths, keyed once by `FormCardFailed::errors()`) under the card's fields plus a danger toast, and rethrows anything else as the original exception (`FormCardFailed::original()`).
- On a translatable resource's form (content types included), **when the group already has a record in that language, the save is a `locale` error: nothing is created and the cards are not saved.**
- **A translation started from another record** (`?from=`) opens with the cards as on any new record (`fill(null, …)`): Hata copies its own fields from the source, a card's values are not copied.

`FormExtensions` (stateless) does the work for any form (`fill()`, `rules()` keyed `extensions.<key>.<field>`, `attributes()`, `save()`, `field()`); Livewire pages use the trait `Hata\Livewire\Admin\Concerns\HasFormExtensions` (`$extensions`, the computed `formCards`, `formContext()`, `mountExtensions()`, `validateWithCards()`, `showCardFailure()`, `saveExtensions()`). The unsaved-changes guard of the entry form includes `$wire.extensions`.

**Where each form saves.** A resource's form, content types included: `SaveRecord::handle(..., alsoSave:)`, after the record is written. A content type's form takes the cards of `content.<type>`, `content.*` and its kind's (`@blocks`, `@taxonomies`, `@records`), not `resources.*`. The user form: `CreateUser`/`UpdateUser::handle(..., alsoSave:)`, after the roles are synced, so a `ProtectedActionException` (a role the actor may not assign) rolls everything back too. The profile page (`/settings/profile`, the signed-in user editing themselves): the user and the cards in one `DB::transaction`; after a card's failure rolled it back, the signed-in user is refreshed, so the page does not show the unsaved name. Registration (Fortify's plain Blade form): `CreateNewUser` validates Hata's rules and the cards' in one `Validator`, creates the user, the default role and the cards in one transaction, and a card's `ValidationException` comes back under its fields with the old input; the context is `FormContext('register', null, null, true)`, a string ability is never satisfied by a guest and a `Closure` receives null. A form with no card has the same markup and behaviour as before.

### Information cards

`FormCard::info(string $key, string $view, string $area = 'main', int $order = 100, string|Closure|null $permission = null)`
adds a card that only shows something: a notice, figures about the record, a link. Its Blade view is drawn in the
same frame as the other cards (bare on `register` only: `profile` is a Page of the account cluster and draws the frame) and gets `$record` (the model; null on a create form
and on registration; the signed-in user on `profile`) and `$context` (the form's `FormContext`). It has no values, no
rules and no save: `FormExtensions` leaves it out of `fill()`, `rules()` and `save()`, so it is never validated or
stored whatever is posted. It works on every card target (`content.*`, `content.<type>`, `resources.*`,
`resources.<key>` (the user form is `resources.users`), `profile`, `register`), with the same order, permission, `modify()` and `remove()` as any
card, and is drawn on a read-only form as usual. It has no title of its own: its view draws one.

```php
// HataProvider::boot()
Hata::formCards('resources.equipment')->add(FormCard::info('stock', 'admin.cards.stock', area: 'side', order: 10));
Hata::formCards('content.posts')->add(FormCard::info('style-guide', 'admin.cards.style-guide', area: 'top'));
```

```blade
{{-- resources/views/admin/cards/stock.blade.php --}}
<flux:heading>{{ __('Stock') }}</flux:heading>
@if ($record === null)
    <flux:text>{{ __('Stock is counted once the item is saved.') }}</flux:text>
@else
    <flux:text>{{ trans_choice(':count in stock', $record->stock_count) }}</flux:text>
@endif
```

`hata:admin` lists such a card as `info card [<view>] in [<area>]`. Cost: one view per card; no query unless the view
makes one. Information inside a form's own fields, rather than in a card, is the `Placeholder` field
([content](content.md), "Fields").

### Example: a birthday and gender on the user, profile and registration forms

Store a site's own fields in columns of `users` (a migration of the site: `date('birthday')->nullable()`, `string('gender')->nullable()`), or, for a module, in a table of its own keyed by `user_id` (never in Hata's tables, and not in the JSON `fields` of `entries` for anything a list filters or sorts by, decision 57). Cast the date on the site's `User`, so `fill()` can format it:

```php
// app/Models/User.php, in casts()
'birthday' => 'date',
```

```php
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\Forms\FormExtension;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class PersonalCard extends FormExtension
{
    public function fill(?Model $record, FormContext $context): array
    {
        return [
            'birthday' => $record?->birthday?->format('Y-m-d'),
            'gender' => $record?->gender,
        ];
    }

    public function rules(FormContext $context): array
    {
        return [
            'birthday' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(['female', 'male', 'other'])],
        ];
    }

    public function view(): string
    {
        return 'admin.cards.personal';
    }

    public function save(Model $record, array $values, FormContext $context): void
    {
        $record->forceFill($values)->save();
    }
}
```

```blade
{{-- resources/views/admin/cards/personal.blade.php --}}
<div class="grid gap-4 sm:grid-cols-2">
    <flux:field>
        <flux:label>{{ __('Birthday') }}</flux:label>
        <flux:input type="date" :attributes="$field('birthday')" />
        <flux:error :name="$errorName('birthday')" />
    </flux:field>
    <flux:field>
        <flux:label>{{ __('Gender') }}</flux:label>
        <flux:select :attributes="$field('gender')">
            <flux:select.option value="">-</flux:select.option>
            @foreach (['female' => __('Female'), 'male' => __('Male'), 'other' => __('Other')] as $gender => $genderLabel)
                {{-- marked from $values: on registration that is the old input after a failed post --}}
                <flux:select.option :value="$gender" :selected="($values['gender'] ?? null) === $gender">{{ $genderLabel }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:error :name="$errorName('gender')" />
    </flux:field>
</div>
```

```php
// HataProvider::boot()
Hata::formCards(['resources.users', 'profile', 'register'])->add(new FormCard('personal', PersonalCard::class, order: 50));
```

## Public pages: sources

Every public address that is not a route of its own is answered through a **public source**
(`Hata\Support\PublicSite\PublicSource`, an `Entry` of the registry `Hata::publicSources()`,
`Hata\Support\PublicSite\PublicSources`). `ContentRouter` names no model: it asks the sources in order. Hata registers
one, `resources` (`Hata\Support\Resources\ResourceSource`, order 0: every content type and every resource with public
pages, claiming the root while some root owner sits there; decision 111; the `content` source is gone since v0.23.0); a
module adds its own with
`Hata::publicSources()->add(new ShopSource('shop', order: 20))` in its provider's `boot()` and gets the router,
`LookUpContent`, previews, redirects, `hreflang`, the switcher and the sitemap without touching Hata.

| Method | What the source does |
|---|---|
| `bases(string $locale): list<string>` | the first segments it claims in the language, matched in memory (`''` claims the root, which several sources may share) |
| `lookup($locale, $base, $rest): ?PublicLookup` | what the address holds, before the session and with no viewer: a record, a redirect to one, or a list (`$rest` is `''` at the bare base) |
| `resolve(PublicLookup $lookup, $locale, ?HataUser $viewer): ?PublicMatch` | what this viewer gets: the record (a preview when it is hidden and the viewer may edit it), the list, a redirect, or null for a 404 |
| `respond(PublicMatch $match, Request $request): Response` | the page |
| `sitemap(array $activeLocales): Generator` | its `<url>` chunks (`Sitemap::url()` builds one) |
| `lastModified(): ?CarbonImmutable` | when its addresses last changed, for the sitemap's `Last-Modified`; null by default |
| `sitemapVersion(array $activeLocales): ?string` | what its lines are made of besides that, as a text that changes when it does (the number of records and the newest key: a delete leaves no date), so the finished sitemap may be kept ([content](content.md), "Sitemap and robots"). Null by default: the whole sitemap is then built on each request |
| `holds(string $locale, string $path): bool` | for a source at the root: whether a record of it holds the path there (trashed ones included where it has a trash). By default `lookup($locale, '', $path) !== null`; Hata's counts its root records (pages included), trashed ones and old paths included |
| `baseOwner($base, $locale): string` | who holds a base, for the message of a clash: the source's key by default (Hata's names the type or resource) |
| `checksOwnBases(): bool` | false by default: the source's bases are checked when it is added. Hata's answers true, since their types and resources check their own bases as they register |
| `maySomePreview(HataUser $user): bool` | whether the user may preview some record of the source; a content language that is switched off opens only for such a user (`SetContentLocale`). False by default |

Two protected helpers keep a module's source in step with Hata's own: `admit($lookup, $mayPreview, $previewOnly)`, the
gate every `resolve()` shares (a hidden record, or any record when `$previewOnly`, only for a viewer `$mayPreview()`
allows, as a preview; an old path redirects only to a record the viewer may see; null, a 404, otherwise, the same for
a hidden record as for a miss), and `alternatesIn($urlIn)`, a record's addresses in the active languages in the site's
order, for `hreflang` and the switcher (no query). A record is handed over as a `PublicRecord` (`isPublic()`,
`publicUrl(?string $locale)`, `publicLocale()`; Hata's `ResourceRecord`, for content records too).

A module source at order 0 ties with Hata's; a tie goes by the order of adding, and Hata's is added first. A module at
the root is asked after Hata's root owners.

- **Bases are checked across every source.** No two sources claim one base in any language of the catalogue, and no
  base is a reserved name (`ReservedSlugs`): `PublicSources::add()` refuses a clash with a `LogicException` naming
  both owners (`assertBasesFree()`, reading the reserved names and the other sources' claims once per call), unless the
  source `checksOwnBases()`. The checks run in development, in the test suite and in every Artisan command, never on a
  web request of a production site (`PublicSources::checksBases()`): the bases come from code, so a clash is found
  before the site serves it, and a production boot pays nothing for it.
- **The root is shared.** Any number of sources may claim `''`; the root is never a clash. `PublicSources::claim()`
  returns the one source whose base the first segment is, alone, or else every root claimer in order, and
  `ContentRouter` asks them in turn until one's `lookup()` answers (Hata's `resources` source, whose root owners are
  content's root types and the site's resources at the root, asked in the registry's order, content's types first;
  then a module's by its `order`; a base claimer that misses is a 404, the root ones are not asked). The root is one
  address space: before a root owner takes a path it asks the others, `PublicSources::rootHolder($locale, $path,
  except: <own key>)` (the first other root source whose `holds()` says yes, or null; `atRoot($locale)` lists the root
  claimers). The resources' engine asks it when a root record's slug is checked (a page's among them), and a module's
  own writes must ask it the same way, so a page cannot take a path a module serves and the module cannot take a
  page's. `PublicSources::isBase($locale, $segment)` tells a root owner a first segment is some source's base. Each
  source's `holds()` is asked only on such a write; a lookup never asks it.
- **A module at the root holds every first segment it serves.** The resources' engine asks `holds()` for a root
  record's first segment only (a slug below a parent is not checked against other sources: its parent already holds
  the segment). So a module whose source answers `/shop/<item>` must answer `holds($locale, 'shop')` too (and for
  every first segment it serves), or a page may take `/shop` and answer before the module's `/shop/...` addresses
  stop working.
- **Concurrent saves.** While a language's root has more than one owner, the engine's saves of a root path hold a
  short lock per language and first segment (`Hata\Support\Resources\RootPathLock`, Laravel's atomic cache lock on
  the default store) until their transaction ends. A module's root source that writes its own paths takes the same
  lock inside its save's transaction before it asks `rootHolder()`: `app(RootPathLock::class)->hold($model, $locale,
  $path)` (refused with a `slug` `ValidationException` when another save holds it past `$waitSeconds`).
- `modify()` does not check the bases again; `remove()` frees them (the resources' root records, pages among them,
  may then take them).
- **A site's own routes always win**: the content route is a `fallback()`, so a route the site declares inside a base
  (`/catalog/special`) is matched first.
- A source is kept for the whole process: it never holds a request-scoped service, it resolves one when it needs it.
- **Cost.** `claim()` is in memory; an address no source claims costs nothing more. A source's own queries are its
  own; at the root a miss costs every root claimer's lookup in turn, so each source at the root adds its own miss
  queries to a root miss (the `resources` source one per root table, content's `entries` among them, and one for the
  redirects across them), and a hit of a later claimer pays the earlier ones' misses.

## Public pages: view data and head

Two targeted registries on the same base reach the public site: `Hata::publicViewData()`
(`Hata\Support\PublicSite\PublicViewData`) adds variables to a page's view, `Hata::publicMeta()` (`PublicMetaHooks`)
changes its head (`PageMeta`) after the page filled it. Both are reached as the registry itself and aimed with `on()`:

```php
Hata::publicViewData()->on('resources.equipment')->add('related', fn (array $context): array => [
    'related' => $context['record']->related()->limit(4)->get(),
]);
Hata::publicMeta()->on(['content.posts', 'resources.*'])->add('schema', function (PageMeta $meta, array $context): void {
    $meta->schema('note', ['@type' => 'CreativeWork', 'name' => $meta->ogTitle()]);
});
```

- **Entries.** `add(key, closure)` (or `add(new PublicHook(key, closure, order: 50))`); keys, order, `remove()` and
  `modify()` as in every targeted registry (`TargetScope::add()` takes an entry, or a key and a closure where the
  registry makes its entries from one, `TargetedRegistry::entryFrom()`; the admin's registries refuse a closure). A
  hook without a `permission` runs for every visitor; with one (an ability, or a `Closure(HataUser): bool`) only for a
  signed-in user it allows (the page then differs per user: mind a full-page cache).
- **Targets.** `content.*`, `content.@records`, `content.@taxonomies`, `content.<type key>`, `resources.*`,
  `resources.<key>`, and a module source's `<source>.*` and `<source>.<key>` (chain: `<source>.*`, then the target);
  the admin's plain targets (`profile`, `register`) and `resources.users` (no public pages) reach nothing public; the plain ones are refused.
- **Context.** A closure gets the page's variables so far (Hata's, then the page's own extras, then earlier hooks'):
  on a record `entry`, `type`, … or `record`, `resource`, …; on a list `type`/`resource` and `records`. A view data
  closure returns an array merged over them; a name of Hata's is a mistake (`LogicException` in `local` and `testing`,
  dropped with one logged warning elsewhere, `Hata\Support\PublicSite\PublicPage`).
- **Order.** Hata's head, the resource's `publicMeta()`, the meta hooks; Hata's variables, the resource's
  `publicViewData()`, the view data hooks; then `Hata\Events\PublicPageResolved` (`sourceKey`, `record`, `list`) is
  dispatched and the view renders. A page replaced by `getPublicPages()` gets the head hooks (its named arguments as
  `$context`) and the event, not the view data.
- **Cost.** Nothing while no hook is added on any target (`TargetedRegistry::isEmpty()`: no registry is built, no
  chain read); else one resolve per target per request (memoized) and what the closures run.

## Public pages: events

For a module that only listens (Laravel events, `Event::listen()`):

| Event | When | Properties |
|---|---|---|
| `Hata\Events\PublicPageResolved` | a public page is about to render: after the lookup, the 404s, the preview gate and the hooks above, before the view (a page replaced by `getPublicPages()` too) | `sourceKey` (`content`, `resources`, a module's), `record` (a `PublicRecord`, or null on a list), `list` (the list's `ContentType` or `Resource`, else null) |
| `Hata\Events\ResourcePathsMoved` | a record of a resource with public pages moved (a rename, a new parent, a parent deleted for good, a suffix on restore), with every record below it; once per move, after the transaction commits (`ShouldDispatchAfterCommit`) | `resourceKey`, `locale` (null for a resource without translations), `oldPath`, `newPath` |

Counting views, warming or purging a cache, pinging a search engine: an event. Changing the page: the registries above.

## Content type parts: `without()`

A `ContentType` subclass overrides the protected `without()` to switch parts of the common form off: `body`, `image`, `publication` (status and date), `author`, `excerpt` and `seo`. `supports($feature)` answers whether a record has a part: it is false for a part in `without()`, and for a taxonomy everything but `excerpt` and `seo` (a term is a name, an address and a description, always published). A part that is off leaves the form, has no validation rule and is never written: **a switched-off part keeps its stored value**, so switching it on again restores it. A type that overrides `supports()` itself should move to `without()`. The details (the public page, the list columns that follow) are in `docs/specs/content.md`.

## Hata's own entries in the targeted registries

On the content lists Hata registers columns only: the filter and form card registries start empty there.

Hata's own list actions are not registry entries since v0.30.0: they are the base list a resource's (and a content
type's) list compiles first, so a site changes them by name with `modify()`/`remove()` on the registries, or in the
resource's own override map (`recordActions()`: `'viewOnSite' => false`). Labels come from `hata::actions.<name>`.

| Placement | Name | What |
|---|---|---|
| record | `edit` | a link to the edit page, for a user who may `view` and `edit` the record (on a read-only resource it reads "View" and needs `view`), not in a trash |
| record | `view` | "View": a link to the same page, read-only, for a user who may `view` the record but not `edit` it (not on a read-only resource), not in a trash |
| record | `viewOnSite` | "View on site" in a new tab (`Resource::getPublicUrl()`), for a public record, only on a resource with public pages or its own `getPublicUrl()`; in a switched-off language it is drawn disabled, its tooltip (the language-off note) in its place; not in a trash ([resources](resources.md), "View on site") |
| record | `publish` / `unpublish` | `PublishRecord` / `UnpublishRecord` (`SetRecordStatus`), for a user who may `edit`, on a `Publishable` model whose form sets the publication, not in a trash |
| record | `delete` | `DeleteRecord`, confirmed naming the record (with the count of records under it in a tree); a record that may not go (`deletionDenial()`) shows the reason with no submit; on a `SoftDeletes` model it moves the record to the trash; not in a trash |
| record | `restore` / `forceDelete` | `RestoreRecord` / `ForceDeleteRecord` (asks first), in the Trash tab only |
| bulk | `delete`, `publish`, `unpublish` | as the record ones, for each selected record (one refused is kept and counted), not in a trash |
| bulk | `restore`, `forceDelete` | in the Trash tab only |
| toolbar | `reorder` | "Order" on a `reorderable()` resource: its list of one language, dragged (`ReorderRecords`; [resources](resources.md), "Order by hand") |
| toolbar | `emptyTrash` | `EmptyRecordTrash`, confirmed, in the Trash tab without a search, while it holds something the user may delete |

| Registry | Target | Key | Order | What |
|---|---|---|---|---|
| columns | `resources.*` | `removal` | 60 | the day a trashed record is deleted for good, in the Trash tab of a `SoftDeletes` model only |
| columns | `resources.*` | `status` | 30 | the record's state as a badge, shown only for a `Publishable` model, not in a trash |
| filters | `resources.*` | `locale` | 5 | the record's language, shown only for a `Translatable` model on a site with more than one content language |

A resource's own `table()` and `filters()` are compiled into entries under `resources.<key>`, keyed by the column's or filter's name, with the orders 10, 20, … in the order the resource declares them, so a module's entry slots between them and a site's `remove()` or `modify()` reaches them. A Hata page's are compiled the same way under `pages.<key>` when the page registers ([hata-pages](hata-pages.md)): `Hata::columns('pages.reports')->add(new TableColumn('origin', 'Origin', fn ($record) => …, order: 15))` draws a column between the page's first and second. A record action's record key is an int or a string (a list finds the record with `findListRecord()`, `recordQuery()` by key by default). A page's and a resource's actions are compiled per request by `ActionList::compile()` (above); an action's closures receive `$record`, `$records`, `$data`, `$arguments`, `$livewire`, `$user` and the `ListContext` by name or type.
