# Users

> The admin address is `config('hata.panel.path')` (env `HATA_PANEL_PATH`, default `admin`); `/admin` in this spec stands for it. Route names stay `admin.*`.

Managing users in the admin panel: list, create, edit, delete. The users are Hata's own **core resource**, `Hata\Resources\UserResource` (`docs/specs/resources.md`, "Core resources"): the generic resource pages draw them, and every write goes through `SaveRecord` / `DeleteRecord`.

## Pages

| Page | Route | Name | Permission |
|---|---|---|---|
| List | `/admin/users` | `admin.users.index` | any of `users.view`, `users.edit`, `users.create` (the resource rule) |
| Create | `/admin/users/create` | `admin.users.create` | `users.create` |
| Edit | `/admin/users/{record}/edit` | `admin.users.edit` | `users.view` or `users.edit`; read-only unless the actor may edit that user (below) |

- The pages are `hata::admin.resources.index|create|edit` with the route default `resource = users`; `route('admin.users.edit', $user)` takes the user or its key. The routes sit in the admin group (`auth, verified, can:admin.access`), outside the generic `admin.resources.*` pattern.
- The edit page of a user the actor may view but not edit (without `users.edit`, a super admin seen by anyone but a super admin, a stronger user: rule 8) opens in the resource's read-only view (the "view only" callout, no Save, no Delete), and every write from it is a 403; a missing user is a 404.
- The user model needs an auto-incrementing integer key (the pages address a user by id): a ULID or UUID key is refused when the registry is built (everywhere but on a web request of a production site), by a `ResourceRegistrationException` naming `hata.users.resource` and the model (a known limit).
- The menu item "Users" (group `administration`, order 10) is Hata's own, shown with `users.view`.
- Labels: `hata::users.label` (one) and `hata::users.index.title` (many). The page titles, buttons and toasts are the resource pages' own (`hata::resources.*`).

## A site's own users resource

`config('hata.users.resource')` names the class, by default `UserResource` (the published config names it). A site changes the list or the form with a subclass:

```php
class SiteUserResource extends \Hata\Resources\UserResource
{
    public function form(): array
    {
        return [...parent::form(), Section::make('Personal')->schema([TextInput::make('gender')])];
    }
}
```

