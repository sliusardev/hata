# Actions — design

Date: 2026-12-18. Status: approved by the owner (2026-12-18). Release target v0.30.0 (minor: `Hata\Tables\Actions\Action`,
`Hata\Tables\Actions\BulkAction`, `Hata\Support\Admin\Lists\{RowAction,BulkAction}`, `NoticeAction`,
`HasActionModal`, the `confirm/run/runPending…` trios, `RelationManager::actions()` and `Hata::rowActions()` are
removed with no alias).

## Intent

Hata has six ways to describe a button that does something and four ways to run one:

- a builder (`Tables\Actions\Action`, `Tables\Actions\BulkAction`) compiled into readonly registry entries
  (`Lists\RowAction`, `Lists\BulkAction`), `NoticeAction` (links only) and `Hata\Actions\Action` (notifications,
  v0.29.0, documented as the seed of this release);
- the row and bulk trios (`confirmRowAction`/`runRowAction`/`runPendingRowAction`, the same for bulk), the relation
  manager's header trio and its own flyout (`HasActionModal`, 748 lines), and hand-written methods with their own
  dialogs on the record page (`confirmDelete`/`delete`, `restore`, `confirmForceDelete`/`forceDelete`), the list
  page (`confirmEmptyTrash`/`emptyTrash`, its own Delete dialog) and the themes page; the list's Create button and
  the form's Save are written straight into Blade.

So a site cannot put a form in a row action, cannot add a button to a record page's header, cannot change the Delete
confirmation of a Repeater row, and a ready action (Replicate, Export) would have to be written once per placement.

The owner's roadmap (2026-12-17) asks for Filament's model: **one `Hata\Actions\Action` for every placement**, Hata's
built-ins rewritten as ready actions, one modal, custom action classes with a generator, module registries, and three
ready actions the owner wants: change a quote request's status (custom, the demo), `ReplicateAction` and
`ExportAction` (direct streamed download by default and `->queued()` with a notification; both required).

The owner chose (2026-12-18):

1. **The scope**: tables (record, inline, bulk, toolbar), headers (the list's Create, the record page's Delete,
   Restore, Force delete, View on site, Hata pages, relation managers with the flyout), the form's Save and Cancel
   (`getFormActions()`), fields (`suffixAction()`, `hintAction()` on any field; Repeater/Builder `addAction`,
   `deleteAction`, `cloneAction`, `reorderAction`, `collapseAction`), widgets and notifications. Out: the media
   library (rebuilt on actions in its own next release), Maintenance (a plain POST on purpose, so it works when
   Livewire is broken), the translations card and the language settings' dialogs (their own UIs, not action buttons).
2. **One runner per Livewire component, as Filament**: `InteractsWithActions` with `mountAction()`,
   `callMountedAction()`, `unmountAction()`, a stack of mounted actions, one modal per component. Rejected: keeping a
   runner per placement (the wrong structure under a new name) and a modal as a separate component fed by events
   (the action's closures need the host's record and context; an extra request).

Standing rules that apply: Filament's names where the meaning is the same (decision 94), better than Filament where it
clearly is (and say why); the right structure now, no shims, before real sites; everything extendable from code by a
module; override maps instead of filtering code (owner 2026-12-17, decisions 118, 119); performance first; polished
UI; `hata:` generators.

## Goals

1. `Hata\Actions\Action` (grown from v0.29.0's), `Hata\Actions\BulkAction`, `Hata\Actions\ActionGroup` with
   Filament's builder API (below), closures evaluated by parameter name and type.
2. `Hata\Actions\Concerns\InteractsWithActions` on every component that draws actions: Hata pages, the resource list
   and form pages, relation managers, table widgets, the themes page, the account pages that have a form.
3. One modal per component: confirmation, a form (`schema()`, `fillForm()`), steps (`steps()`), centred or
   `slideOver()`, nested actions (the stack).
4. Every placement in scope draws its buttons from actions and runs them through the one runner.
5. Hata's built-ins as ready action classes, each with Filament's default name.
6. Override maps per placement on resources, relation managers and pages; targeted module registries per placement.
7. Custom action classes (`getDefaultName()`, `setUp()`), `hata:action` generator.
8. `ReplicateAction`; `ExportAction` and `ExportBulkAction` with an `Exporter` class, XLSX and CSV through
   openspout, streamed by default, `->queued()` with a notification.
9. Testing helpers for sites and Hata's own suite.
10. The demo: "Change status" on quote requests (row, bulk and edit-page header), Replicate on equipment, Export on
    quote requests.

## Non-goals

- The media library, Maintenance, the translations card, the settings pages' dialogs (above).
- The form's leave-page dialog (Save and go): a navigation guard, not an action button; it stays as is. The account
  Security page's passkey dialog stays too (only its form's Save/Cancel move onto `getFormActions()`).
