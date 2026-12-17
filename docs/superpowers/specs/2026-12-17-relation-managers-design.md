# Relation managers and list tabs — design

Date: 2026-12-17. Status: draft for the owner. Release target v0.28.0 (minor: `Repeater::asList()` is removed with no
alias, the list's built-in tabs move onto the new tab API).

## Intent

A resource's related records are today either rows edited inside the parent's form (`Repeater::relationship()`) or a
read-only card on the parent's edit page (`Repeater::relationship()->asList()`: the first three columns of the related
resource's table, 10 a page, an Add link to the related resource's create page with `?<fk>=<id>`). There is no way to
search, filter, act on, attach or detach related records from the parent, and no many-to-many management at all.

The owner's roadmap (2026-12-17) asks for Filament's relation managers and Filament's list tabs (`getTabs()`) in one
release, before the media library. The owner's rules apply: Filament's names where the meaning is the same (decision
94), but better than Filament where it can be (owner 2026-12-17: "maybe what Filament does is not quite right; if
there is something better, do it, else as in Filament"); the right structure now, before real sites; everything
extendable from code by a module; performance first.

The owner chose (2026-12-17), over Filament's model:

1. **Both modes**: create and edit in a modal (a flyout) for simple records, on the related resource's own pages for
   records with translations, publishing, addresses or a tabbed form.
2. **Automatic by default**: the related resource is found by itself, the mode is chosen by itself, the actions come
   from the relation's type. Filament makes the developer name all three.
3. **One declarative override map** for actions (and the same for tabs): an entry per action name, `false` turns an
   automatic one off, `true` turns an optional one on, a `Closure` changes it, an `Action` adds one. Nothing is hidden
   by writing filtering code (the owner rejected `array_filter` over `parent::` as the way to hide).

## Goals

1. **Relation managers** (`Hata\Resources\RelationManagers\RelationManager`), listed by `Resource::getRelations()`,
   drawn as tabs under the record on its edit page; `RelationGroup` folds several into one tab; the form may be the
   first tab (`hasCombinedRelationManagerTabsWithContent()`).
2. Each manager is **a table on the shared engine** (`HandlesRecordTable`, `HasListExtensions`, `TableView`): search,
   sort, filters, pages, record and bulk actions, tabs, empty state.
3. **Relation types**: `hasMany`, `morphMany`, `belongsToMany`, `morphToMany` (managed); `hasManyThrough` (read-only).
4. **Automatic actions** per relation type, with Filament's names (`create`, `edit`, `delete`, `associate`,
   `dissociate`, `attach`, `detach`, `restore`, `forceDelete`), each shown only to a user its permission allows.
5. **Two modes** for create and edit (above), chosen automatically, forced with `->modal()`/`->pages()` (see Design).
6. **The way back**: a related record opened on its own pages from a manager returns to the parent's manager tab after
   Save, and its header's back link names the parent.
7. **List tabs** (`getTabs()`, `Tab::make()->modifyQueryUsing()->badge()->icon()`, `getDefaultActiveTab()`) on resource
   lists, Hata page tables and relation managers; the built-in All / Published / Drafts / Scheduled / Trash become
   ordinary tabs of the same API.
8. **Modules extend all of it** by key: `Hata::relations('<resource key>')` adds a manager to a resource it does not
   own; `Hata::tabs()`, `Hata::columns()`, `Hata::filters()`, `Hata::rowActions()`, `Hata::bulkActions()` reach a
   manager under the target `relations.<resource key>.<relationship>`.
9. `asList()` is removed; `hata:relation-manager` generates a manager.

## Non-goals

- A general `Action::form()` (a site's action opening its own form; Filament's `->form()`): the next release, on the
  modal built here (owner 2026-12-17). Here the modal serves the automatic `create`, `edit` and `attach` only; a site's
  added action confirms and runs, as today.

