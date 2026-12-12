# Users as a Resource: design and plan

Roadmap item 3. Target release v0.16.0. Branch `users-resource`.

## Why

The admin is being rebuilt on Hata's own API ("one shared thing for everything", no one-off pages), before the first
real site exists, while breaking changes cost nothing. Users are the largest one-off section left: three hand-written
Livewire pages, a `UserForm`, its own list registries. After this change they are a resource like any site resource,
and a site customizes them the same way it writes its own resources.

## Goals

- Users' list, create and edit pages are Hata's resource pages (`ResourceListPage`, `ResourceFormPage`), driven by
  `Hata\Resources\UserResource`.
- A site replaces it with its own subclass through config: `hata.users.resource` (default
  `Hata\Resources\UserResource`). The subclass adds fields and columns with `parent::form()` / `parent::table()`, and
  the protection rules stay in the base class, so Hata's fixes reach the site.
- **One save path.** Every write goes through `SaveRecord` / `DeleteRecord`. The protection rules (decisions 21–31)
  hook in through the resource's existing hooks. No new `handleRecord…` hooks.
- New shared form pieces that later items reuse: `CheckboxList` (roles now, the permission matrix in item 4) and a
  password input.

## Non-goals

- The profile page (`user-settings`) stays as it is.
- Roles stay on their own pages. They move in roadmap item 4.
- No change to the rules themselves (`AccessRules`, `SyncUserRoles`, `UserPolicy`).

## Anti-goals

- A second save path for users, so that fields added by a subclass are lost.
- A query per row for the protection checks in the list.

## Approaches considered

1. **Resource hands the save to the existing actions** (`handleRecordCreation/Update/Deletion` hooks calling
   `CreateUser`/`UpdateUser`/`DeleteUser`). Rejected after the owner first chose it: those actions write only their
   own columns, so a subclass's extra fields would not be saved without teaching the actions the form, a copy of
   `SaveRecord`.
2. **Dissolve the actions into the hooks, delete the actions.** Less code, but `CreateUser`/`UpdateUser`/`DeleteUser`
   are the code API (CLI, site code, the rule tests).
3. **Chosen (owner, 2026-12-12): one path through `SaveRecord`/`DeleteRecord`, rules in the hooks, the actions kept as
   thin wrappers.** `CreateUser`, `UpdateUser` and `DeleteUser` call `SaveRecord`/`DeleteRecord` with the configured
   `UserResource`. The logic lives in one place, and the existing rule tests keep guarding it.

## Design

### A core resource

A resource Hata itself ships (`UserResource` now, roles later) differs from a site resource in four ways. These are
declared by one flag on the class: `protected static bool $core = true` (builder may pick the exact form).

| | Site resource | Core resource |
|---|---|---|
| Address | `/admin/resources/<key>` | `/admin/<key>` (`/admin/users`) |
| Route names | `admin.resources.index\|create\|edit` + `{resource}` | `admin.users.index\|create\|edit` (as today) |
| Permissions | registered from the resource under its key | Hata's own, `config/internal/permissions.php` (`users.*`); the "key already a permission group" check skips it |
| Menu | group `data` | Hata's own menu entry (group `administration`, as today) |
| Labels | `hata_resources.php` of the site | `hata::users.*` |

- The registration is done by Hata (`HataServiceProvider`), from `config('hata.users.resource')`. A class that is not
  `UserResource` or a subclass is refused at boot with a clear message (the `hata.users.resource` key named).
- The model is `Hata::userModel()`. `$model` is static on `Resource`, so `UserResource` returns it through
  `newModel()` and the model check. The builder decides how (for one, the registry sets it when registering).
- The users' key must be an auto-incrementing integer. That is a known resource limit and already true for Laravel's
  users table.
- **Extension targets.** `users` becomes `resources.users` (removed from `TargetedRegistry::PLAIN_TARGETS`). Hata's
  own columns move from `HataServiceProvider::registerUserColumns()` (or wherever they are) into
  `UserResource::table()`. No compatibility shim (no real sites yet).

### The list (`UserResource::table()`, `filters()`)

