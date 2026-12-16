# Blocks on the resource engine (roadmap item 7) — design and plan

Date: 2026-12-16. Status: approved by the owner and built (decision 114, v0.26.0). Branch `blocks-on-resources`.

## Intent

Blocks are the last part of the admin still running on a second engine. The block **form** already runs on the
resource engine: a `BlockType` is a `ContentType`, which is a `Resource` (decision 108). The **list** of blocks
("All blocks") and its actions still use content's old list code, kept since 6a as an allowed duplicate marked
"removed in roadmap item 7". So the same block is trashed, restored, deleted and published by two different code
paths: `DeleteRecord`/`RestoreRecord`/`ForceDeleteRecord`/`SetRecordStatus` from its form, and
`TrashEntry`/`RestoreEntry`/`DeleteEntry`/`SetEntryStatus`/`BulkEntries` from the list. Its trash is pruned by a
command of its own. The Positions tab is a one-off Livewire component.

The owner's rule (2026-12-16): what is right is done now, before real sites are built on Hata, so it never has to be
broken under them. The right end state is therefore one list engine, one set of record actions and every admin
screen on Hata's shared API (owner 2026-12-12). This item gets there. Nobody should see any change except new
addresses.

## Goals

1. "All blocks" is a resource list (`ResourceListPage`), listing every active block type the user may list in one
   list, as the owner asked on 2026-12-01: one page, a Type filter, a Position filter, one "New block" control.
2. Every write to a block, from its list or its form, goes through the resource actions. The trash of block types
   is pruned by `PruneRecordTrash`, like every other trash.
3. The Blocks screen is a cluster with two tabs, **All blocks** (the resource list) and **Positions** (a Hata Page with
   a view of its own). The tab bar, the menu entry and access come from the shared cluster code.
4. The old code is deleted, with no alias: `ListsEntries`, `EntryListQuery`, the `content/list-*` partials,
   `BlockListPage`, `BlockPositionsPage`, the `blocks/tabs` partial, `TrashEntry`, `RestoreEntry`, `DeleteEntry`,
   `EmptyEntryTrash`, `BulkEntries`, `SetEntryStatus`, `PruneEntryTrash`, `PruneContentTrash`
   (`hata:content-prune-trash`), and every "removed in roadmap item 7" marker in code and docs.
5. The two engine features this needs are general, usable by any site, and documented as such: **resource groups**
   and **resources in clusters**.
6. Per-request cost is no higher than today. The Blocks list's query count is constant whatever the number of blocks
   and block types (today four, asserted by `BlockListTest`), and stays within today's count plus at most one.

## Non-goals

- Block **forms** do not move: they stay at `<admin>/content/<type>/create` and `…/{record}/edit`, as resource forms.
- `entry_groups` and `block_placements` stay (placements, the home and menu links point at the group).
- `HasBlockSlug` stays. Its marker "removed in roadmap item 7" was wrong: a block record still needs an internal
  unique slug, since it has no public address. The marker is removed and the docblock says it is permanent.
- No new editor features. No change to how blocks are drawn on the public site.
- Content types other than block types do not join a cluster.

## Anti-goals

- An editor loses something the Blocks list has today:
  - the Type and Position filters and the Type and Position columns;
  - the status tabs with their counts, the trash and "Empty the trash" with its scope sentence;
  - the language filter, search, and row and bulk actions authorized per record by its own type;
  - the danger toast for picked records of types the user may not change;
  - the create control (a button, a dropdown, or the narrowed type first);
  - the redirect from a block type's old list address.
- A group becomes a block-only branch inside `ResourceListPage`. Anything block-specific stays in the blocks code
  (`BlocksResource`, its filters and columns); the list engine learns only the general "group" idea.
- A list action finds a record outside the group's query, or one a member would refuse: a row action is a 404, and a
  bulk action drops it (decision 83).
- A query per row, or per member type, when drawing the list.

## Approaches considered

**A. A resource group (chosen).** A new abstract `Hata\Resources\ResourceGroup extends Resource` holds member
resources over one model (here `Entry`; members are the active block types). Its base query is the union of its
members' scopes. The list engine stays single-resource: everything it asks of "the resource" the group answers.
Wherever a record is known, the engine asks `$resource->recordResource($record)`: a plain resource returns itself, a
group returns the record's member. Edit links, per-row permissions and the resource actions then work through the
member. This is a small seam in the engine (`ListContext::$resource` stays one resource), and blocks keep their own
types, fields, permissions and forms.

