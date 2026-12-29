# Admin menu

The admin sidebar is built from a registry, `Hata\Support\Admin\AdminMenu` (a singleton, on the shared base of `docs/specs/admin-extensions.md`; reached as `Hata::menu()`). Hata's own sections
(dashboard, the home page, content types with their taxonomies, blocks, media, form messages and forms, users, roles, site settings, themes,
site security, maintenance, the account link)
register through it in `HataServiceProvider::registerAdminMenu()` and `ContentServiceProvider`; a module registers
its own in a provider's `boot()`. The sidebar (`layouts/app/sidebar.blade.php`) renders `AdminMenu::for($user)`.

Every panel has its own menu of the same class ([panels](panels.md)): `Hata::menu()` is the admin's,
`$panel->menu()` another panel's. The layout renders the chrome panel's menu. Resource and page items are
registered on each panel's menu for what appears in it, with routes and active patterns under the panel's names
(`<id>.resources.*`, `<id>.pages.<key>`). In a non-admin panel an undeclared group is taken from the admin's
declaration or created implicitly; the admin's own menu still leaves out an item of an undeclared group.

## API

- `group(string $key, string $label, int $order, bool $collapsible = false)`: declares a group (a heading). A collapsible group
  can be folded in the sidebar; its state is kept per browser (see "Collapsible groups"). Hata's groups: `platform` 10,
  `content` 100 (collapsible), `forms` 150 (collapsible), `administration` 200 (collapsible), `account` 300, and `data` 700 (collapsible,
  "Data", the resources and Hata pages, drawn only when it has items: [resources](resources.md),
  [hata-pages](hata-pages.md)); a module picks a number between them.
- `modifyGroup(string $key, Closure $change)`: changes a declared group (`label`, `order`, `collapsible`) when the menu is built,
  whenever the call is made: `Hata::menu()->modifyGroup('content', fn (array $group) => [...$group, 'collapsible' => false])`.
  A group that is never declared is skipped.