- `ImportAction` (Filament has it; no one asked). The `Exporter` design does not block one later.
- Keyboard shortcuts (`keyBindings()`), `badge()` counts on buttons, action-level rate limiting.
- Field actions added by a module's registry: a field's actions are declared on the field; a module changes a form
  through the form registries it already has (`Hata::formCards()`).
- Actions on the public site.
- A database table of exports (Filament's `exports` table): the queued file and its notification are enough.

## Anti-goals

- Two ways to do one thing: after this release there is no other runner, no other action class, no other confirm
  dialog in the scope above (`x-hata::confirm-modal` stays only for the out-of-scope screens).
- Any request cost on a page that only shows actions: no form is built, no modal rendered, no record queried for an
  action that is not mounted.
- An export that reads the whole table into memory, or that exports records the user cannot see in the list.
- A browser-supplied name, record key or argument that reaches an action the user is not shown.

## Approaches considered

**Runner.** (A, chosen) one runner per component as Filament: every button calls `mountAction(name, arguments,
context)`, the stack holds what is mounted, one modal draws its top. (B) the new class with today's runners: four
runners and several modals remain. (C) a modal component fed by browser events: the action's closures need the host's
record, list context and form; passing them across components is fragile and costs a request.

**Built-ins in a resource.** (A, chosen) override maps per placement, as the relation managers' `actions()` and
`getTabs()` already are: Hata's built-ins are there by default, a site writes `'delete' => false` or
`'delete' => fn (DeleteAction $a) => $a->modalHeading(...)`. (B) Filament's generated code: the generator writes
`EditAction::make(), DeleteAction::make()` into every resource. Rejected: every resource repeats Hata's list, a new
built-in never reaches existing resources, and the owner rejected hiding by filtering code (2026-12-17).

**Streamed export.** (A, chosen) the action hands the browser a signed, short-lived URL; a plain GET route rebuilds
the list's query and streams the file with openspout, row by row. (B) return `streamDownload()` from the Livewire
action. Rejected: Livewire buffers a download into the response (base64), so memory grows with the table.

## Design

### Part 1 — the action

`Hata\Actions\Action` (non-final, as now) keeps v0.29.0's API (`make`, `label`, `icon`, `color`, `button`, `link`,
`size`, `url`, `markAsRead`, `markAsUnread`, `close`, `dispatch`, `toArray`/`fromArray`) and gains Filament's:

| Group | Methods |
|---|---|
| Look | `iconButton()`, `outlined()`, `tooltip()`, `iconPosition()`, `extraAttributes()` |
| State | `visible()`, `hidden()`, `disabled()`, `authorize(string $ability \| Closure)` |
| Running | `action(Closure)`, `url(Closure\|string, shouldOpenInNewTab)`, `openUrlInNewTab()` |
| Modal | `requiresConfirmation()`, `modalHeading()`, `modalDescription()`, `modalIcon()`, `modalIconColor()`, `modalSubmitActionLabel()`, `modalCancelActionLabel()`, `modalSubmitAction(false)`, `modalWidth()`, `slideOver()`, `extraModalFooterActions()`, `modalContent(View)` |
| Form | `schema(array\|Closure)`, `fillForm(array\|Closure)`, `steps(array)` |
| Lifecycle | `before()`, `after()`, `beforeFormFilled()`, `afterFormFilled()`, `beforeFormValidated()`, `afterFormValidated()`, `$action->halt()` (stop, the modal stays), `$action->cancel()` (stop, the modal closes) |
| Result | `successNotificationTitle()`, `successNotification(Closure(Notification))`, `failureNotificationTitle()`, `failureNotification()`, `successRedirectUrl()`, `failureRedirectUrl()`, `$action->success()`, `$action->failure()` |
| Bulk | `BulkAction`: `deselectRecordsAfterCompletion()`, `fetchSelectedRecords(false)` (keys only), `chunkSelectedRecords(int)` |
| Class | `protected function setUp(): void`, `public static function getDefaultName(): ?string`; `make(?string $name = null)` (the constructor stops being final; `fromArray()` of a stored notification keeps working) |