**B. A list of several resources.** `ResourceListPage` would hold a list of resources instead of one. Every
`$this->resource` would become a loop: tabs, counts, abilities, search, select and prune. This touches most of the
880-line list and every registered entry that reads `$context->resource`. More change for the same result.

**C. One "Block" resource with type as a field.** Block types would stop being resources, and the form would pick
its fields by type. That undoes decision 87/108 (each block type has its own fields, permissions and form),
duplicates what resources give, and is the "separate entity" the owner and I set aside on 2026-12-16.

Filament has no lists of several resources; this is a deliberate deviation, forced by the owner's one-list decision of
2026-12-01. Resources in clusters, by contrast, are Filament's own feature (`Resource::$cluster`), and Hata follows its
name and behaviour.

## Design

### Part 1 — shared actions and the resource group seam

**`Resource::recordResource(Model $record): Resource`** (new, public, not final): the resource that owns the
record's rules; `$this` by default. Every place in the engine that holds both a resource and a record asks it before
acting:
- the core list entries in `ResourcesServiceProvider` (the `$allows`/`$edits` closures, the Edit/View/"View on site"
  row actions' urls and permissions, the status column);
- the resource actions `DeleteRecord`, `RestoreRecord`, `ForceDeleteRecord` and `SetRecordStatus`, in `__invoke`
  per record (bulk too) and in `handle`;
- `HasListExtensions` where a row action is authorized and the record looked up.

The cost is a method call, no query.

**`Hata\Resources\ResourceGroup`** (abstract, `extends Resource`):
- `members(): list<Resource>` (abstract). Members must share the group's model; checked when the group registers, else
  `InvalidArgumentException`.
- `memberFor(Model $record): ?Resource` (abstract): finds a record's member from the record's own attributes (blocks:
  `type`), never by query. `recordResource()` returns it, or throws `AuthorizationException` when there is none.
- `getEloquentQuery()`: the members' own scopes combined. For one model with a discriminating column that is one
  `whereIn`, which the subclass writes; the base gives no generic union.
- Access goes through `can()`, the overridable seam under the final `allows()` (my call: no final method is opened).
  With a record, the record's member decides through its own `allows()`, its `readOnly()` included. Without one, the
  answer is true when any member's `allows()` is true (a "may list", "may create", "may delete some" question). The
  group itself is never `readOnly()`.
- The final `publishes()`, `trashes()`, `isTranslatable()`, `recordQuery()` and `tableColumns()` stay final. They
  read the shared model and the group's own settings, which the group sets to its members' common values.
- **A group owns nothing** (my call): no rows of its own, no permissions, no public pages, no sitemap lines, no
  search index, and no menu item (a cluster or a parent item shows it). It is registered in `Resources` so that the
  list, routes and list context find it. Every consumer that walks `Resources::all()` to act on data or to register
  something skips groups: the prune (otherwise members would be pruned twice), the reindex commands, the permission
  registration, the sitemap, `hata:content-check`, Site settings' content-type switches and the content route
  pattern. One predicate, `Resource::isGroup()`, is used for this. `BlocksResource` is not a `ContentType` and is
  never in `ContentTypes`.
- Search, the language filter and the Position subquery need nothing from the group: every member is `Entry`, with
  one `search_index`, one `locale` and one `entry_group_id`, as the Blocks list has them today.
- Entries a site registers for one block type (`content.<key>`) apply to that type's form, not to the group list.
  That is today's rule (blocks.md, "Registered entries"), kept.
- `allowedMembers(string $action, HataUser $user): list<Resource>`: the members allowing the action, asked once per
  request per action (memoised on the list request), used for the create control, bulk scope and Empty the trash.
- A group has no form of its own: `hasPage('create')`/`hasPage('edit')` false. Create goes to a member's create page
  (the list's create control lists `allowedMembers('create')`), and a row's edit url is its member's.
- `publishes()`, `trashes()`, `isTranslatable()`, `isSearchable` and the like are the members' common answer. The
  group refuses to register when its members disagree on publishing, trash or translation, since one list must have
  one set of tabs.

**Bulk actions on a group.** Each action runs per picked record through its member, as for any resource today.
Records the user may not change through their member are counted as refused, using the existing
`hata::resources.messages.refused_many` (one danger message). The Blocks list's own text ("…your role may not change
records of their types") becomes the group's refusal text through a
`ResourceGroup::refusedMessage(int $count): string` seam that defaults to the resources' line. The bulk dialog counts
only what it will act on, as today.

**`EmptyRecordTrash` on a group**: empties each member from `allowedMembers('delete')`, narrowed by the list's
language (and type) as now; search and position do not narrow it. Its dialog shows the scope sentence through a group
seam, `ResourceGroup::emptyTrashScope(ListContext): ?string` (null for a plain resource, which shows today's
dialog).

**`PruneRecordTrash`** drops its `BlockType` exception: block types are pruned like any content type, each over its
own scope and through the same `ForceDeleteRecord::purge` with `ContentType::purging()` that content types use now
(locks, emptied groups, placements through the foreign key). The `trash_days` cutoff, the rule that a value below 1
prunes nothing, and chunking are already the same as `PruneEntryTrash`'s. The builder compares the two once and
writes a test for each rule that block types relied on. `forResource()` of a group
prunes each member. `PruneEntryTrash`, `PruneContentTrash` and `hata:content-prune-trash` and its schedule line are
deleted.

**What a block delete does** is now `ForceDeleteRecord::purge` with `ContentType::purging()`: the group left empty is
removed, and its placement goes with it through the foreign key (as `BlockPlacementTest` asserts today, moved onto
`ForceDeleteRecord`). `DeleteEntry`'s locking (`lockForUpdate` on the records and their trashed descendants) is
already in `ForceDeleteRecord::purge` for every resource; the builder confirms it.

### Part 2 — "All blocks" on the resource list

**`Hata\Content\BlocksResource extends ResourceGroup`** (final, Hata's own, registered by `ContentServiceProvider`
when at least one block type is registered):
- key `blocks`, kind `Content`, model `Entry`;
- members: the active block types, in the registry's order (switched-off types leave, as today);
- list target `content.@blocks` (the chain `content.*`, `content.@blocks`), so Hata's Type and Position columns and
  every registered entry on that target carry over, and what a site registers for one block type (`content.<key>`)
  still applies to that type's form only;
- `memberFor($record)` by `type`; `getEloquentQuery()` `whereIn('type', members' keys)`.

**The Blocks list keeps everything it has today:**
- **Columns:** title with language chips, Type (only while more than one type is listed), Position (with its subquery
  on `block_placements`), status, date, and "⋮". There is no address line, no thumbnail and no "View": a group with no
  public address offers none, as a resource without one.
- **Type filter:** a registered filter of `BlocksResource`, `type` in the address (`?type=<key>`), drawn while two or
  more members are listable. It narrows the query, the counts, the list context's `types`, the bulk scope and Empty
  the trash. An unknown or unlistable key is ignored.
- **Position filter:** a registered filter, `position` in the address, with the options and the `_none`/`_other`
  values of today. It is a subquery with no query of its own, and the counts ignore it as today.
- **Clear filters** keeps the type. This is today's rule; the type is what the list is about. It is my call to keep
  it, through a filter flag `persistsOnClear()`, a general seam on filters.
- **Language** is the resource list's own (`content.@blocks.locale` remembered in the session); the list opens on
  "All languages" like other translatable resources (decision 108). **This is a visible change:** today the Blocks
  list remembers its own `content.list_locale`. My call, since the shared rule is the same everywhere.
- **Create:** the list's header control for a group: one member is a plain button with its create label; several
  make a `flux:dropdown` "New block" with an item per member; while narrowed to a type, that type's button comes first
  with the others beside it (`flux:button.group`). The empty state carries the same control. This replaces the
  resource list's single create button only when the resource is a group, via a group seam
  (`createActions(): list<Resource>` read by the header partial), not a block branch.
- **Old addresses:** a block type's `content/{type}` (`getListRedirectUrl()`) and `ContentType::adminListUrl()`
  of a `BlockType` lead to the Blocks list narrowed to the type (`?type=<key>`), keeping `tab`, `q`, `locale`, `sort`
  and `dir`.

**Deleted:** `BlockListPage`, its view `livewire/admin/blocks/index`, `ListsEntries`, `EntryListQuery`, the partials
`content/list-tabs`, `list-table` and `list-dialogs`, and the Entry actions of Part 1. Every test that exercised them
moves onto the resource list and the resource actions (`BlockListTest`, `BlockListPageTest`,
`BlockExtensionTargetsTest`, `EntryTrashTest`, `TaxonomiesTest`, `ContentColumnsTest`, `ContentListTest`,
`TreeTrashTest`, `BlockPlacementTest`).

### Part 3 — the Blocks cluster; resources in clusters; Positions as a Page

**Resources in clusters (Filament's feature).**
- `Resource::cluster(): ?string` (a `Cluster` class; null by default) and `Resource::slug()` within it.
- **Routes (my call, after Filament's `<cluster>/<resource>`):** a resource in a cluster has its pages under the
  cluster, at `<admin>/<cluster key>/<slug>` (list), `…/<slug>/create` and `…/<slug>/{record}/edit` (those it has),
  named `admin.<cluster key>.<slug>.index|create|edit`. It is registered by the cluster routes in `routes/admin.php`,
  not by its kind's routes, so `content/{resource}`'s pattern and `resources/{resource}` never see it. Every address
  of it already goes through `Resource::getUrl()` and `Panel::route()`, which learn the cluster's names. A cluster
  with a path of its own (outside the admin) holds pages only; a resource there is refused at registration.
- `ClusterController`'s redirect, the tab bar and the menu entry ask a resource's `allows('view')` the way they ask
  a page's `Pages::allows()`, through one small "cluster entry" interface over `PageEntry` and a resource entry. Its
  tab goes to its list.
- The cluster's `pagesOf()` and the tab bar include it, ordered by `navigationSort()`. Its own menu item is replaced
  by the cluster's, as a page's is.
- Its create and edit pages stay at their own addresses (for blocks: the members' `content/<type>/…`). Whether a
  resource's forms show the cluster's tab bar follows Filament (they show the cluster's sub-navigation). My call: the
  forms of a group's members count as the group's for the menu's current item (today's rule), and show no tab bar.
- The refusals of the cluster spec (key clashes, two entries at one slug) cover resources too.

**`Hata\Content\BlocksCluster`** (Hata's own, locked like the settings cluster; key `blocks`, title "Blocks", icon
`rectangle-group`, group Content, order 800, so the menu entry sits where it is today):
- **All blocks:** `BlocksResource`, slug `all`, at `<admin>/blocks/all`;
- **Positions:** a Hata Page with a view of its own (`Hata\Content\Pages\BlockPositionsPage`, key `block-positions`,
  slug `positions`), at `<admin>/blocks/positions`, named `admin.pages.block-positions`. Its permission is a closure
  "may list an active block type" (the list's rule), and its up/down actions are the page's own methods, allowed in
  `BrowserCalls` and authorized by `ReorderBlockPlacements` per type as today. The view moves to
  `hata::admin.blocks.positions` without its own tab partial.
- `<admin>/blocks` is the cluster's redirect to the first tab the user may open.

**Addresses that change:** `<admin>/blocks` (was All blocks, now the cluster's redirect), All blocks at
`<admin>/blocks/all` (route `admin.blocks.all.index`), Positions at the same address under a new route name
(`admin.pages.block-positions`). The routes `admin.blocks` and
`admin.blocks.positions` are gone, with no alias (no real site yet). The demo's links and the docs follow.

### Part 4 — drag to reorder, one shared mechanism (added by the owner 2026-12-16)

The owner likes the menu editor's drag and drop and wants the same everywhere items have an order. Today only
`MenuItems` drags (its own `menu-items.js`, a tree with levels); `Repeater` and `Builder` rows and the block positions
have only up and down buttons; `HasManyRepeater` rows use Livewire's `x-sort` (a different look, no levels).

- **One shared drag core, built from the menu's code**, not from a simpler library: the handle, the 5 px threshold,
  the ghost copy of the bar following the pointer, the dashed place of the same height, edge scrolling, Escape to
  cancel, RTL, and the move done by a server action (the browser never reorders the DOM itself). The menu then runs
  on that core with levels switched on and must look and behave exactly as today: visually nothing gets worse.
- **Flat lists:** `Repeater`, `Builder`, `HasManyRepeater` rows and the Positions page's rows drag on the same core
  with levels off. Filament's name: `->reorderable()` (on by default for these, as Filament; `->reorderable(false)`
  turns it off) — check the current field API first and keep its existing names where they exist.
- **Big rows:** only the handle starts a drag; the ghost shows the row's heading (its title, or the start of its
  rich text, as the collapsed bar already does), never a copy of the editors.
- **Buttons stay:** up and down (and the menu's move menu) remain for keyboard and phone; the server actions they call
  are the same ones the drop calls (`moveRow` gains a move-to-index form, or a sibling action; `moveChildRow` already
  takes from/to; Positions gets a move-to action under the same access rules as its buttons).
- **Extendable:** the core is one Alpine component in a lazy chunk, loaded only where a reorderable field or list is on
  the page; a module's own tree (categories, say) uses it with levels on. A read-only form draws no handle.
- **Cost:** no query added; one small shared script instead of the menu's own.

### Docs

- Decision 114 "Blocks run on the resource engine: a resource group, resources in clusters" (date, reason, cost),
  plus marks on decisions 87, 108 and 111 where they name item 7.
- Specs:
  - `blocks.md`: the Blocks page section rewritten onto the cluster, the group and the Positions page;
  - `resources.md`: resource groups, `recordResource()`, resources in clusters, and the prune without its block
    exception;
  - `hata-pages.md`: clusters hold resources;
  - `content.md`: the old list code and `PruneEntryTrash` paragraphs removed;
  - `admin-extensions.md`: `content.@blocks` list context;
  - `admin-menu.md`;
  - `package.md`: commands list, v0.26.0 notes.
- Website: the reference pages are copied at build. `start/installation.md` drops `hata:content-prune-trash`. A
  short "Resource groups" and "Resources in clusters" section goes in the website's resources guide.

## Calls I made (for the owner to check)

1. The Blocks list opens on "All languages" and remembers its language like every other list. This is visible:
   today it keeps its own memory.
2. Clear filters keeps the Type filter (today's rule), through a general `persistsOnClear()` on filters.
3. Addresses: `<admin>/blocks` redirects to the first allowed tab, All blocks is at `<admin>/blocks/all`, and
   Positions at `<admin>/blocks/positions`; no aliases for the old route names.
4. A resource in a cluster has its pages under the cluster's address, as in Filament; block forms stay at
   `content/<type>/…` (members are not in the cluster) and show no tab bar.
5. A group owns nothing (no permissions, rows, public pages or menu item), and every consumer that walks the
   resources to act on data skips it.
6. Access in a group goes through the overridable `can()`. No final method of `Resource` is opened.

## Constraints

- PHP 8.4, Livewire 4, Flux free only (`flux:dropdown`, `flux:button.group` are free).
- Every new translation key in `en` and `uk`.
- No shipped migration edited; this item needs no migration.
- Performance first: no query per row or per member; groups and clusters cost code only at registry build.

## What is left to the builder

- The exact route name of a resource listed in a cluster, within the cluster spec's rules.
- How `ResourceListPage` reads the group's create control and Empty-the-trash scope (seams on `ResourceGroup`, no
  `instanceof BlocksResource` in the engine).
- Whether `memberFor()` returning null for a record (a type switched off since the page was drawn) is a 404 for a
  row action or a "record gone" toast; follow the shared "record gone" rule.

## Plan

Branch `blocks-on-resources`. Each task: tests first for new behaviour, focused tests, phpstan on touched paths,
Pint, one commit (or a few), then a task review. At the end: 3-DB suites, the final review, the browser pass, then I
ask about merge, push and the v0.26.0 tag.

1. **Task 1 — the group seam and shared actions (Opus).**
   - `recordResource()` threaded through the core list entries, `HasListExtensions` and the resource actions.
   - `ResourceGroup` (members, `memberFor`, `allows`, `allowedMembers`, registration checks, the refusal and scope
     seams).
   - `EmptyRecordTrash` and `PruneRecordTrash` over groups and block types.
   - Delete `PruneEntryTrash`, `PruneContentTrash` and the schedule line.
   - Tests: a workbench group of two content types (unit and feature), prune of block types, `BlockPlacementTest` on
     `ForceDeleteRecord`.
   - The Blocks list still runs its old code at the end of this task. Only the prune changes for it, so the suite
     stays green.
2. **Task 2 — resources in clusters (Opus), generic, no blocks yet.**
   - `Resource::cluster()`/`slug()`, the cluster routes and names, `getUrl()`/`Panel::route()` under a cluster.
   - The cluster entry interface for `ClusterController`, the tab bar and the menu entry; the refusals.
   - Tests on a workbench site resource in a workbench cluster beside a page: addresses, names, tabs, access,
     redirect, menu, and the refusals.
3. **Task 3 — the Blocks cluster (Opus).**
   - `BlocksResource` (the group), its Type and Position filters and the `persistsOnClear()` seam.
   - The group create control and the Empty-the-trash scope in the list's views.
   - `BlocksCluster` with All blocks and `BlockPositionsPage` (a Hata Page); the menu entry from the cluster.
   - The redirect from a block type's list and `adminListUrl()`.
   - Delete `BlockListPage`, `ListsEntries`, `EntryListQuery`, the `content/list-*` partials, the Entry actions, the
     old Positions component, the tabs partial and the routes `admin.blocks*`.
   - Tests move per Part 2, with the list cost tests kept: 2 blocks of 1 type and 12 blocks of 4 types make the same
     number of queries. Tests for the Blocks menu, the tabs, access and the Positions page.
3b. **Task 3b — drag to reorder (Opus), Part 4.** Extract the shared core from `menu-items.js`, move the menu onto
   it unchanged, then `Repeater`/`Builder`/`HasManyRepeater` rows and the Positions page. Tests: the server move
   actions (to-index, bounds, read-only refused, access on Positions), the menu's existing tests unchanged; a browser
   pass in Task 4 drags in each place. `npm run build`, `dist/` committed.
4. **Task 4 — docs and demo (me, inline).** Decision 114, specs, website, demo links and a browser pass of the demo's
   Blocks screen (both tabs, filters, create, trash, positions) in headless Chrome.

Then the final review (Fable, this is a big one), 3-DB suites, fixes, and the owner's call on merge, push and tag.

## Deviations in Task 3 (the builder, 2026-12-16)

- **The Type filter's address is `?filter[type]=<key>`**, not `?type=<key>`: it is a registered `TableFilter` like
  every other list filter. `BlockType::getUrl('index')` and the redirect from `content/<type>` write it.
- **`BlocksResource` is always registered**, available (`isAvailable()`) only while an active block type exists.
  Block types are registered at runtime by tests and modules, and the cluster's routes must exist when the routes are
  loaded. Without a member its list is a 404 (as any unavailable resource) and Positions is a 403.
- **`Page::permission()` may return a `Closure(HataUser): bool`**, which decides alone with no gate, so a super admin
  is refused too. Positions uses it (an active block type the user may view, edit or create). A gate would let the
  super admin through `Gate::before` while no block type exists.
- **Positions stores its own content width** (`hata.content-width.pages.block-positions`), as every page of a cluster
  does (the Maintenance tabs), and no longer shares All blocks' `blocks` section.
- **New general list seams:** `TableFilter::$rowsOnly` (Position narrows the rows; the tab counts and Empty the trash
  ignore it) and `TableFilter::$persistsOnClear` / `Filter::persistsOnClear()` (Type survives Clear filters and does
  not count as "filtered", so a type with no blocks shows "nothing yet" with its create control).
  `ResourceGroup::listedMembers()` (the members the filters list: the context's types, the create order) and
  `createActions()`; `Resource::createLabel()`; `TableView::$emptyActions` (the empty state's create control).
- **`AdminMenuItem::$current` adds to the route match** (or), instead of replacing it, so a cluster entry lit by
  `Resource::activatesClusterMenu()` keeps its own routes.
- **The engine's own wording and hooks replace the Blocks page's:** the list heading is "All blocks" under the
  cluster title, the empty texts are the resource list's, and the data-test hooks are the shared ones
  (`create-record*`, `list-filter-type`, `list-filter-position`, `row-action-<key>-<id>`, `cluster-tab-*`).
- **A term's status refused is an `AuthorizationException`** from `SetRecordStatus`, where the deleted
  `SetEntryStatus` silently kept it.
- **The SQLite race test of the deleted `DeleteEntry`** (a child restored between the purge's selection and its
  delete survives) is dropped with it. `ForceDeleteRecord` locks its rows (`lockForUpdate()`), but its deletes run
  by the selected keys without checking the row is still trashed, so on SQLite, which has no row locks, the guarantee
  does not hold. A follow-up for the engine, not part of this task.