Kept as it looks today:

- Name, drawn by a `ViewColumn`: avatar (`flux:avatar` with `initials()`), name, and a "You" badge on the actor's own
  row. Sortable, linked to the edit page only when the actor may edit that user.
- Email (sortable, from `md`), roles (translated badges, eager `roles`), language (from `lg`), created (`LL`,
  sortable, from `lg`).
- Search by name and email through `search_index` (the model already uses `HasSearchIndex`; the resource's search
  reads the same column).
- A role filter (`SelectFilter::relationship('roles')`, translated role names). 25 per page. The URL keeps the state
  (the resource list already does).
- Row actions: Edit, Delete, each only when the actor may.

**The cost.** The "last super admin" rule needs one count of super admins per render, not a query per row. The
`can()` used by the row actions reads it once (memoised in `AccessRules` for the request, a scoped instance) and passes
it to `userDeletionDenial()`.

### The form (`UserResource::form()`)

| Field | Create | Edit |
|---|---|---|
| `TextInput::make('name')` | required, ≤255 | same |
| `TextInput::make('email')->email()->unique()` | required, stored lowercase | same |
| `TextInput::make('password')->password()->confirmed()` | required, `Password::default()` | optional: empty is not saved; the model's `hashed` cast hashes it |
| `Select::make('locale')` | `hata.panel.interface_locales`, default the site's interface default | same |
| `CheckboxList::make('roles')->relationship()` | roles the actor may not assign are disabled, with the reason | the same; the whole field is disabled on your own profile (rule 4) |
| Email verified | `Toggle` that sets `email_verified_at` to now | a `Placeholder` showing the state |

