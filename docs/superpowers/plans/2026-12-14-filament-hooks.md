# Filament 5 state and lifecycle hooks: design and plan

Date 2026-12-14. Branch `filament-hooks`. Target v0.21.0 (breaking: the resource hooks are renamed). Reference: Filament 5.
Mid-size project: design and plan in one document (owner's process, 2026-12-12).

## Goal

A developer who knows Filament 5 writes the same hooks in Hata:

- on a field: `afterStateHydrated()`, `beforeStateDehydrated()`, opt-in `live()` with a server `afterStateUpdated()`
  (`afterStateUpdatedJs()` is already in, v0.20.0);
- on the `Resource` class (Hata's create/edit pages are generic, so the hooks live on the resource):
  `mutateFormDataBeforeFill/Create/Save()`, `beforeFill()/afterFill()`, `beforeValidate()/afterValidate()`,
  `beforeCreate()/afterCreate()`, `beforeSave()/afterSave()`, `beforeDelete()/afterDelete()` and one after-commit hook,
  all run by `SaveRecord`/`DeleteRecord` (so a save from code runs them too), the fill ones by `ResourceFormPage`.

## Part 1. Field hooks (form core: `Hata\Forms`)

### `Get` and `Set`

What Filament 5 does: `Filament\Schemas\Components\Utilities\Get` / `Set`, invokable, injected into closures as `Get $get`,
`Set $set`; `$set($path, $value, shouldCallUpdatedHooks: false)`.

Hata copies them as `Hata\Forms\Get` and `Hata\Forms\Set`: invokable objects over one state array (by reference), a
dotted path from the form's root (`$get('seo.title')`, `$get('title.en')`), the same paths `afterStateUpdatedJs()`'s
`$get` reads. Deviation: Hata's form is flat (no nested schemas), so a path is always from the root, never relative to
a container. `$set` takes no `shouldCallUpdatedHooks` for now (it never calls hooks, Filament's default). Injected by
name or by type into the closures below, with the existing names (`state`, `record`, `operation`, `context`).

### `afterStateHydrated(?Closure $callback)`

Filament 5: runs when the field's state is filled (`$form->fill()`), typically `$component->state(...)`.

Hata: runs at the end of `Form::stateFor()` (so on every `fill()`: mount, the refill after a save, a page form), once
the whole state is built, field by field in form order, skipping hidden fields. Injects `state`, `record`, `operation`,
`get`, `set`, `context`. Deviation: no `$component->state()` (Hata fields are definitions, not bound to a
state); the field changes its own value with `$set('<own name>', …)`, or simply returns nothing. Difference from
`formatStateUsing()` (kept): that maps one stored value; this sees and may set the whole state. Cost: one closure call
per field that declares it; nothing otherwise.

### `beforeStateDehydrated(?Closure $callback)`

Filament 5: runs before the state is dehydrated in `getState()`, after validation.

Hata: runs at the start of `Form::dehydrate()` (so in `getState()`/`validateState()` of a page and in `SaveRecord`),
after validation, for each enabled value field the state holds, with `get`/`set` over the validated state. A value it
sets is then dehydrated by its field as usual (`dehydrated()`, `dehydrateStateUsing()`, `toStorage()`); it is the
developer's code, not the request's, so it is not validated again (as in Filament). Cost: as above.

### `live(bool $onBlur = false, int|string|null $debounce = null)` and `afterStateUpdated(?Closure $callback)`

Filament 5: `live()` binds `wire:model.live` (`onBlur`: `.live.blur`, `debounce`: `.live.debounce.<ms>`);
`afterStateUpdated(fn ($state, $old, Get $get, Set $set) …)` runs on the server whenever Livewire updates the field's
state, live or deferred (a deferred field's hook runs on the next request that carries it).

Hata copies both, with this binding: `live()` does not change the 16 field views' `wire:model`. The field's wrapper in
`partials/admin/forms/fields.blade.php` (the one place that also draws `afterStateUpdatedJs`) gets an Alpine watcher
of the field's state path that sends the pending updates (`$wire.$commit()`) after the debounce (default 150 ms, as
Livewire's `.live` on text), or on `focusout` of the wrapper with `onBlur`. A change that came from the server's
response (the value the last commit returned) is not sent back, so a hook that sets its own field does not loop.
Reason for the deviation: one place instead of a modifier in 16 views and the nested media picker, which binds through
`wire:model` of its own; same behaviour.

Server: `InteractsWithForm` gets the trait hooks `updatingInteractsWithForm($path, $value)` (keeps the old value of
the field) and `updatedInteractsWithForm($path, $value)`: for a path under `data.`, the first segment names the field
(a translatable field's `title.en` → `title`, its whole map as `$state`); the field's `afterStateUpdated()` runs with
`state`, `old`, `get`/`set` over `$this->data`, `record` (`formRecord()`), `operation`, `context`. It does not run for a
hidden or disabled field, a read-only form, or a path no field declares. Livewire 4 refuses `updated*`/`updating*`
called from the browser (`SupportLifecycleHooks`, checked), so only a real update reaches them; the page's own
authorization runs as on any request (`GuardsPage`; a resource's form page in its methods; nothing is written). Not
taken now: Filament's `partiallyRenderAfterStateUpdated()`/`skipRenderAfterStateUpdated()` (the request re-renders the
page, as any Livewire update does).

Cost: none unless a field is `live()`; a live field is one request per change after the debounce (opt-in, rule
"performance first").

### Where they apply

As `afterStateUpdatedJs()`: a resource's and a page's form; a content type's own field, a theme setting and a
repeater's row refuse all four (`problemIn()`, `problemInRow()`), with the same message shape.

## Part 2. Resource lifecycle hooks

What Filament 5 does (CreateRecord / EditRecord pages, no arguments, `$this->data`/`$this->record`):
create: `beforeValidate`, `getState()`, `afterValidate`, `mutateFormDataBeforeCreate($data)`, `beforeCreate`, create,
relationships, `afterCreate`; edit: the same with `mutateFormDataBeforeSave`, `beforeSave`, `afterSave`; fill (edit):
`beforeFill`, `mutateFormDataBeforeFill($data)`, `fill`, `afterFill`; the save in a database transaction.

Hata puts them on `Resource` with arguments (no page to read `$this` from). Rule: hooks take `(record, data)`, mutators
`(data, record)` and return the data (PHP lets an override drop trailing parameters, so Filament's
`mutateFormDataBeforeSave(array $data): array` works as written).

| Hook | Runs | Where |
|---|---|---|
| `beforeFill(?Model $record): void` | before the form is filled, on mount and on the refill after a save | `ResourceFormPage` |
| `mutateFormDataBeforeFill(array $data, Model $record): array` | edit only: the record's stored values of the form's fields (`field => stored value`, a relationship list's keys too) before they become form state; keys no field declares are dropped | `Form::stateFor()` gets an optional mutator |
| `afterFill(array $state, ?Model $record): array` | after the fill; returns the form state (Hata: no page `$this->data` to change) | `ResourceFormPage` |
| `beforeValidate(?Model $record, array $data): void` | before the server validates (a `ValidationException` stops the save) | `SaveRecord`, outside the transaction |
| `afterValidate(?Model $record, array $data): void` | after validation, with the validated form values | `SaveRecord`, outside |
| `mutateFormDataBeforeCreate(array $data): array` / `mutateFormDataBeforeSave(array $data, Model $record): array` | on the stored values (after `dehydrate()`, publication, disabled defaults) before anything is written; a key it adds reaches the model (`$data['user_id'] = …`, Filament's example), the request still cannot add one | `SaveRecord`, in the transaction |
| `beforeCreate(Model $record, array $data): void` / `beforeSave(…)` | before the values are put on the record (where `saving()` ran) | in |
| `afterCreate(Model $record, array $data): void` / `afterSave(…)` | after rows, relationships, media, cards (where `saved()` ran) | in |
| `beforeDelete(Model $record): void` | where `deleting()` ran (trash and permanent delete) | `DeleteRecord`, in |
| `afterDelete(Model $record): void` | after the row is deleted or trashed (and its subtree) | `DeleteRecord`, in |
| `afterCommit(Model $record, string $operation): void` | once the save's or delete's transaction committed (`create`, `edit`, `delete`); through the connection's `afterCommit()`, so inside an outer transaction it waits for that one | `SaveRecord`, `DeleteRecord` |

`$data` of the before/after hooks is the validated form values (what `saving()` got). Anything thrown inside the
transaction rolls the save back, as now (`ProtectedActionException` with a field → under the field).

**Breaking (call for the owner):** `saving()`, `saved()`, `deleting()` are removed in favour of Filament's names, with no
alias (no real site yet). A site that wants one hook for both operations calls a private method from both, as in
Filament. Hata's own: `RoleResource::saving` → `beforeCreate` (name from label) + `beforeSave` (rule 1),
`RoleResource::deleting`/`UserResource::deleting` → `beforeDelete`, `ContentType::saving` → both, `ProfileResource::saving`
→ `beforeSave`. `ResourcePaths::saving/saved/deleting` are model-event handlers of the writer, untouched. The other
choice: keep `saving()`/`saved()` as Hata's "both operations" hooks beside Filament's; rejected, two hooks at one moment
with different scopes invite mistakes.

Not in scope: restore and force delete hooks (`RestoreRecord`, `ForceDeleteRecord`, the prune keep `purging()`), and
Hata page (non-resource) lifecycle hooks: a page writes its own `save()`; `SettingsPage` already has its mutators.

## Tasks

1. **Field hooks** (subagent Opus + Sonnet reviewer). `Get`, `Set`, `afterStateHydrated`, `beforeStateDehydrated`,
   `live`, `afterStateUpdated`, the wrapper watcher, `problemIn/problemInRow`. Tests: `tests/Feature/Forms/FieldStateHooksTest.php`
   (fill, refill, dehydrate on a page and a resource, hidden/disabled skipped, refusals), `LiveFieldTest.php`
   (`Livewire::test()->set('data.x', …)` runs the hook, `$set`, translatable path, read-only and hidden skipped,
   deferred update runs it too, the watcher markup only on a live field). Browser check of `live()` on a demo field
   with the owner before the tests are final (rule "UI first").
2. **Resource hooks** (subagent Opus + Sonnet reviewer). `Resource` methods, `SaveRecord`, `DeleteRecord`,
   `ResourceFormPage` fill path (one private `fillForm()` for mount and refill), `Form::stateFor()` mutator, rename in
   Hata's own resources. Tests: `tests/Feature/Resources/ResourceLifecycleHooksTest.php` (order of every hook on create,
   edit, delete, trash; mutators change what is stored; a key added by `mutateFormDataBeforeCreate` is stored; a
   request key is not; throwing rolls back; `afterCommit` after commit and not on rollback; fill mutator and
   `afterFill` on mount and after save), the existing role/user/content/profile tests stay green.
3. **Docs, demo, release** (inline, me). `docs/specs/forms.md` (the four field hooks, `Get`/`Set`; remove "no live()"
   from "Not yet"), `docs/specs/resources.md` (the hook table, replacing `saving/saved/deleting`), `admin-extensions.md`
   if it names them, `package.md` v0.21.0 notes (breaking rename), decision 109 "Filament 5 state and lifecycle hooks"
   + its line in `CLAUDE.md`; demo: one `live()` field and one hook on a demo resource. Opus final review, the three
   DB suites, then ask merge/push/tag v0.21.0.

Tests per change on SQLite only; MySQL and PostgreSQL once at the end.