**Closures** get their arguments by name, then by type, as fields do (`Field::evaluate()` grows into one shared
evaluator, `Hata\Support\Evaluator`): `$record`, `$records` (bulk), `$data`, `$arguments`, `$action`, `$livewire`,
`$user`, `$context` (`ListContext` in a table), `$model`, `$get`/`$set` in a field action. Typed `Model`,
`Collection`, `HataUser`, `ListContext`, `Action` resolve by type. Parameters are reflected once per closure (the
WeakMap the evaluator already keeps).

**Where an action is valid** is checked as fields do (`Field::problemIn(FormPlace)`): `Action::problemIn(ActionPlace)`
refuses what does not apply, naming the action and the place. `ActionPlace`: `Header`, `Record`, `Bulk`, `Toolbar`,
`Form`, `Field`, `Notification`, `Widget`. A notification's action may only `url()`, `markAsRead/Unread()`, `close()`,
`dispatch()` (it runs in Alpine, as today); a `BulkAction` only in `Bulk`; a field action has no `$record` list
context. Refused at registration, not when clicked.

**Labels.** An action without `label()` takes the owner's line (`hata_resources.<key>.actions.<name>`,
`hata_pages.<key>.actions.<name>`, today's rule), else Hata's (`hata::actions.<name>`) for a built-in, else
`Str::headline($name)`.

**Names** are Filament's camelCase (`forceDelete`, `viewOnSite`), checked by `^[a-z][a-zA-Z0-9]*$` (they travel in
`wire:click`). Today's kebab keys (`force-delete`) and Hata's `show`/`view` swap: `view` becomes Filament's read-only
`ViewAction`, View on site becomes `viewOnSite`.

**`ActionGroup::make([...])`** draws a dropdown (`label()`, `icon()`, `button()`, `iconButton()`, `color()`,
`tooltip()`, `dropdownPlacement()`); `->dropdown(false)` draws its actions inline with a divider. Record actions keep
decision 35: an action not drawn as a button or link goes into the row's "⋮" group.

### Part 2 — the runner

`InteractsWithActions` (trait) adds to a component:

```php
#[Locked] public array $mountedActions = [];   // [{name, context, arguments}]
public array $mountedActionsData = [];         // one form state per mounted action, the form binds to it

public function mountAction(string $name, array $arguments = [], array $context = []): void;
public function callMountedAction(array $arguments = []): mixed;   // submit of the top action
public function unmountAction(bool $cancel = true): void;
public function mountedActionStep(int $step): void;               // steps' Next/Back (validates the step)
```

- **Context** says where the action lives, so the runner finds it again: `['placement' => 'header']`,
  `['placement' => 'record', 'table' => 'main'|<manager key>, 'record' => <key>]`,
  `['placement' => 'bulk', 'table' => …]` (the selection is the component's own state, not the browser's list),
  `['placement' => 'toolbar', 'table' => …]`, `['placement' => 'form']`, `['placement' => 'field', 'form' =>
  'data'|'mountedActionsData.<i>', 'path' => 'parts.3.name', 'item' => <row key>]` (`form` names the bound form the
  field belongs to: the page's or a mounted action's; any other value is refused).
- **Field row buttons** (Repeater/Builder add, delete, clone, reorder, collapse) go through the runner too, one
  request per click as today's direct calls; drag calls `reorder` with `['item' => …, 'position' => …]` arguments
  (today's `moveRowTo` goes; the browser suite's drag tests move onto it). One way to do it.
- **Resolution**: `resolveAction(name, context)` asks the component's own placement method for that one placement
  (a component implements only the placements it has), builds the list once per request (memoized), and picks by
  name. A name not in the list is a 404 (`ActionNotFoundException`), as today.
- **Records** are found through the table's own `recordQuery()` (or the manager's), never by the browser's key alone;
  a record that is gone gives today's `recordGone()` toast and unmounts.
