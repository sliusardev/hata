# Roles as a Resource: design and plan

Roadmap item 4. It rides on the users work (`2026-12-12-users-resource-design.md`), on the same branch
`users-resource`, released together as v0.16.0. The owner reviews both in the browser at the end ("роби все, що
треба, тестуй, я вже подивлюсь, коли будуть готові ролі і юзери", 2026-12-12). The choices below are mine where not
stated otherwise; each follows the users design so that the API is the same everywhere.

## Why

The same reason as users: one shared admin API, no one-off pages. Roles are the last hand-written CRUD in the
administration group. The owner asked for a reusable grouped checkbox matrix field for permissions (preferred to a
multiselect).

## Goals

- Roles' list, create and edit pages are the resource pages, driven by `Hata\Resources\RoleResource`, a core resource
  (`/admin/roles`, `admin.roles.*`, `roles.*` permissions, the administration menu, `hata::roles.*` labels).
- A site may replace it with a subclass through `hata.roles.resource`, as for users.
- The permission matrix is the shared `CheckboxList` with option groups, not a roles-only component.
- One save path: `SaveRecord` / `DeleteRecord`. `CreateRole`, `UpdateRole` and `DeleteRole` become thin wrappers.
  `SyncRolePermissions` keeps the rules 1 and 5.

## Non-goals

- No change to the rules (1, 5, 6, 7), `RolePolicy`, the seeder, the registry or `hata:permissions-sync`.

## Design

### The list (`RoleResource::table()`)

- Name: a `ViewColumn` showing `displayName()` and a "System" badge. It links to the role page whenever the actor may
  view it.
- Technical name, users count (`TextColumn::counts('users')`), permissions count (`counts('permissions')`, "All" for
  super-admin through `formatStateUsing`). The counts come from one `withCount`.
- Row actions: Edit, or View when the actor may not edit (always for super-admin, through `can('edit')` false and the
  resource's view mode); Delete only for custom roles.
- **Delete of a role with users.** Today the dialog says how many users the role has and offers no confirm button.
  This becomes a generic resource hook, `deletionDenial(Model $record, HataUser $user): ?string`: when it returns a
  reason, the delete dialog shows that reason and no confirm button, and `DeleteRecord` refuses with it
  (`ProtectedActionException`). `RoleResource` returns the users-count message. `UserResource` may use the same hook
  for "the last super admin" and "not yourself", but keeps its Delete hidden in the list as today.

### The form (`RoleResource::form()`)

| Field | Create | Edit |
|---|---|---|
| `TextInput::make('label')` | required, ≤255 | custom roles only; hidden for system roles, whose name is translated |
| `TextInput::make('name')` | optional; left empty, it is made from the label (transliterated slug); `^[a-z0-9]+(-[a-z0-9]+)*$`, unique | disabled (set only at creation) |
| `CheckboxList::make('permissions')` | grouped matrix | the same; on super-admin a notice "has every permission" and nothing editable |

- **The technical name.** Today it follows the label live until edited by hand. The forms core has no live
  field-to-field updates, so the name is made from the label on save when it is left empty (a placeholder says so).
  Adding Filament's `live()`/`afterStateUpdated()` only for this would be a large forms feature for one field.
- **Hidden fields.** `Field::hidden(bool|Closure)` and `visible(bool|Closure)` (Filament's names), with the record
  passed to the closure, so the label is hidden for system roles. A hidden field is neither validated nor written.
- **Option groups in `CheckboxList`.** `options()` accepts nested arrays (group label → value → label), as Filament's
  `Select` does. Each group draws its label and, with `bulkToggleable()`, "Select all / Clear all" that touch only the
  options not disabled. The matrix's options are the registry's permissions by name, labelled by
  `PermissionRegistry::groupLabel()/permissionLabel()`; `disableOptionWhen()` disables the ones the actor may not grant
  (rule 5). The stored state is read with `formatStateUsing()` (the role's permission names; Filament's name), and
  saved through `saveRelationshipsUsing()` → `SyncRolePermissions`.
- **Super-admin.** `RoleResource::can('edit', super-admin)` is false, so the record opens in the resource's view
  mode. A `Placeholder` shown only for it says "has every permission"; the matrix is hidden for it.
- `saving()` re-checks rules 1 and 6 (`roleUpdateDenial()`), `deleting()` rules 1, 6 and 7 (`roleDeletionDenial()`);
  a denial throws `ProtectedActionException` (with the field `permissions` for rule 5).

### What goes away

`resources/views/livewire/admin/roles/{index,create,edit}.blade.php`, `Hata\Livewire\Admin\RoleFormPage`,
`Hata\Livewire\Forms\RoleForm`, the matrix partial if any.

### Docs

`docs/specs/roles.md` rewritten on the resource. `resources.md`: `deletionDenial()`, `hidden()`/`visible()`.
`forms.md`: option groups, `formatStateUsing()`, `hidden()`/`visible()`. Decision 104 ("Roles are a core resource; the
permission matrix is a grouped `CheckboxList`") and its CLAUDE.md index line.

## Plan

### Task 5: roles on the resource (subagent, Opus + Sonnet review)

After the users tasks (1–2) are merged into the branch, because it builds on `CheckboxList`, the core flag and the
`ProtectedActionException` mapping.

- `CheckboxList` option groups, `bulkToggleable()` per group, `formatStateUsing()`; `Field::hidden()`/`visible()`.
- `deletionDenial()` hook in `Resource`, used by the delete dialog (list and form) and `DeleteRecord`.
- `RoleResource` (`hata.roles.resource`), the wrappers, the old pages removed.
- Tests: port `tests/Feature/Admin/Roles/*` (pages, access, matrix, view mode, select/clear only grantable, super-admin
  read-only, delete with users refused); the actions' tests stay green.

Docs and the demo check (inline, me) join Task 3 of the users plan. The final review (Task 4) covers both.