**`CheckboxList`** is a new shared field (Filament's name and methods):

- `options(array|Closure)`, `relationship(string $name = null, string $titleAttribute = 'name')` (a `BelongsToMany`;
  lifts the "no `BelongsToMany` field" known limit), `disableOptionWhen(Closure)`, `descriptions(array|Closure)` (the
  reason under a disabled role), `columns(int|array)`, `bulkToggleable()` (cheap; item 4 needs it).
- `saveRelationshipsUsing(Closure(Model $record, array $state))`: called by `SaveRecord` after the record is saved,
  inside the transaction, before the form cards. Without it the relation is `sync()`ed with the allowed ids. A disabled
  option keeps its stored state whatever the request sends.
- `UserResource` saves roles through `SyncUserRoles`, so rules 2–5 hold whatever the request sends.

**The password input.** `TextInput::password()` (masked, `revealable()` optional), `confirmed()` (a second input
`<name>_confirmation`), and `dehydrated(Closure|bool)` (Filament's name): `UserResource` passes
`fn ($state) => filled($state)`, so an empty password on edit leaves the stored one. `required()` takes a closure, or
a `requiredOnCreate()`-style form, so it is required on create only. The builder picks the exact form, Filament's
`required(fn (string $operation) => …)` is the reference.

**Lowercase email.** `dehydrateStateUsing(Closure)` (Filament's name) on the field: `fn ($state) => Str::lower($state)`.

### The protection rules (in `UserResource`)

- `can($action, $user, $record)`: `view`, `create`, `edit`, `delete` through `UserPolicy` (so a site's narrowing of
  `UserPolicy` still counts), plus, for `edit`, `userUpdateDenial()` (only a super admin edits a super admin), and
  for `delete`, `userDeletionDenial()` (not yourself, not the last super admin).
- The edit page of a user the actor may not edit answers 403, as today. It does not open read-only. This holds
  through the resource's `allows('edit')` for a core resource, or an override of the edit page's mount; the builder
  picks.
- `saving()` checks `userUpdateDenial()` again inside the transaction. `deleting()` checks `userDeletionDenial()`. A
  denial throws `ProtectedActionException`.
- `ResourceFormPage` shows a `ProtectedActionException` from a save as an error under a field the exception names
  (`roles` for the role rules), else as an error toast. This is a generic feature: any resource may throw it from a
  hook.
- Delete in the list and the form: hidden when not allowed (as today). The reason is not shown.

### The actions

- `CreateUser::handle($actor, $data, $alsoSave)` and `UpdateUser::handle($actor, $user, $data, $alsoSave)` call
  `SaveRecord::handle($actor, app(UserResource class from config), $user|null, $data, $alsoSave)`. `DeleteUser` calls
  `DeleteRecord::handle()`.
- Their signatures may change where `SaveRecord` needs it (no real sites).
- `CreateSuperAdmin` stays as it is (no actor).
- `SyncUserRoles` stays the place of the role rules.

### What goes away

`resources/views/livewire/admin/users/{index,create,edit}.blade.php`, `Hata\Livewire\Forms\UserForm`,
`partials/admin/user-form.blade.php`, the users' own column partials that `ViewColumn`s do not reuse, the `users`
plain target.

### Docs

- `docs/specs/users.md` rewritten on the resource.
- `resources.md`: core resources, `CheckboxList`, `ProtectedActionException` in hooks; the `BelongsToMany` limit
  lifted.
- `forms.md`: `CheckboxList`, `password()`, `confirmed()`, `dehydrated()`, `dehydrateStateUsing()`.
- `admin-extensions.md`: the target `resources.users`.
- Decision 103 ("Users are a core resource, saved through `SaveRecord`; a site subclasses `UserResource` through
  config") plus the CLAUDE.md index line.

## Left to the builder

The exact form of the core flag; how `$model` is set for `UserResource`; the shape of `required()`'s closure; where
`ProtectedActionException` names its field; the `ViewColumn` view names.

## Plan

Four tasks. The models follow the owner's rules: complex tasks go to an Opus implementer plus a Sonnet reviewer;
simple ones I do inline. Tests run on SQLite during the tasks, focused on the touched files. MySQL and PostgreSQL run
once at the end, in parallel.

### Task 1: the shared fields (subagent, Opus + Sonnet review)

- `CheckboxList` (view, rules, `toForm`/`toStorage`, `relationship()`, `disableOptionWhen()`, `descriptions()`,
  `columns()`, `bulkToggleable()`, `saveRelationshipsUsing()`), `Field::problemIn()` for the places it does not
  apply.
- `SaveRecord` saves `BelongsToMany` fields after `save()`, inside the transaction, before `$alsoSave`. A disabled
  option keeps its stored state.
- `TextInput::password()`, `revealable()`, `confirmed()`; `Field::dehydrated()`, `dehydrateStateUsing()`,
  `required(Closure)` with the operation.
- `ResourceFormPage` maps `ProtectedActionException` to a field error or toast.
- Tests: field unit tests, a resource with a `BelongsToMany` save, the disabled-option guard, the password on create
  and edit. `forms.md` and `resources.md` updated.

### Task 2: the core resource and `UserResource` (subagent, Opus + Sonnet review)

- The core flag: address, route names `admin.users.*`, permissions, menu, labels. `hata.users.resource` config with
  its boot check.
- `UserResource`: `table()`, `filters()`, `form()`, `can()`, `saving()`, `deleting()`, the memoised super-admin count.
- The target `users` becomes `resources.users`. Hata's user columns move into `UserResource`.
- `CreateUser`/`UpdateUser`/`DeleteUser` become wrappers. The old pages, `UserForm` and partials are removed.
- Tests: port `tests/Feature/Admin/Users/*` to the resource pages (access, search, filter, sort, URL, N+1, the "You"
  badge, the last super admin, roles locked on your own profile, disabled roles). The `tests/Feature/Actions/Users/*`
  tests stay green. A subclass in config adds a field that saves. A wrong class in config is refused.

### Task 3: docs and the demo (inline, me)

- The specs listed above, decision 103, CLAUDE.md.
- The demo: a `UserResource` subclass is not needed; check the pages in the browser. `npm run build` plus the assets
  republish if any view or CSS changed.

### Task 4: the final review, the full suites, release

- A whole-branch review (Fable, as a big project).
- The fix wave: simple items inline, complex ones to a subagent.
- SQLite, MySQL and PostgreSQL in parallel.
- The owner's browser pass, then merge, push and tag v0.16.0.