- **Checks**, at mount and again at call: `visible()`, not `hidden()`, not `disabled()`, `authorize()` and the
  built-in's guard (decision 104's `guard()` slot: a site's `authorize()` narrows, never widens). A failed check is
  a 403, before anything changes.
- **Without a modal** (no confirmation, form, steps or `modalContent`) mount calls at once: one request.
- **With a modal** mount fills the form (`fillForm`, hooks) and opens the modal; Submit validates the form, runs
  `before`, `action`, `after`, sends the success notification, redirects if asked, and unmounts. `halt()` keeps the
  modal; `cancel()` closes it; a `ValidationException` from the action shows on the form's fields;
  `ProtectedActionException` becomes the refused notification (today's `Notification::refused`).
- **The stack**: an extra footer action or a field action inside an action's form mounts on top; closing it returns
  to the one below with its data kept.
- **Url actions** are drawn as links and never mount (no request).
- `BrowserCalls::ACTIONS` loses the trios and the record page's own methods and gains `mountAction`,
  `callMountedAction`, `unmountAction`, `mountedActionStep`.

### Part 3 — the modal

One Blade component, `<x-hata::actions.modal />`, rendered once by each component's layout partial, draws the top of
the stack: Flux's `flux:modal` (free), centred, or `variant="flyout"` for `slideOver()` (v0.28.0's flyout, the look
moves here from `relations/modal.blade.php`). Heading, description, icon, the form (Hata's `fields` partial with the
action's state root), steps as a numbered header with Back/Next, footer with Cancel, Submit and extra footer actions.
Danger actions get the danger submit. It renders nothing when nothing is mounted.

**The form** is Hata's one `Form` core (decision 96). Two changes:

- **A state root.** A form binds to a component property path, `data` by default; an action's form binds to
  `mountedActionsData.<i>`. `StatePath::jsGet()` and friends take the root instead of the hard-coded `$wire.data`;
  `Get`/`Set`, rows (`HasRows`), `afterStateUpdated` and validation messages' keys follow it. The page's own form and
  an action's form live side by side on one component.
- **A new place**, `FormPlace::Action`: fields that need a record page (`aside()`, `Gallery` uploads bound to a
  record, `RelationManager`-only ones) refuse there through `problemIn()`.

**Steps.** `Hata\Forms\Components\Step::make('label')->schema([...])->description()->icon()`, valid only in
`steps()`. Next validates the current step's fields only.

### Part 4 — placements

| Placement | Declared by a site | Hata's built-ins (override keys) | Drawn |
|---|---|---|---|
| Record (row) | `Resource::recordActions()`, `Page::recordActions()`, manager `recordActions()`, `TableWidget::recordActions()` | `view`, `edit`, `viewOnSite`, `publish`, `unpublish`, `replicate` (off), `delete`; trash: `restore`, `forceDelete`; manager: `edit`, `delete`, `detach`, `dissociate`, … | "⋮" and inline (decision 35) |
| Bulk | `bulkActions()` (resource, manager) | `delete`, `publish`, `unpublish`, `export` (off); trash: `restore`, `forceDelete`; manager: `detach`, `dissociate`, `delete` | the selection bar |
| Toolbar | `toolbarActions()` (resource, page, manager) | trash: `emptyTrash`; `export` (off) | the search and filters row |
| Header | `getHeaderActions(string $page)` on a resource (`index`, `create`, `edit`), `getHeaderActions()` on a Page and a manager | `index`: `create`, `export` (off); `edit`: `viewOnSite`, `replicate` (off), `delete`, trash: `restore`, `forceDelete`; manager: `create`, `attach`, `associate` | the page title row; a manager's toolbar row (today's place) |
| Form | `getFormActions()` (resource, page) | `save`, `cancel` (and today's save-and-go variants) | under the form |
| Field | `->suffixAction()`, `->hintAction()` on any `Field`; `Repeater`/`Builder` `addAction()`, `deleteAction()`, `cloneAction()`, `reorderAction()`, `collapseAction()` (each `fn (Action $a) => …`) | those five | beside the field, in the row |
| Widget | `NoticeWidget::getActions()` (url actions) and `TableWidget` placements | – | the widget |
| Notification | `Notification::actions()` (as v0.29.0) | – | the toast and the bell |

**Override maps.** Every placement method above, on a resource, a page and a manager, is an override map exactly as
the managers' `actions()` is today (decision 118): `'delete' => false` drops a built-in, `'replicate' => true` turns
an optional one on, `'delete' => fn (DeleteAction $a) => $a->modalHeading(...)` changes it (returning another of the
same class replaces it, the guard kept), an unkeyed `Action::make('stamp')` adds one. A name with no built-in, or an
action of the wrong kind for the placement, is refused naming the owner. The manager's single `actions()` splits into
`getHeaderActions()`, `recordActions()`, `bulkActions()`, as a resource's.

**Module registries** (the `Hata` entry point, decision 81/83, targeted as today: `resources.*`, `resources.<key>`,
`content.*`, `pages.<key>`, `relations.*`, `relations.<res>.<rel>`, `widgets.<key>`):
`Hata::recordActions()`, `Hata::bulkActions()`, `Hata::toolbarActions()`, `Hata::headerActions($targets, page:)`,
`Hata::formActions()`, each `add()` / `modify()` / `remove()` over `Action` objects with an `order` (registries hold
the actions themselves; the readonly entry layer goes; action keys get their own camelCase pattern).

**The pipeline** (one for every placement and owner, as the relation managers' today; for resources this is a
change: their built-ins stop being registry adds on `resources.*`, and `Resources::OWN_ROW_ACTIONS`' refusal goes):
(1) the **base list**: Hata's built-ins for that owner and placement (a `BuiltInActions` per kind, grown from
`AutomaticActions`), (2) the **owner's map** (`'delete' => false`, closures, unkeyed adds), (3) the **registries**:
add, modify, remove, widest target first. So a module's `modify('delete')` works on Hata's Delete everywhere, and a
site's `'delete' => false` leaves a module's `modify('delete')` nothing to change (it is skipped quietly, as a
`remove()` of a missing key is today); a site that wants to override a module uses the registry in its own provider,
which runs after the module's.

**Gone and moved**: the list's Create link, Empty trash and its dialog, the list's own Delete dialog with
`deletionDenial()` (now inside `DeleteAction`: the modal shows the denial with no submit), the record page's Delete,
Restore, Force delete and their dialogs, the relation manager's header trio, `HasActionModal` (the manager's
create/edit/attach/associate become `CreateAction`, `EditAction`, `AttachAction`, `AssociateAction` with
`slideOver()` and the pivot's fields in `schema()`; the "pages" mode stays a url action), `AutomaticActions` (it
returns the ready actions), the themes page's builder calls, `NoticeAction`.

