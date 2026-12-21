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
its name as a sentence (`forceDelete` is "Force delete"; owner 2026-12-18: Hata's own labels are sentence case, not
`Str::headline()`). A field of the action's form is labelled by the owner's line beside it
(`….fields.<name>`), else the content lines, else the headline of its name (as a relation manager's form).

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

**Deferred (owner 2026-12-19):** `ExportAction`, `ExportBulkAction`, the `Exporter` and the list query moved out of
Livewire are not in v0.30.0; they come in a later release on this design (Part 5). Review focus 4 and the demo's
export go with them. `ReplicateAction` is deferred the same way (owner 2026-12-19), with Review focus 5 and the
demo's Replicate on equipment.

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

# Implementation plan

> **For agentic workers:** use superpowers:subagent-driven-development task by task. Steps use `- [ ]`. Work on the
> branch `actions`; merge, push and the tag `v0.30.0` only after the owner's yes.

**Goal:** one `Hata\Actions\Action` run through one runner per component in every placement in scope, Hata's
built-ins as ready actions, `ReplicateAction`, `ExportAction`, `hata:action`.
**Architecture:** the action and its runner (`InteractsWithActions`, one modal) first, on Hata pages and tables;
then every other placement moves onto it and the old classes go; then the ready actions that need new domain code.
**Tech stack:** PHP 8.4, Laravel 13, Livewire 4, Flux free, Pest 5, openspout (new).

## Global constraints

- Filament's names (decision 94); camelCase action names `^[a-z][a-zA-Z0-9]*$`. No shims: every class and method
  the header of this document lists is removed in the task that replaces it.
- Flux free only. Every new translation key in `en` and `uk` (`TranslationParityTest`); built-ins' labels under
  `hata::actions.<name>`.
- Performance: rendering a list or page builds no form, modal or query for an action that is not mounted; a mount
  without a modal is one request.
- Security: every call resolves the action from the server's own list and re-checks visible/hidden/disabled/authorize
  and the guard at mount and at call; records only through `recordQuery()`.
- Tests: Pest, focused runs per task (own + nearest files), `vendor/bin/phpstan analyse <touched paths>`, Pint; the
  full suite only at the end. Never `pest --parallel`.
- Each task updates the specs it touches in the same commit (resources, hata-pages, admin-extensions, forms,
  notifications, widgets, package) and the matching `website/` guide for site-facing API.
- After `npm run build`, run `php artisan vendor:publish --tag=hata-assets --force` in the demo.

## Review focus

1. A forged call: an unknown name, an action hidden or unauthorized for that record, a record key outside the tab or
   the user's `recordQuery()`, a bulk selection with a foreign key, a field action whose `form`/`path` names nothing:
   each a 404/403, nothing changed. (Task 1 tests the runner; Task 2 one per moved placement.)
2. Two forms on one component: the record page's form with unsaved edits, then an action with `schema()` opened,
   validated with an error, cancelled: the page form's state, errors and leave-page warning are untouched. (Task 1.)
3. The stack: a field action inside an action's form, cancelled, returns to the action with its data kept; closing
   the outer one clears both. (Task 1.)
4. An export of a filtered, searched, sorted list on a tab, by a user who sees only some records: exactly the rows on
   screen across all pages, in that order, nothing more; a token reused by another user or after 5 minutes is
   refused. (Task 4.)
5. Replicate of a published content record with translations, a slug and media: a draft, a new unique slug, a new
   group with no translations, media referencing the same files, the original untouched. (Task 3.)

## File map

- Create `src/Actions/{BulkAction,ActionGroup,ActionPlace}.php`, `src/Actions/Concerns/InteractsWithActions.php`,
  `src/Actions/Exceptions/ActionNotFoundException.php`, `src/Support/Evaluator.php`,
  `src/Actions/{Create,Edit,View,Delete,DeleteBulk,Restore,RestoreBulk,ForceDelete,ForceDeleteBulk,Attach,Detach,DetachBulk,Associate,Dissociate,DissociateBulk,ViewOnSite,Publish,PublishBulk,Unpublish,UnpublishBulk,EmptyTrash,Save,Cancel,Replicate,Export,ExportBulk}Action.php`,
  `src/Actions/BuiltInActions/…` (base lists per owner kind), `src/Actions/Testing/TestsActions.php` (Livewire macros),
  `src/Forms/Components/Step.php`, `src/Exports/{Exporter,ExportColumn,ExportFormat,ExportDescription,ExportWriter}.php`,
  `src/Jobs/ExportRecords.php`, `src/Http/Controllers/ExportDownloadController.php`, `src/Tables/ListQuery.php`
  (the list's query outside Livewire), `src/Console/Commands/{MakeAction,PruneExportsCommand}.php`, `stubs/action.stub`,
  `resources/views/components/actions/{modal,button,group}.blade.php`, `resources/lang/{en,uk}/actions.php`.
- Modify `src/Actions/Action.php`, `src/Forms/{Form,FormPlace,StatePath,Get,Set}.php`,
  `src/Forms/Components/{Field,RowsField,Repeater,Builder}.php`, `src/Forms/Concerns/InteractsWithForm.php`,
  `src/Livewire/Admin/Concerns/{HasListExtensions,HandlesRecordTable,HasRows}.php`,
  `src/Livewire/Admin/{ResourceListPage,ResourceFormPage,ThemesPage}.php`, `src/Resources/{Resource,Resources}.php`,
  `src/Resources/RelationManagers/{RelationManager,AutomaticActions}.php` and `Concerns/HasRelationActions.php`,
  `src/Pages/{Page,Pages,BrowserCalls}.php`, `src/Widgets/{TableWidget,NoticeWidget}.php`, `src/Hata.php`,
  `src/Providers/ResourcesServiceProvider.php`, `src/HataServiceProvider.php`, `config/hata.php`, `composer.json`,
  the list, form, page, relation and field partials under `resources/views/partials/admin/`.
- Remove `src/Tables/Actions/`, `src/Support/Admin/Lists/{RowAction,BulkAction,RowActions,BulkActions,RowActionRegistry,BulkActionRegistry}.php`,
  `src/Widgets/NoticeWidget/NoticeAction.php`, `src/Resources/RelationManagers/Concerns/HasActionModal.php`,
  `resources/views/partials/admin/lists/action-confirm.blade.php`, `resources/views/partials/admin/relations/modal.blade.php`.
- Tests under `tests/Feature/Actions/` (new) and the existing ones rewritten on the helpers; `tests/Browser/` drag
  tests on `reorder`.

### Task 1: the core on Hata pages and tables (subagent, Opus)

**Produces** (later tasks rely on these exact names): `Action::make(?string)`, `getDefaultName()`, `setUp()`,
`problemIn(ActionPlace): ?string`; `InteractsWithActions::{mountAction(string $name, array $arguments = [], array
$context = []), callMountedAction(array $arguments = []), unmountAction(bool $cancel = true),
mountedActionStep(int $step)}`, `protected function placementActions(string $placement, array $context): array`
(each component implements it for its placements), `#[Locked] $mountedActions`, `$mountedActionsData`;
`Hata\Support\Evaluator::evaluate(Closure, array $named, array $typed = [])`; `Form::statePath(string $root)`;
`FormPlace::Action`; `Step`; `<x-hata::actions.modal />`, `<x-hata::actions.button :action :context />`,
`<x-hata::actions.group>`; registries `Hata::{recordActions,bulkActions,toolbarActions,headerActions,formActions}()`
over `Action` objects and the pipeline (base list → owner's map → registries) as one class
`Hata\Actions\ActionList::compile(array $base, array $map, string $placement, array $targets, string $owner)`;
the testing macros of Part 7.

- [ ] Tests first (`tests/Feature/Actions/`): builder API and `problemIn` per place; evaluator by name and type;
  runner: mount without modal runs once, with confirmation opens and runs on call, `halt()`/`cancel()`, validation
  errors on the action's form, lifecycle hooks order, success/failure notifications and redirect; Review focus 1
  (runner level), 2 and 3; steps validate one step at a time; the override map (false, true, closure by type, add,
  wrong kind refused, unknown name refused) and the registries' order; the macros themselves.
- [ ] Implement the action, group, evaluator (move `Field::evaluate()` onto it), state root through `StatePath`,
  `Get`/`Set`, `HasRows`, validation keys; the modal (centred and flyout, steps, stack, extra footer actions).
- [ ] Move onto it: Hata pages (`getHeaderActions()`, `recordActions()`, `toolbarActions()`), the shared list
  partials (record "⋮"/inline, bulk bar, toolbar) and `HasListExtensions` (the trios go), `TableWidget`.
  Resource lists keep working through a temporary base list until Task 2 (no old class may remain after Task 2).
- [ ] `BrowserCalls::ACTIONS` updated; build `dist/`; republish; specs hata-pages, admin-extensions, forms; commit.

### Task 2: the move (the Task 1 implementer continues, Opus)

**Consumes** Task 1's names. **Produces** the ready action classes listed in Part 5 (but Replicate and Export),
`Resource::{recordActions,bulkActions,toolbarActions,getHeaderActions(string $page),getFormActions}()` and the same
on `RelationManager` (its `actions()` removed), `Field::{suffixAction,hintAction}(Action)`,
`RowsField::{addAction,deleteAction,cloneAction,reorderAction,collapseAction}(Closure)`.

- [ ] Tests first, then move each placement, rewriting its old tests on the macros: resource list (Create, Delete
  dialog with `deletionDenial()`, Empty trash, trash restore/forceDelete), content types (publish/unpublish, `view` /
  `viewOnSite`), record page (Delete, Restore, Force delete, View on site; `getFormActions()` with Save/Cancel and the
  save-and-go variants), relation managers (create/edit/attach/associate as slide-over actions with the pivot fields,
  the "pages" mode as url actions, header/record/bulk maps), themes page, notice widget, account pages' form actions,
  field actions and Repeater/Builder rows (drag through `reorder`; browser drag tests rewritten). Review focus 1 per
  placement.
- [ ] Remove every old class and view of the File map; `grep` for `Tables\\Actions`, `RowAction`, `NoticeAction`,
  `HasActionModal`, `confirmRowAction`, `runBulkAction`, `rowActions(` in `src/ resources/ tests/ docs/ website/`
  is empty.
- [ ] Specs resources, hata-pages, admin-extensions, forms, widgets, notifications; website guides; build; commit.

### Task 3: the generator, Change status (me, inline; ReplicateAction DEFERRED, owner 2026-12-19)

- [ ] Tests first: Review focus 5; a plain resource with `->relationships(['parts'])` (has-many replicated,
  many-to-many re-attached with pivot); `excludeAttributes`, `beforeReplicaSaved`, a `schema()` editing the copy;
  redirect to the copy's edit page; off by default, on with `'replicate' => true`; `hata:action Foo` and `--bulk`
  write a class that passes Pint and PHPStan.
- [ ] Implement `ReplicateAction` over `SaveRecord`, `MakeAction` + stub.
- [ ] Demo: `ChangeStatusAction` on quote requests (row, bulk twin, edit header), Replicate on equipment.
- [ ] Spec resources (ready actions), package (generator), website guide; commit.

### Task 4: exports — DEFERRED (owner 2026-12-19: not in v0.30.0, a later release; Part 5's export design stands for it)

- [ ] `composer require openspout/openspout`; tests first: Review focus 4; columns, labels, `formatStateUsing`,
  dotted relations eager-loaded once (query count); XLSX and CSV; column and format choice; bulk export of a
  selection; refused on an array-record page, a resource group and a table widget; streamed memory bound (10 000
  rows, peak memory under a fixed limit); queued: job writes the file, sends the database notification with a signed
  Download, failure notification, the file served only to its owner, pruning after `keep_days`.
- [ ] Implement `ListQuery` (move the list's query out of `ResourceListPage`/`HasListExtensions`/the manager; the
  pages call it), the exporter classes, both actions, the route, the job, the prune command and schedule,
  `config('hata.exports.{disk,queue,keep_days}')`.
- [ ] Demo: export on quote requests (streamed) and on equipment (queued).
- [ ] Specs resources, package, notifications; website guide; commit.

### Task 5: docs, checks, release (me, inline)

- [ ] Decision 122 in `docs/decisions.md` and its line in CLAUDE.md; update decision 35/101/104/118 cross-references.
- [ ] Browser suite; the three database suites in parallel; Pint, PHPStan.
- [ ] Browser pass in the demo; owner check; Fable final review; merge, push, tag v0.30.0 after the owner's yes.
