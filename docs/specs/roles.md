# Roles and permissions page

> The admin address is `config('hata.panel.path')` (env `HATA_PANEL_PATH`, default `admin`); `/admin` in this spec stands for it. Route names stay `admin.*`.

Managing roles and assigning permissions to them. Permissions are declared in code: administrators can't create or delete them, only assign them to roles.

## Pages

The roles are Hata's core resource `Hata\Resources\RoleResource` ([resources](resources.md#core-resources)) on the
generic resource pages (`hata::admin.resources.index|create|edit`, route default `resource = roles`).

| Page | Route | Name | Permission |
|---|---|---|---|
| List | `/admin/roles` | `admin.roles.index` | any of `roles.view`, `roles.edit`, `roles.create` (the resource rule) |
| Create | `/admin/roles/create` | `admin.roles.create` | `roles.create` |
| Edit | `/admin/roles/{record}/edit` | `admin.roles.edit` | `roles.edit`; with only `roles.view`, and always for the super-admin role, it opens in view mode |

The navigation item "Roles" (Hata's own, `administration`, order 20) is shown only with `roles.view`. A site changes
the resource by naming a subclass of `RoleResource` in `config/hata.php` → `roles.resource` (refused at boot unless it
is `RoleResource` or a subclass); its extension target is `resources.roles` (and `resources.*`).

## Permissions

- **Registry:** Hata's own groups in its internal `config/internal/permissions.php` → `groups` (`resource => [actions]`, name `resource.action`; never published). A site or a module adds its own only with `app(PermissionRegistry::class)->register('reports', [...], $translationPrefix)` (see [package](package.md)).
- **Permissions:** `admin.access`, `users.view|create|edit|delete`, `roles.view|create|edit|delete`, `settings.edit` (see [site settings](site-settings.md)), `features.view|edit` (see [features](features.md)), `security.view|manage` (see [security](security.md)), `outgoing-messages.view|edit` (see [outbox](outbox.md)), `media.view|upload|edit|delete` (see [media](media.md)), `forms.view|create|edit|delete`, `form-messages.view|edit|delete` (see [inbox](inbox.md)), `channels.view|create|edit|delete` (see [channels](channels.md)), `payments.view|manage`, `payment-gateways.view|create|edit|delete` (see [payments](payments.md)), `redirects.view|create|edit|delete` (see [redirects](redirects.md)), `maintenance.run` (see [maintenance](maintenance.md)), `themes.manage` (see [themes](themes.md)), per content type its `permissionActions()` (`<type>.view|create|edit|delete` by default, today `pages.view|create|edit|delete`; the home page's type only `home.view|edit`, so the matrix and `hata:permissions-sync` have no `home.create` or `home.delete`), registered by `ContentTypes::register()`, not in the config file (see [content](content.md)), per resource `<key>.view|create|edit|delete` (`view` alone for a read-only one; [resources](resources.md)) and per Hata page `<key>.view` ([hata-pages](hata-pages.md)).
- **Sync:** `php artisan hata:permissions-sync` creates missing permissions and lists stale ones; `--prune` deletes them. It also clears the Spatie cache.
- **Labels:** `permissions.groups.<resource>`, `permissions.items.<resource>.<action>` in the translations of the registering owner: Hata's own groups and kit types in `hata::permissions` (`resources/lang/*/permissions.php`), a site's in its `lang/<locale>/hata_permissions.php` (the default prefix `hata_permissions`, used by a site's content types, resources and pages), a module's in its own (`shop::permissions`, passed to `PermissionRegistry::register($group, $actions, $prefix)`). A group's label prefix is that of its first registration, a permission's that of the registration that added it; `groupLabel()`/`permissionLabel()` fall back to the site's `hata_permissions.*` when the owner has no line. A test checks every registered permission has a label in every language through the key the registry builds.
- **Checks in code** always use permissions (`can('users.edit')`), never role names.

## System roles

| Role | Permissions | Note |
|---|---|---|
| `super-admin` | all, through `Gate::before` | can't be changed or deleted |
| `admin` | all registered (`*`), except the reserved ones | |
| `editor` | `admin.access`, the four `media.*` permissions, `home.view` and `home.edit`, and `view`, `create`, `edit`, `delete` of the kit's content types (`pages`, `posts`, `categories`, `tags`) and block types (`text`, `contacts`, `slider`, `menu`) | |
| `author` | `admin.access` | |

**Reserved permissions** (`config/internal/permissions.php` → `reserved`, currently `maintenance.run`, `security.view`, `security.manage`): `*` in a role's defaults does not grant them (`RoleSeeder` subtracts the list when it expands `*`). They are listed in the registry, the matrix and `hata:permissions-sync` like any permission, so a super admin can give one to a role on purpose; rule 5 keeps everyone else from granting what they don't have.

- Created by `RoleSeeder` (from `HataSeeder`) with `is_system = true`. Reseeding only adds permissions, never removes them.
- Default permissions are in `config/internal/permissions.php` → `roles`. Names are translated via `roles.names.<name>`.
- The `Hata\Models\Role` model (extends Spatie's) adds `label` and `is_system`. `displayName()` returns the translation for system roles and `label` for custom ones.

## List

- Columns (`RoleResource::table()`): name (`label`, a `ViewColumn` of `partials/admin/roles/name-cell`: the display name
  and a "System" badge), technical name (`name`, from `md`), users (`users_count`, `counts('users')`), permissions
  (`permissions_count`, `counts('permissions')`, "All" for super-admin, from `md`).
- Sorted by `id` (the system roles first, as seeded, then the site's in the order they were made); every column but the
  name (a system role's is translated) sorts by its header: the technical name, and the two counts by their
  `withCount` subqueries (no query more).
- Cost: two queries whatever the number of rows (the page with both counts as subqueries, the page's count); the row
  actions read only what the row holds and the actor's permissions (cached).
- Row actions in the "⋮" dropdown: Edit when the actor may edit the role, else View (Hata's `show` action; always for
  super-admin), and Delete only for custom roles with `roles.delete`. The name links to the role page whenever the
  actor may view it.
- Delete of a role with users: the dialog says how many (`Resource::deletionDenial()`, asked only for the record whose
  dialog is open) and has no confirm button; a forged delete is refused with the same text.

## Form

- **Label** (`label`): required, ≤255, for custom roles. Hidden for system roles (`hidden()`), whose name is
  translated; a note says so instead.
- **Technical name** (`name`): optional on create, `^[a-z0-9]+(-[a-z0-9]+)*$`, unique within the `web` guard; left
  empty it is made from the label on save (a transliterated `Str::slug`: "Головний редактор" → `golovnii-redaktor`;
  refused on `name` when the slug is empty or taken). Disabled on edit: set only at creation.
- **Permission matrix** (`permissions`): a `CheckboxList` of the registry's permissions in their groups (translated
  group and permission labels), "Select all / Clear all" per group (`bulkToggleable()`). A permission the actor does
  not hold (rule 5) is disabled with "You do not have this permission" under it; it keeps its stored state, and the
  group buttons touch only the grantable ones. The actor's permissions are read once per request (`AccessRules`), so
  the matrix costs no query per option (the grantable set is worked out once per actor and request,
  `AccessRules::grantableSet()`). Saved after the role through `SyncRolePermissions`, which then forgets what
  `AccessRules` remembered of the users' permissions (as a role's delete does).
- **Stale permissions:** a permission the role holds that is no longer registered (a module removed, before
  `hata:permissions-sync --prune`) is not in the matrix's state, so saving the role drops it.
- **super-admin:** opens in view mode (`can('edit')` is false), shows "This role has every permission" instead of the
  matrix, and nothing can be saved.
- `RoleResource::beforeSave()` refuses a change to super-admin (rule 1) inside the save's transaction, and `beforeCreate()` gives a new
  role `is_system = false` and the `web` guard (`guard_name`, whatever the default guard);
  `beforeDelete()` checks rules 1, 6 and 7 again from the database.

## Actions (`src/Actions/Roles`)

`CreateRole`, `UpdateRole` and `DeleteRole` are code entry points over the resource's save and delete
(`SaveRecord`/`DeleteRecord` on the configured `RoleResource`), so code and the admin go through the same form rules
and protection rules.

| Action | Permission | Protection rules |
|---|---|---|
| `CreateRole::handle($actor, ['label', 'name'?, 'permissions'])` | `roles.create` | only permissions the actor has (5), refused by name before anything is written |
| `UpdateRole::handle($actor, $role, ['label'?, 'permissions'])` | `roles.edit` | super-admin can't change (1); a system role keeps its label (6); rule 5 by name |
| `DeleteRole::handle($actor, $role)` | `roles.delete` | not super-admin (1), not a system role (6), not a role with users (7) |
| `SyncRolePermissions` | the caller authorizes | not super-admin (1); only permissions the actor has can be added (5, on the field `permissions`); `check()` tests rule 5 without saving |

The rules are in `Hata\Support\Permissions\AccessRules` (`roleUpdateDenial()`, `roleDeletionDenial()`,
`grantablePermissions()`), and the permission checks are in `Hata\Policies\RolePolicy` (`view` is `roles.view` or
`roles.edit`; `assign()` decides which roles may be given to users). Spatie clears its cache on role and permission
changes.

## Tests

`tests/Feature/Actions/Roles/*` (rules 1, 5, 6, 7), `tests/Feature/Admin/Roles/*` (pages, access, matrix, view mode, delete dialog, the list's query count; `RoleResourceRulesTest`: the `web` guard, stale permissions dropped, the rules forgotten after a change, the grantable set once per render, sorting), `tests/Feature/Console/SyncPermissionsTest.php`, `tests/Feature/Database/RoleSeederTest.php`, `tests/Feature/Support/Permissions/PermissionRegistryTest.php`.