### Part 5 — ready actions

In `Hata\Actions\` (Filament's class names and default names):

`CreateAction` (`create`), `EditAction` (`edit`), `ViewAction` (`view`), `DeleteAction` / `DeleteBulkAction`
(`delete`), `RestoreAction` / `RestoreBulkAction` (`restore`), `ForceDeleteAction` / `ForceDeleteBulkAction`
(`forceDelete`), `ReplicateAction` (`replicate`), `ExportAction` / `ExportBulkAction` (`export`), `AttachAction`,
`DetachAction` / `DetachBulkAction`, `AssociateAction`, `DissociateAction` / `DissociateBulkAction`; Hata's own:
`ViewOnSiteAction` (`viewOnSite`), `PublishAction` / `PublishBulkAction`, `UnpublishAction` / `UnpublishBulkAction`,
`EmptyTrashAction` (`emptyTrash`), `SaveAction` (`save`), `CancelAction` (`cancel`).

Each is a thin UI class over the domain service that already does the work (`DeleteRecord`, `RestoreRecord`,
`PublishRecord`, `EmptyRecordTrash`, `SaveRecord`, …): the transaction, locks and rules stay where they are.

**`ReplicateAction`** (owner's rules): a copy of the record through `SaveRecord` in one transaction, with a new
unique slug (the resource engine's slug rule, decision 110), saved as a draft where the record publishes, alone in a
new translation group (no translations copied), the relations listed in `->relationships(['parts'])` copied (has-many
rows replicated, many-to-many re-attached with their pivot), media fields copied as references to the same files (no
file duplicated). `->excludeAttributes([...])`, `->beforeReplicaSaved(fn (Model $replica, array $data))`,
`->schema()`/`fillForm()` to edit fields before the copy, and by default a redirect to the copy's edit page
(`successRedirectUrl`). Off by default in the placements; a site turns it on with `'replicate' => true`.

**`ExportAction` / `ExportBulkAction`**:

```php
final class QuoteRequestExporter extends Exporter
{
    protected static ?string $model = QuoteRequest::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id'),
            ExportColumn::make('equipment.name')->label('Equipment'),
            ExportColumn::make('status')->formatStateUsing(fn (string $state) => __("…{$state}")),
            ExportColumn::make('created_at'),
        ];
    }
}