- Relation managers on the create page (no record yet; Filament has none either) or on a view page (Hata has none).
- `hasOne`, `morphOne`, `belongsTo` managers (a `Select` or a form section edits those).
- Reordering related rows by drag in a manager (Filament's `reorderable()`): later, on the shared drag of decision 114.
- Managers nested inside a manager's modal.
- Tabs on a `TableWidget`.
- Import and export actions.

## Anti-goals

- **Any cost to an edit page without managers**: no query, no component, no markup.
- **A manager's table loaded before its tab is opened.** Only the open tab mounts its component (lazy); the others cost
  their count at most.
- **A query per tab badge.** Every count of a list's tabs (built-in and site's) is in the list's one count query, as
  today's status counts are; every manager's count is in one query on the parent.
- **A leak through a forged request.** A manager's Livewire request names its parent record: the parent, the user's
  permission on it, the related record's membership in the relation and the action's permission are checked again on
  every request.
- **An open redirect** through `?return=`.
- **A second engine.** Managers run on the shared table, form and save code (`SaveRecord`, the resource hooks), not on
  copies.

## Approaches considered

- **A. Filament as is.** A class per manager; every header, record and bulk action listed by hand; `$relatedResource`
  named by hand; the mode decided per action. Predictable, Filament's docs apply one to one; boilerplate in every site
  and no way to say "the defaults, minus one" but to rewrite the list.
- **B. Filament's names, Hata's defaults (chosen by the owner).** The same classes and method names
  (`RelationManager`, `getRelations()`, `table()`, `form()`, `RelationGroup`, `getTabs()`, `Tab`), with the related
  resource, the mode and the actions automatic, and one override map per manager. Filament code ports with small
  changes; a minimal manager is three lines.
- **C. No class.** `Relation::make('equipment')->...` inline in `getRelations()`. Short, but two ways to declare the
  same thing, and nothing for a module to subclass. Dropped.

## Design

### Part 1 — list tabs