- A class that is not `UserResource` or a subclass of it is refused when the registry is built (boot), by an `InvalidArgumentException` naming `hata.users.resource`.
- The key is always `users` (`key()` is final), so the routes, permissions and menu item stay Hata's. The model is always `Hata::userModel()`, resolved when first asked for. A core resource has no public pages.
- The protection rules stay in `UserResource::can()`, `beforeDelete()` and the roles field, so a subclass that keeps `parent::form()` keeps them. A subclass that drops the roles field drops only the roles from the form; `can()` still holds.
- Rules 2 and 8 (only a super admin edits a super admin; a stronger user is view-only) live only in `UserResource::can()`, which `SaveRecord` asks before the save (the resource's save hooks get no actor). **A subclass that overrides `can()` must call `parent::can()`** (and narrow its answer), or it drops these rules.
- A host user model with `SoftDeletes` keeps its own soft delete: Delete calls the model's `delete()`, so the user is soft-deleted and leaves the list (the trait's scope), but Hata keeps no trash of a core resource (`Resource::trashes()` is false): no Trash tab, no Empty trash, no delete for good, and the prune (`hata:resources-prune-trash`, the list's hourly prune) never force-deletes the host's soft-deleted users. A soft-deleted super admin no longer counts as one for rule 3: `superAdminCount()` (the model's query, with the trait's scope) and `isLastSuperAdminLocked()` (the locked pivot rows, then the holders that are not trashed: one more query, only on such a model) agree.

## List

- Columns: the user (avatar, name, the "You" badge, the email under it below `md`), email (from `md`), roles (translated badges), language (from `lg`, empty means the site's interface default), created (from `lg`, a date). Name, email and created sort; the default is newest first.
- Search: the resource search over `users.search_index` (lowercased name and email, kept current by `HasSearchIndex`), so it ignores case for Cyrillic too; `%` and `_` are text.
- Filter: roles (`SelectFilter::relationship('roles')`, a `BelongsToMany`, option labels from `Role::displayName()`, system roles first).
- 25 per page. The search, filter, sort, direction and page are in the URL (`q`, `filter`, `sort`, `dir`, `page`).
- Row actions: Hata's resource Edit for a user the actor may edit, else View (`show`, the same page read-only) for one the actor may only view; the name links to the page either way. Delete only when `can('delete')` allows it: never yourself, never the last super admin, a super admin only by a super admin, never a stronger user (rule 8). Bulk Delete is the resources' own: it checks each selected user and keeps the ones the actor may not delete ("N deleted, M kept").
- **Extension points** (`docs/specs/admin-extensions.md`, target `resources.users`; `resources.*` applies too): columns, filters, row actions, bulk actions and form cards. A site's bulk handler receives whoever was selected, so it applies `AccessRules` itself. A row action's permission is checked per row and must not query.

## Form

| Field | Create | Edit |
|---|---|---|
| Name | required | required |
| Email | required, email, unique (checked lowercased, as stored: `A@x.com` against a stored `a@x.com` is a validation error), stored lowercase | same |
| Password + confirmation | required, `Password::default()`, revealable | optional: blank keeps the current password (`password()` writes only what was typed) |
| Interface language | `hata.panel.interface_locales`, default the interface default; empty means the site default | same |
| Email verified | toggle (`visible()` on create): on sets `email_verified_at` to now | a line (`Placeholder`, `visible()` on edit): "Verified on <date>" in the display timezone, or "Not verified yet"; never written |
| Roles | checkboxes (`CheckboxList::relationship('roles')`) | same; locked on your own profile |

- A role the actor may not assign (rule 5, and the super-admin role for a non-super admin, rule 2) is a disabled option with the reason (`hata::users.form.role_unavailable`); a disabled option keeps its stored state, so a forged value for it is ignored.
- The roles are saved through `SyncUserRoles` (`saveRelationshipsUsing`, with the form's actor), inside the save's transaction; a rule it refuses is a `ProtectedActionException` on the field `roles`, shown as the `data.roles` error, and nothing is saved.
- Create redirects to the new user's edit page with the resource's toast; edit stays on the page. Delete on the edit page asks for confirmation and returns to the list.
- **Form cards** (target `resources.users`): drawn, validated and saved with the form inside the same transaction, after the roles.

**Confirm the email** (`confirmEmail`, on a row and in the "⋮" of the edit page) is there while the email is not confirmed, for who may edit this user, by the rules below. It asks first, then calls
`markEmailAsVerified()`: for a user whom the letter never reaches ([security](security.md)).

## Sign in as a user

Decision 146, `Hata\Security\Impersonation`. **Sign in** (`impersonate`, on a row and in the "⋮" of the edit page) asks first,
then signs the actor in as that user and goes to `/dashboard` (their first panel, else where the site sends a buyer).

- Permission `users.impersonate`, reserved: no system role gets it by "*"; a super admin passes it.
- Never oneself, a super admin, a stronger user (rule 8), or while already signed in as somebody. No password or
  two-factor code of the user is asked, and their "remember me" is not touched.
- A bar on every HTML page says who you are signed in as and has "Return" (`POST /impersonation/leave`,
  `impersonation.leave`, 404 otherwise). "Sign out" returns too. Whoever lost the permission meanwhile is signed out instead.
- Refused meanwhile, with a 403: a change of the user's password, email or two-factor, their passkeys, deleting the
  account (guarded on the user model, `IsHataUser`, so a package's forms are covered), Fortify's routes of these and
  Hata's Security page. The Profile page opens.
- Everything else is real and in that user's name.
- The security events hold both ends: who, as whom, when ([security](security.md)).
- Cost: a request reads one session key (`Http\Middleware\Impersonating`); nothing more until somebody uses it.

## Protection rules (`AccessRules`)

The numbers are the decisions' rules (decisions 21–31). They bind super admins too, except where a rule names them.

| Rule | What | Where |
|---|---|---|
| 2 | only a super admin gives, removes or edits the super-admin role and edits a super admin | `SyncUserRoles`, `userUpdateDenial()` |
| 3 | the last super admin is never deleted nor loses the role | `userDeletionDenial()` (the list's count), `UserResource::beforeDelete()` (one's own account on the Profile page too) and `SyncUserRoles` (locked rows) |
| 4 | nobody changes their own roles; nobody deletes themselves in the users list (the Profile page, with the password, is the place: [account](account.md)) | `SyncUserRoles`, `userDeletionDenial()` |
| 5 | a role is given or removed only by an actor who holds every permission of it (`canAssignRole()`) | `SyncUserRoles`, the form's disabled options |
| 8 | **a stronger user is view-only**: a non-super-admin actor edits or deletes another user only when that user's permissions (direct and through roles) are a subset of the actor's own (`isStrongerThan()`); a super admin is always stronger than a non-super-admin. Otherwise `can('edit')` and `can('delete')` are false (`hata::users.errors.cannot_manage_stronger`) and the user's page opens read-only | `userUpdateDenial()`, `userDeletionDenial()` |

- **The last super admin under concurrency.** `AccessRules::isLastSuperAdminLocked()` locks the super-admin role's
  rows of `model_has_roles` (`SELECT … FOR UPDATE`, one query) inside the delete's or the save's transaction and
  answers from the locked rows, so two deletes (or role removals) of the last two super admins at once run one after
  the other and the second is refused. SQLite has no row locks; its single writer orders them.

## Actions (`src/Actions/Users`)

| Action | Permission | What it does |
|---|---|---|
| `CreateUser` | `users.create` | checks the roles (`SyncUserRoles::check()`), then `SaveRecord` on the users resource |
| `UpdateUser` | `users.edit`, `userUpdateDenial()` | checks the roles when given, then `SaveRecord` |
| `DeleteUser` | `users.delete`, `userDeletionDenial()` | `DeleteRecord` |
| `SyncUserRoles` | the caller authorizes | not your own roles (4), last super admin keeps the role (3, read from locked rows), super-admin role only by a super admin (2), only roles whose permissions you all have, added or removed (5: `cannot_assign_role`, `cannot_remove_role`); `check()` applies the rules without saving |
| `CreateSuperAdmin` | none (CLI and seeder) | — |

- `CreateUser` / `UpdateUser` / `DeleteUser` are thin wrappers for code and tests: they take `HataUser $actor` and the data (`email_verified` for the toggle, `password_confirmation` defaults to the password, `roles` as ids), refuse a role by name (`ProtectedActionException`) where the form would keep it silently, and take an optional `alsoSave` closure run with the user inside the transaction.
- `UserResource::can()`: without a record, `users.<action>` through the Gate; with one, `view` needs `UserPolicy::view` or `update`, `edit` needs `UserPolicy::update` and no `userUpdateDenial()`, `delete` needs `UserPolicy::delete` and no `userDeletionDenial()`. `beforeDelete()` checks rule 3 once more inside the delete's transaction, from locked rows (below).
- The rules are in `Hata\Support\Permissions\AccessRules` (scoped: one per request), the permission checks in `Hata\Policies\UserPolicy`.

## Cost per request

- List: the page and its count, the roles of the page's rows with their permissions and the rows' direct permissions (eager loaded, three queries: rule 8 compares them with the actor's permission names, read once per request), and one count of super admins for the rows' Delete (`AccessRules::superAdminCount()`, remembered for the request and forgotten after a role change or a delete). A fixed number whatever the rows; held by the users list query tests.
- Delete: one locking query for rule 3 when the user is a super admin.
- Form: the role options (one query) and the roles with their permissions once per actor for the assignable roles (`AccessRules::assignableRoles()`), whatever the number of roles.

## The user model

The site owns its `User` model and `auth.providers.users.model`; Hata never names the class. The host's model is

```php
class User extends Authenticatable implements HataUser   // Hata\Contracts\HataUser
{
    use HasFactory, IsHataUser, Notifiable;                 // Hata\Models\Concerns\IsHataUser
}
```

- `HataUser` extends `HasLocalePreference`, Laravel's `MustVerifyEmail` and Fortify's `PasskeyUser` and declares `isSuperAdmin()`, `initials()` and `hasConfirmedEmail()`; it is the type Hata takes and returns for users (`Authenticatable&HataUser` in Eloquent generics).
- `IsHataUser` brings `HasRoles`, `HasSearchIndex`, `PasskeyAuthenticatable`, `TwoFactorAuthenticatable`, `preferredLocale()` and the methods above, and adds Hata's fillable (`name, email, password, locale`; skipped for an unguarded host model, `$guarded = []`, which already fills every column), hidden (password, 2FA secrets, remember token, `search_index`) and casts (`email_verified_at`, `password` hashed) in `initializeIsHataUser()` on top of the host's own; a cast the host declares for the same column wins. A field a site's subclass of `UserResource` adds needs no `$fillable` entry: `SaveRecord` writes only the declared fields' values, with `forceFill()`.
- `hasVerifiedEmail()` says whether the user may enter, `hasConfirmedEmail()` whether the email is known to be theirs ([security](security.md)). The model needs nothing more: the methods are in `IsHataUser` and Laravel's own user, and a model that already implements `MustVerifyEmail` may go on doing so. A method the host writes in its own class wins.
- `Hata::userModel()` returns the configured class and throws a `LogicException` naming `IsHataUser` unless it extends `Illuminate\Foundation\Auth\User`, implements `HataUser` and uses `IsHataUser` (checked once per class in a process). Queries, creation and relations (`Entry::author`, `Media::uploader`, `MaintenanceRun::user`) go through it.
- `UserPolicy` is registered for the configured class exactly (when it implements `HataUser`), so a host policy Laravel would guess (`App\Policies\UserPolicy`) never replaces Hata's users checks, and for the `HataUser` interface as the fallback (the Gate matches any class implementing it). Boot never throws for a host without the trait yet. The edit page resolves the route's key through the resource's query (404 when missing).
- Hata's columns on `users` (2FA, `locale`, `search_index`) come from its own `add_*_to_users_table` migrations.

## Tests

`tests/Feature/Actions/Users/*` (protection rules), `tests/Feature/Admin/Users/*` (`UserResourceRulesTest`: the host's password policy read at validation, a soft-deleting host model without a trash or prune, rule 3 over soft-deleted super admins, the remembered "stronger" answer; pages, access, view mode, rule 8 in the list, the page and forged requests, search, filter, sorting, URL, bulk Delete, N+1; `UserResourceConfigTest`: a subclass in the config, a wrong class refused, a ULID user model refused, extension columns on `resources.users`, the locked last-super-admin read), `tests/Feature/Admin/Lists/UserColumnsTest.php`, `tests/Feature/Package/HostUserModelTest.php` (the configured model, the missing trait, the host's own fillable and casts, an unguarded host, a guessed host policy, a missing user).