ExportAction::make()->exporter(QuoteRequestExporter::class)                     // streamed
ExportAction::make()->exporter(QuoteRequestExporter::class)->queued()           // queued, then a notification
```

- The modal offers the format (`->formats([ExportFormat::Xlsx, ExportFormat::Csv])`, XLSX first) and the columns
  (a `CheckboxList`, all on; `->columnMapping(false)` hides it). `ExportColumn`: `label()`, `state()`,
  `formatStateUsing()`, `enabledByDefault(false)`; relations through dotted names, eager-loaded once.
- **What is exported** is what the user sees in the list: the current tab, filters, search and sort, through the
  table's own `recordQuery()` for the user (a bulk export: the selected keys within it). `Exporter::modifyQuery()` for
  a site's own changes.
- **Streamed (default)**: the action stores the export's description (exporter, list target, tab, filters, search,
  sort, selected keys, columns, format, user id) in the cache under a random token for 5 minutes and sends the
  browser to `GET <panel>/exports/{token}` (signed). The route checks the user, rebuilds the query through the same
  list code, and streams with openspout (`lazyById` chunks of 500, one row in memory at a time); the page stays.
- **Queued**: the same description goes to `Hata\Jobs\ExportRecords` (the queue named in `config('hata.exports.queue')`),
  which writes the file to `config('hata.exports.disk')` (default `local`), under `hata-exports/<ulid>.<ext>`, and
  sends the user a database `Notification` with a Download action (a signed URL valid until the file is pruned) and a
  toast at once ("The export started"). A failure sends a danger notification. Files older than
  `config('hata.exports.keep_days')` (default 7) are pruned by the schedule.
- **Where** (owner 2026-12-18): resource lists, content types and relation managers, whose lists read Eloquent
  records. On a Hata page with array records, a resource group and a table widget `problemIn()` refuses it, naming
  the owner. The list's query moves out of the Livewire pages (`ResourceListPage`, `HasListExtensions`, the manager)
  into a class the page, the export route and the job all call, so all three build the same query.
- `openspout/openspout` is added to `composer.json`.

### Part 6 — custom actions and the generator

```php
final class ChangeStatusAction extends Action
{
    public static function getDefaultName(): ?string { return 'changeStatus'; }

    protected function setUp(): void
    {
        parent::setUp();
        $this->icon('arrow-path')
            ->schema([Select::make('status')->options(QuoteRequestResource::statusOptions())->required()])
            ->fillForm(fn (QuoteRequest $record) => ['status' => $record->status])
            ->action(fn (QuoteRequest $record, array $data) => $record->update($data))
            ->successNotificationTitle(__('hata_resources.quote-requests.status_changed'));
    }
}
```

`php artisan hata:action ChangeStatus` writes `app/Hata/Actions/ChangeStatusAction.php` (`--bulk` for a
`BulkAction`). A custom action works in every placement its `problemIn()` allows.

### Part 7 — testing helpers

Livewire testable macros, registered by the service provider for sites and Hata's own suite:
`mountAction($name, arguments:, record:, table:)`, `callAction($name, data:, record:, records:, arguments:)`,
`setActionData()`, `callMountedAction()`, `assertActionVisible()`, `assertActionHidden()`, `assertActionExists()`,
`assertActionDoesNotExist()`, `assertActionHalted()`, `assertActionMounted()`, `assertHasActionErrors()`,
`assertActionDataSet()`. Old tests on the trios are rewritten on them.

### Security

- Every call resolves the action from the server's own list for that placement and checks it again; the browser
  sends only a name, a context and arguments.
- A record key is looked up through the table's `recordQuery()` for the user; a field action's path must name a field
  of the bound form; a bulk selection is the component's own state, re-queried within `recordQuery()`.
- `mountedActions` is `#[Locked]`; `mountedActionsData` is browser-writable and is validated by the action's form
  before anything runs, as the page form is.