- `add(AdminMenuItem $item)`: adds an item; the same key replaces the earlier one.
- `remove(string $key)`: hides an item by key for good (also a Hata or lazy one, such as a content type's `content.posts`),
  whatever the call order; to replace an item, `add()` one with the same key. `modify(string $key, Closure $change)` changes
  an item when the menu is read (`fn (AdminMenuItem $item) => $item->with(order: 5)`). A key that is not there is skipped
  and listed by `php artisan hata:admin` (`docs/specs/admin-extensions.md`). Hata registers its entries while the
  application boots, before any provider's `boot()`.
- `lazy(Closure(): iterable<AdminMenuItem>)`: items worked out on every render, for items that follow data which
  changes after boot (the content types and their on/off switch). The closure runs on every sidebar render: keep it
  cheap and make no queries. A lazy item with the same key as a fixed one overrides it.
- `for(HataUser $user)`: the groups in order, each with the items the user may see; empty groups are dropped.

`AdminMenuItem(key, label, icon, route, permission, group, order = 100, activePattern = null, parent = null,
routeParameters = [], current = null, badge = null)`:

- `key`: lowercase letters, digits, hyphens and underscores, in segments joined by dots (`content.blog_posts`): wider than other
  registries, because content type keys have that alphabet.
- `label`: a translation key or a plain string (passed through `__()`).
- `icon`: a Flux icon name (outline; the solid variant is used while the item is current).
- `route`: a route name; the URL is built with `route()`, never by hand (the admin path is configurable).
- `permission`: a gate ability (`can`), a `Closure(HataUser): bool`, or `null` for any signed-in user. Hata's admin
  items also require `admin.access`; a module's item should too (`fn ($u) => $u->can('admin.access') && ...`).
- `activePattern`: a `routeIs()` pattern, by default the route itself; several are joined with `|`
  (`admin.users.*|admin.roles.*`; the "My profile" item uses `account.*`).
- `routeParameters`: passed to `route()`; the item is current only while the current route has the same values for
  them (one `admin.content.index` route serves every content type).
- `parent`: the key of an item in the same group it is nested under; it is listed right after its parent whatever its
  own order (taxonomies under their type).
- `current`: a `Closure(): bool` that makes the item current **besides** the route match (or'ed with `activePattern`
  and `routeParameters`, asked only where they do not match; until v0.26.0 it replaced them), for pages a route name
  cannot tell apart: Blocks is current on the forms of
  block types, which share `admin.content.create|edit` with every type. It runs on every admin page, so it must not
  query.
- `badge` (Filament's navigation badge): a `Closure(): int|string|null`, a number or a short text drawn after the label, in
  the sidebar and in a panel's top navigation; null, 0 and an empty text draw none, a number above 99 is "99+"
  (`badgeText()`). Asked only when the item is drawn, so never for a user who does not see it, but on every admin page: it
  reads a cache, not the database. The menu is drawn with the page, so a badge follows a change on the next page.

## Submenus

An item with children is drawn as a parent with a collapsible submenu (`AdminMenu::tree()` folds a group's visible items
into rows: an item with its visible children). The parent keeps its link; a chevron button on its right
(`data-menu-submenu-toggle`, `aria-expanded`, `aria-controls="menu-sub-<key>"`, labelled `hata::common.menu.toggle_submenu`)
folds and unfolds the children, drawn indented with a thin guide line. The section you are in (the parent or a child is
the current page, `data-menu-current` on `[data-menu-parent]`) is open on the server; any other submenu is folded unless
the browser kept it open: the open parents are a list of item keys in `localStorage` under `hata.menu.open-items`,
applied by the sidebar's inline script before paint. A child whose parent is hidden from the user is a row of its own,
with no toggle. One partial (`hata::partials.admin.menu-items`) draws the rows of both group kinds. No server cost.

## Clusters of pages

A Hata page in a cluster ([hata-pages](hata-pages.md) → Clusters) has no item of its own: its cluster has one, made by
the pages' lazy items in `ResourcesServiceProvider::pageMenuItems()` (one `Pages::all()` per menu build). Its key is
the cluster's key (`reports`; reach it with `Hata::menu()->modify('reports', …)` or `remove('reports')`), its label,
icon, group and order the cluster's `title()`, `navigationIcon()`, `navigationGroup()` and `navigationSort()`, its
route `admin.clusters.<key>` (a redirect to the first tab the user may open). It is shown to a user with
`admin.access` who may open at least one of the cluster's pages, and is current on all of them and on the routes
named under them (`activePattern` `admin.clusters.<key>|admin.pages.<page key>|admin.pages.<page key>.*|…`, a
resource of the cluster's `admin.<cluster key>.<slug>.*`), and wherever a resource of it says so
(`Resource::activatesClusterMenu()`, as the item's `current`). The pages'
own `navigationGroup()`, `navigationIcon()` and `navigationParentItem()` are not read; a page outside a cluster keeps
its item `pages.<key>`. No query: the checks run on the user already loaded.

## The Blocks item

The block types ([blocks](blocks.md)) are never items of the menu of their own. The item `blocks` is the entry of
Hata's own Blocks cluster (`Hata\Content\BlocksCluster`, made like every cluster's entry, "Clusters of pages" above):
"Blocks", icon `rectangle-group`, group `content`, order 800 (after the content types, before the media library),
**no submenu**, route `admin.clusters.blocks` (the redirect to the first of its tabs the user may open: All blocks at
`admin.blocks.all.index`, Positions at `admin.pages.block-positions`; [blocks](blocks.md), "The Blocks cluster and its
menu entry"). It is shown to a user with `admin.access` who may open one of the tabs (a user who may list at least one
active block type, from the registries: no query) and left out while every block type is off. It is current on both
tabs' routes and, through its `current` closure (`BlocksResource::activatesClusterMenu()`: the route's `resource`
parameter, from the registry, no query), on the create and edit forms of block types, never on another type's pages.
Until 2026-12-01 it was a parent with Positions and an item per block type as its children; until v0.26.0 it was an
item of `ContentServiceProvider` leading to `admin.blocks` (decision 114). The taxonomies' submenus under their types
are unchanged.

## The Home page item

With the home page type on (`hata.content.home`, [content](content.md), "The home page type") `ContentServiceProvider`
adds `content.home` ("Home page", `hata::content.types.home.plural`, icon `home`, order 50 from
`HomeType::navigationSort()`: first in the content group, before every content type's item, which start at 100) to
`admin.content.index` with `resource=home`, whose list address opens the home form. It is shown to a user with
`admin.access` and `home.view` (or `home.edit`); none while the type is off. No query.

## The items of the public forms

Two fixed items in a group of their own, `forms` (150, after the content, [inbox](inbox.md)): `forms` ("Forms", 10, for
`forms.view`) and `form-messages` ("Messages", icon `inbox`, 20, for `form-messages.view`), whose badge is the count of new
messages (one cache read).

## The items of the payments

The group `payments` ("Payments", 155, collapsible; [payments](payments.md)): `payments` (icon `banknotes`, 10, for `payments.view`) and `payment-gateways` ("Payment
gateways", icon `credit-card`, 20, for `payment-gateways.view`). No badge and no query.

## Messages and channels

The group `messaging` ("Messages and channels", 160, collapsible; [channels](channels.md)): `channels` ("Channels", icon `paper-airplane`, 20, for
`channels.view`); before it `outgoing-messages` ("Templates", icon `envelope`, 10, for `outgoing-messages.view`, shown only while a
message is declared, [outbox](outbox.md)).

## The redirects item

`redirects` ("Redirects", icon `arrow-uturn-right`, Administration, 25, for `redirects.view`; [redirects](redirects.md)).

## The site security item

The cluster `site-security` in `administration`, order 38, before Maintenance, for whoever has `security.view` ([security](security.md)).

## The site settings item

The "Site settings" item (Administration group, the cluster `settings`, `admin.clusters.settings`, `/admin/settings`) has
no fixed permission: it is the entry of the cluster `Hata\Pages\SettingsCluster` and is shown when the user may open at
least one of its pages, decided from the pages' permissions alone (no query is made). Hata's own pages need
`settings.edit`; a module's page with its own permission shows the item to users who have only that one
(`docs/specs/site-settings.md`, `docs/specs/hata-pages.md`).

## Collapsible groups

A collapsible group is Hata's own markup (not Flux's expandable group), so it looks like every other group: the same small uppercase heading, here a button with a chevron on the right, and the items without an indent. Folding sets `hidden` on the items and `aria-expanded` on the button. Which groups are folded is kept per browser in
`localStorage` under `hata.menu.collapsed` (a list of group keys) and applied by an inline script in the sidebar before
the first paint; the group that holds the current page is always open. Hata's `content` and `administration` groups are
collapsible. No server cost.

The "View site" link is in the desktop top bar (`docs/specs/admin-extensions.md`); the sidebar keeps it only below `lg`.

## Order

Groups by `order`, items in a group by `order`; ties keep the order they were added in (fixed items first, then lazy
ones). Children follow their parent in their own order. A child is shown even when its parent is hidden from the user.

## Mistakes in a registration

An item in a group that was never declared, a parent that is not an item of the group, a parent cycle, or a route that
is not defined (checked for every item, not only the ones the user sees) throws a `LogicException` naming the item, in the `local` and `testing` environments, so a module's own tests
fail. Elsewhere the item is skipped and a warning is logged. Other
errors (a missing route parameter, for one) are never swallowed.

Tests: `tests/Feature/Admin/AdminMenuTest.php` (an explicit list of today's sidebar, visibility per kind of user,
current state, and the rules above); `tests/Feature/Admin/Blocks/BlocksMenuTest.php` (the one Blocks item, per permission
and switch, where its link leads and where it is current).