`Hata\Tables\Tab` (Filament's name; Filament keeps it under `Schemas\Components\Tabs`):

| Method | Meaning |
|---|---|
| `Tab::make(?string $label = null)` | a tab; the label a translation key or a plain string, else the key made readable |
| `->label()`, `->icon()` | text and Flux icon |
| `->modifyQueryUsing(Closure(Builder): Builder\|void)` | narrows the list's query in this tab |
| `->badge(int\|string\|Closure\|null $badge = null)` | the badge; **called with no argument the badge is the tab's count**, read in the list's one count query |
| `->badgeColor(string)` | the badge's color (zinc by default) |
| `->visible(Closure(HataUser): bool)`, `->hidden(...)` | whether the tab shows |
| `Tab::trash()` | Hata's: `onlyTrashed()`, the trash's row and bulk actions, the trash's empty state; the built-in `trash` tab is one |

`getTabs(): array` on a `Resource`, a Hata `Page` with a table, and a `RelationManager`, **an override map over the
built-in tabs** (the owner's rule, above), keyed by tab key:

```php
public function getTabs(): array
{
    return [
        'scheduled' => false,                                          // drop a built-in tab
        'published' => fn (Tab $tab) => $tab->icon('check-circle'),    // change a built-in tab
        'vip'       => Tab::make('hata_resources.clients.tabs.vip')   // add a tab
            ->modifyQueryUsing(fn (Builder $q) => $q->where('vip', true))
            ->badge(),
    ];
}
```

- The built-in tabs are today's, as `Tab`s: `all`, `published`, `drafts`, `scheduled` for a resource that
  `publishes()` and `publishesInForm()`; `trash` (`Tab::trash()`) for a `SoftDeletes` model; for a related model with
  `SoftDeletes` in a manager, `all` and `trash` too. Their counts stay as today.
- An added tab goes after the built-in ones and before `trash` (my call: the trash stays last). A list with only `all`
  left and nothing added has no tab bar, as today.
- `protected static bool $automaticTabs = false;` drops every built-in tab: the map is then the whole list, as
  Filament's `getTabs()` is.
- `getDefaultActiveTab(): ?string` (Filament's name), else the first tab.
- The open tab is `?tab=` in the address on lists and pages, in the manager's own state in a manager. An unknown key
  falls back to the default, as today's `knownTab()`.
- `ListContext::$tab` carries any tab key; `isTrash()` reads whether the open tab is a `Tab::trash()` (not the key).
- A Hata page whose table is `records()` (an array, no query) reads `$this->activeTab` in `records()`;
  `modifyQueryUsing()` applies to `getEloquentQuery()` tables only, and a `badge()` with no argument on an array table
  is refused (no query to count in).
- A resource group keeps one set of tabs (its members already agree on publishing and trash).
- **Modules**: `Hata::tabs('<target>')` (`add`, `modify`, `remove` by key, on the registry base of decision 81),
  applied after the owner's map.
- **Cost**: unchanged for a list without the site's tabs; a site's tab with `badge()` adds one scalar subquery to the
  existing count query, not a query.

### Part 2 — the relation manager

```php
class EquipmentRelationManager extends RelationManager
{
    protected static string $relationship = 'equipment';
}
```

That is a whole manager when the related model has a resource: its table (columns, filters, record actions) and its
form come from that resource.

**Declaring** (Filament's names; instance methods, as Hata's `Resource` has them):

| Member | Meaning |
|---|---|
| `protected static string $relationship` | the relation method on the parent model |
| `protected static ?string $relatedResource` | the related resource; null finds it (`Resources::forModel()` of the related model) |
| `protected static ?string $title`, `$icon`, `$recordTitleAttribute` | the tab's label (else the related resource's `pluralModelLabel()`, else the relation name made readable), icon, the title of a record in dialogs |
| `table(): array` | columns; empty takes the related resource's `table()` (all its columns) |
| `filters()`, `defaultSort()`, `perPage()` (10), `emptyState*()` | as a resource's; empty takes the related resource's filters |
| `form(): array` | the modal's form; empty takes the related resource's (Part 3) |
| `pivotForm(): array` | the pivot's fields on a many-to-many relation (attach and edit) |
| `actions(): array` | the action override map (Part 3) |
| `getTabs()`, `getDefaultActiveTab()` | Part 1 |
| `modifyQueryUsing(Builder $query): Builder` | narrows the relation's query (Filament: `->modifyQueryUsing()` on the table) |
| `isReadOnly(): bool` | no create, edit, delete, attach or associate; false by default (true for `hasManyThrough`) |
| `canViewForRecord(Model $owner, HataUser $user): bool` | whether the tab shows (Filament's name; default below) |
| `getBadge(Model $owner): ?string`, `protected static bool $showsCount = true` | the tab's badge: the count by default |

**`Resource::getRelations(): array`** lists `class-string<RelationManager>` and `RelationGroup::make($label,
[A::class, B::class])->icon()` in tab order. `hasCombinedRelationManagerTabsWithContent(): bool` (false) makes the form
the first tab, labelled `getContentTabLabel()` (the record's `modelLabel()`; Filament's name). Instance methods
(Hata's resources are instances; Filament's are static: a deviation of the whole resource API, not of this release).

**Registration and checks.** The managers of a resource are checked when the resource is first used (like the related
lists today, so the related resource may register later): the relation exists on the model and is a supported type,
the manager's `$relationship` is unique in the resource, an own `form()` is refused on a `Translatable` related model
(translations need the related resource's pages). A module adds a manager with `Hata::relations('machines')->add(
OrdersRelationManager::class)`, `remove()` by relationship name.

**On the edit page.** Below the form, the full width of both columns (my call: Filament draws them below too), a card
with a tab bar (`flux:tabs`-like markup on Hata's own classes; Flux's tabs are Pro), one tab per manager or group, each
with its badge. With one manager and no combined form, no tab bar: the card's heading is the manager's title. The open
tab is `?relation=<relationship>` in the address (a group: its open member's), so a reload and the way back (Part 3)
land on it; none opens the first.

- Only the open tab's component is mounted (`<livewire:... lazy>` with the placeholder of the widgets); switching tabs
  is a full Livewire swap of that one component, not a page load.
- **Combined mode**: the form and the managers share the tab bar; the form tab is shown and hidden in the browser
  (Alpine), never unmounted, so its unsaved values and the leave-page warning stay; the Save bar shows on the form tab
  only (my call).
- **Counts**: one `withCount` query on the parent for every manager that shows a count (`$showsCount`), each counted
  over `modifyQueryUsing()` of its relation; read with the page, cached for the request.
- The record header and footer widgets stay where they are (above and below the form).

**The component.** `RelationManager` is a Livewire component (`HandlesRecordTable`, `HasListExtensions`,
`InteractsWithTable`, `InteractsWithForm` for the modal, `WithPagination` without the address), mounted with the
parent's key and its resource key, both `#[Locked]`. Every request: the parent is read again through its resource's
`getEloquentQuery()` (404 if gone), `canViewForRecord()` is checked (403), the browser may call only the listed actions
(the `BrowserCalls` rule of the list and form pages), and an action's record must be in the relation's query.

**Permissions** (the default `canViewForRecord()` and the actions' defaults):

| | With a related resource | Without |
|---|---|---|
| see the tab | `view` (or `edit`) on the parent, and `view` on the related resource | `view` (or `edit`) on the parent |
| `create` | `edit` on the parent and `create` on the related | `edit` on the parent |
| `edit` | `edit` on the related | `edit` on the parent |
| `delete`, `forceDelete` | `delete` on the related | `edit` on the parent |
| `restore` | `edit` on the related (as `RestoreRecord` and the list's `restore` require today) | `edit` on the parent |
| `attach`, `detach`, `associate`, `dissociate` | `edit` on the parent | `edit` on the parent |
| `edit` of the pivot fields only | `edit` on the parent (the related fields need `edit` on the related) | `edit` on the parent |

The related resource's `can()`, `deletionDenial()` and hooks apply to the records it owns.

**Registry target** `relations.<resource key>.<relationship>`: the manager's columns, filters, record and bulk actions
and tabs are compiled there (as a Hata page's under `pages.<key>`), so a module adds, changes or removes them by key.
`TargetedRegistry::chain()` gets `relations.*` → `relations.<key>.<relationship>` (a module reaches every manager
through `relations.*`). **What a manager takes from its related resource** (builder check, my call): the resource's
declared `table()`, `filters()` and `recordActions()` and the module entries on `resources.<related key>` (columns and
filters, so a module's column shows in the manager too), but **not** Hata's generic `resources.*` entries (edit, show,
view on site, delete, publish, restore, force delete, the status and removal columns): the manager's automatic actions
replace them, because they know the mode, the relation and the way back. `ListContext` gains `?RelationContext
$relation` (the parent record, its resource, the relationship) so a column or action can tell where it is drawn;
`$resource` is the related resource.

**Which records** (builder check, my call): the manager's query is the relation's query, narrowed by the related
resource's `getEloquentQuery()` (its scopes and the panel's `recordQuery()`) and then `modifyQueryUsing()`. The tab's
count applies the same constraints inside the one `withCount` (`withCount([rel => fn ($q) => …])`), and the
forged-request check finds an action's record in that same query.

**Content types and groups as the related resource** (builder check, my call): `Resources::forModel()` finds neither
(content types share `Entry`), so a relation to `Entry` is found as a manager without a resource unless
`$relatedResource` names one. A content type named there is allowed (it is translatable, so pages mode; the query is
narrowed by its `getEloquentQuery()`, i.e. its type); a resource group is allowed the same way and each row's links go
to `recordResource()` of that row, as a group's list does.

### Part 3 — actions, the two modes and the way back

**Automatic actions** by relation type (names are Filament's; `true` in the map turns on an optional one):

| Relation | Header | Record | Bulk | Optional (off) |
|---|---|---|---|---|
| `hasMany`, `morphMany` | `create` | `edit`, `delete` | `delete` | `associate` (header), `dissociate` (record, bulk) |
| `belongsToMany`, `morphToMany` | `attach`, `create` | `edit`, `detach` | `detach` | `delete` (record, bulk): the related record may be shared |
| `hasManyThrough` | — | — | — | — |
| related model with `SoftDeletes` | | in the trash tab: `restore`, `forceDelete` | the same | |

`associate`/`dissociate` are off by default (my call): knowing whether the foreign key is nullable takes a schema query
per request, and a non-nullable key makes `dissociate` fail; the site turns them on knowing its schema.

**The override map**, `actions(): array`, keyed by action name:

```php
public function actions(): array
{
    return [
        'dissociate' => true,                                          // turn an optional one on
        'delete'     => false,                                         // turn an automatic one off
        'create'     => fn (Action $a) => $a->label('hata_resources.machines.add_part'),
        'edit'       => fn (Action $a) => $a->hidden(fn (Part $p) => $p->locked),
        Action::make('import')->header()->action(fn () => …),           // add a header action
        Action::make('duplicate')->action(fn (Part $p) => …),         // add a record action
        BulkAction::make('archive')->action(fn (Collection $parts) => …),// add a bulk action
    ];
}
```

- A key not in the map keeps its automatic behaviour. `protected static bool $automaticActions = false;` drops every
  automatic action: the map's added actions are then all there is.
- `->header()` is valid in a manager's map only (refused elsewhere, which have no header slot); an added bulk action's
  closure is wrapped in a handler for the existing `Lists\BulkAction`, which takes a handler class.
- An added `Action` is a record action unless `->header()` (Hata's name: Filament puts header actions in a separate
  `headerActions()` list); `BulkAction::make()` (Filament's class name) is a bulk action. `Action` is the existing
  `Hata\Tables\Actions\Action`, extended with `header()`; `BulkAction` is new beside it, compiled to the existing
  `Hata\Support\Admin\Lists\BulkAction`.
- Every action keeps `visible()`, `hidden()`, `authorize()`; the automatic ones apply their permission (Part 2) before
  the site's closures.

**The modes** (`create` and `edit`), decided once per manager:

1. The manager declares `form()` → **modal** with that form.
2. Else the related resource exists. **Pages** when it is `Translatable`, `publishes()`, has a `publicAddress()`, its
   form has `Tabs` or fields sent `aside()`, or it needs what only the form page does (owner 2026-12-17): a relationship
   `Repeater` (child rows saved with the record), form cards (`Hata::formCards()` on its target), or `MenuItems`; else
   **modal** with the related resource's form. A manager's own `form()` refuses those three fields
   (`Field::problemIn(FormPlace::RelationManager)`, a clear message naming the field) — the modal runs on the shared
   form core alone (`InteractsWithForm`: plain fields, relationship `Select`, media, rich text, `Builder`), with no
   extraction from `ResourceFormPage`.
3. Else (no form, no resource) → no `create`/`edit`; `attach`/`detach` still work (their select needs
   `$recordTitleAttribute`, refused at first use without it).

`protected static ?string $mode = 'modal'|'pages'` forces one (pages needs a related resource; a forced modal over a
translatable resource is refused). The rule and the chosen mode are in the spec so a site can predict it.

**Modal mode.** A Flux modal, `variant="flyout"` (free; a side panel gives a long form room), on the shared form core
with a new `FormPlace::RelationManager` (what applies: the resource's fields but those needing a page — the address,
translations, the Publication card — which the mode rule already excludes). Saving runs `SaveRecord` with the related
resource when there is one (its hooks, `mutateFormDataBefore*`, validation, `unique()`), with the foreign key (or the
morph pair) set from the parent and locked; with an own form, the relation's `create()`/`save()`. `attach` opens a
modal with a searchable `Select` of records not yet attached (search over `$recordTitleAttribute`, 50 options a page,
the select's existing search) plus `pivotForm()`; `edit` on a many-to-many shows the related form and `pivotForm()` and
saves both in one transaction. `create` on a many-to-many runs `SaveRecord` for the related record and the attach
with `pivotForm()`'s values in its `$alsoSave`, so both commit or neither. A user with `edit` on the parent but not on
the related resource sees `edit` with `pivotForm()` alone. A success toast; the table refreshes; the tab's count is read again.

**Pages mode.** `create` links to the related resource's create page with `return` (the parent's edit address with
`?relation=`); `edit` links to its edit page with `return`. **The parent is tied by `return`, not by a form field**
(builder check, my call; today's `?<fk>=<id>` prefill only fills a `BelongsToSelect` the user may change, and there is
no morph field): when the create page has a valid `return` naming a parent and one of its relations whose related
model is this resource's, the page holds that tie `#[Locked]`, draws it read-only at the top of the form ("Adding to
<parent title>"), hides a `BelongsToSelect` of the same foreign key, and `SaveRecord` sets the foreign key (or the morph
type and id) after the hooks' `mutateFormDataBeforeCreate()`, as fixed attributes the form cannot change. The plain
`?<fk>=<id>` prefill of `asList()` goes with it. On a
many-to-many relation pages mode has no `create` (the new record would have to be attached on another page; my call:
`attach` covers it), `edit` still links.

**The way back** (`?return=`). The related resource's form page accepts `return` only as a path of the current panel
that names the parent's edit route (checked against the route, not by prefix), else ignores it. With it: the header's
back link reads the parent's title and goes there; Save of a new record goes there (to the manager's tab,
`?relation=`) instead of the new record's edit page; Save of an existing one stays as today, with the back link
still pointing to the parent. Delete goes there too.

### Part 4 — removing `asList()`, the generator, docs, demo

- Removed: `HasManyRepeater::asList()`, `ResourceForm::relationshipLists()`, `ResourceFormPage::relatedList()` and its
  partial, `ResourceRegistrationException`'s related-list case, their tests and spec text. The demo's `asList()` uses
  become managers.
- `hata:relation-manager <Resource> <relationship> [--attach] [--form]` writes
  `app/Hata/Resources/<Resource>/RelationManagers/<Name>RelationManager.php` and adds it to the resource's
  `getRelations()` (a generator changes a host file, as `hata:resource` does).
- Specs: resources (the related list replaced by "Relation managers", "The list" → tabs), hata-pages (tabs),
  admin-extensions (`Hata::relations()`, `Hata::tabs()`, the target), forms (`FormPlace::RelationManager`, the removed
  `asList()`); the website guide pages for resources and pages; decisions 118 (relation managers) and 119 (tabs as an
  override map over built-ins) with their one-line names in CLAUDE.md.
- Demo: a hasMany manager in modal mode, a hasMany over a translatable resource in pages mode, a belongsToMany with a
  pivot field, a site tab with a count on a list, a manager tab.

## Calls I made (for the owner to check)

1. Managers sit below the form, full width; the Save bar shows only on the form tab in combined mode.
2. `associate`/`dissociate` are off by default (`true` turns them on); `delete` on a many-to-many is off by default.
3. An added tab goes before Trash; Trash stays last.
4. Pages mode has no `create` on a many-to-many.
5. A tab's count shows by default (`$showsCount`); one query for all managers.
6. `->header()` on `Action` instead of Filament's separate `headerActions()`; `BulkAction::make()` keeps Filament's class.
7. Save of a new record opened from a manager returns to the parent; Save of an existing one stays on its page.
8. A modal is a flyout (side panel), not a centred dialog.

## Constraints

- Flux free only: tabs are Hata's own markup; the modal is `flux:modal` (`variant="flyout"`).
- Every admin screen looks good (shown to clients): the manager card, its tab bar and the flyout form get the same
  polish as the list and the form page.
- Livewire 4 class components; the manager is a component, the edit page stays one.
- Translations in `en` and `uk` for every new key (`TranslationParityTest`).
- No compatibility shims (no real sites yet).

## What is left to the builder

- The markup of the tab bar and the manager card (within the admin's existing look).
- How `InteractsWithForm` is mounted twice on one screen (the page's form and the manager's modal live in different
  components, so there is no clash; confirm).
- The exact placeholder while a manager loads.
- Test layout: a feature test per relation type, the modes, the way back, the forged-request checks, the tab counts in
  one query (`DB::getQueryLog()`), the registry targets; browser suite only if a drag appears (none planned).