- The export route: signed, the token single-user (the user id in the description must match), the query rebuilt
  through the list's own permission-bound code; queued files are served only through a signed route that checks the
  owner; file names are ULIDs.

### Performance

Drawing a list or a page builds the action objects of its placements once per request (they are cheap value objects)
and asks each one's `visible`/`authorize` per record as today; no form, modal or extra query until a mount. A mount
without a modal is one request, as today's run. Exports stream in chunks; queued exports run off the request.

## Calls I made (for the owner to check)

Owner's answers to the builder check (2026-12-18): exports as above (Part 5, "Where"); `ViewAction` (`view`) is a
link to the record's page opened read-only (today's `show` renamed, no new page or modal); a read-only resource's
`edit` stays relabelled "View".

1. Built-ins in resources are override maps per placement (Approaches), the manager's `actions()` split the same way.
2. Names are Filament's camelCase; Hata's `show` becomes `view` (Filament's `ViewAction`) and View on site becomes
   `viewOnSite`; `force-delete` becomes `forceDelete`.
3. Header actions of a resource come from one `getHeaderActions(string $page)` (Hata has no page class per resource).
4. Registry methods are named by placement with Filament's words: `Hata::rowActions()` becomes
   `Hata::recordActions()`, plus `toolbarActions()`, `headerActions()`, `formActions()`.
5. Streamed export goes through a signed GET route, not a Livewire download (memory).
6. Queued export files are kept 7 days on the `local` disk, without an `exports` table.
7. The export modal lets the user pick columns and the format (Filament's `columnMapping`, default on).
8. `ReplicateAction` and `ExportAction` are off by default everywhere; a site turns them on per resource.
9. Testing helpers ship for sites, not only for Hata's suite.
10. A notification's action stays browser-only (`problemIn(ActionPlace::Notification)`).
11. One pipeline everywhere: built-ins as a base list, then the owner's map, then the registries (resources move off
    registry-added built-ins).
12. Repeater/Builder row buttons and drag go through the runner (one way), one request per click as today.
13. The leave-page dialog and the passkey dialog stay outside actions.
14. A field action's context names its form (`data` or a mounted action's), so a field action works inside an
    action's form too.

## Constraints

- Flux free only (`flux:modal`, flyout variant, dropdown); no Pro component.
- No shims: every old class and method named above is gone in this release, with the specs and the website guides
  updated in the same commits.
- Translations in `en` and `uk` (`TranslationParityTest`).
- Decision 35 ("⋮" by default) and 104's guard stay.

## What is left to the builder

- The exact evaluator move (`Field::evaluate()` → `Hata\Support\Evaluator`) and its cache.
- How each placement method is memoized per request, and how `TargetedRegistry` holds actions instead of entries.
- The state-root change across `StatePath`, `Get`/`Set`, `HasRows` and validation keys.
- The modal's markup inside the polished-UI rule, the steps header, the flyout width per `modalWidth()`.
- The export route's name and path inside the panel, the cache key shape, the job's retries.
- The order of the move inside each task, as long as each task ends green.

## Tasks (a plan follows after approval)

1. **The core**: `Action`, `BulkAction`, `ActionGroup`, `ActionPlace`, the evaluator, `InteractsWithActions`, the
   modal (confirmation, form with a state root, steps, slide-over, the stack), result notifications, the testing
   helpers; the table placements (record, bulk, toolbar) and page headers on Hata pages through the new registries.
2. **The move**: Hata's built-ins as ready actions; resource list and record pages, content types, relation managers
   (`HasActionModal` and the trios gone), widgets, the themes page, form actions, field actions (suffix, hint,
   Repeater/Builder); old classes removed; specs (resources, hata-pages, admin-extensions, forms, notifications) and
   the website guides; a new decision.
3. **ReplicateAction, the generator, the demo's Change status.**
4. **Exports**: openspout, `Exporter`, both actions, the route, the job, pruning, the demo's export; final review.
