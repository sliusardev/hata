# Account pages on Hata's API (roadmap item 5a) — design and plan

Date: 2026-12-13. Target: v0.18.0. Branch: `account-pages`.

## Intent

The four account pages (Profile, Language, Security, Appearance) are the last admin screens left over from the
Livewire starter kit: four one-off SFC components with their own layout (`x-hata::settings.layout`). The owner's rule
is "everything on the shared API" (Resource/Page/Form): they become `Hata\Pages\Page`s of one cluster, "Account", so a
site or a module extends them the way it extends every other screen — add a tab (a Page in the cluster), add fields
(form cards), and look the same as the rest of the admin (cards, the cluster's side tabs).

The next release (panels, A) puts a profile in every panel. This one builds the seam for it: a cluster that declares
its own place, outside the admin.

## Goals

- `AccountCluster` (key `account`) served at `/settings`, open to **every signed-in user** (no `admin.access`), as today.
- Profile, Language, Security, Appearance are Pages of it; a site or module adds a tab with a Page whose `cluster()` is
  `AccountCluster::class` (listed in `config/hata.php → pages` or `Hata::pages()->add()`).
- Profile and Language are page forms (`form()` + `save()`), with form cards (target `profile`) drawn in Hata's card
  frame like on any other form.
- The cluster engine learns two things, both generic: a cluster's own path and whether it needs `admin.access`; a page's
  own route middleware.

## Non-goals

- Panels (release A): no Panel object, no `access()` closure, no per-panel profile. Only the seam.
- Changing what the pages do: same fields, same rules (`ProfileValidationRules`, `PasswordValidationRules`), same
  Fortify 2FA / passkeys behaviour, appearance stays in the browser (`$flux.appearance`).
- Registration (`register` target) stays as it is: Fortify's plain form, cards bare.
- Header actions on Pages (Filament's `getHeaderActions()`): not in this release.

## Anti-goals

- A second page system next to `Pages` (a separate account registry): rejected, see Approaches.
- Any query or registry work on requests that are not the account pages' own (performance-first).

## Approaches (owner chose A, 2026-12-13)

- **A. The cluster declares where it lives (chosen).** `Cluster::path(): ?string` (null = under the admin, as now) and
  `Cluster::requiresAdminAccess(): bool` (default true). The route registration groups a cluster with its own path
  outside the admin group, with `auth` instead of `auth, verified, can:admin.access`; the page guard skips
  `admin.access` for such a cluster's pages and still checks the page's permission. In release A `path()` becomes the
  panel's path. Small, one model.
- B. A separate `Hata::accountPages()` registry and routes file: a second page system, merged back in release A.
- C. Minimal panels now (admin + cabinet): the start of release A without its design; too big for 5a.

Address: owner chose to keep `/settings/*` for every signed-in user (2026-12-13).

## Design

### Engine (`src/Pages`)

- `Cluster::path(): ?string` — the cluster's address from the site root (`'settings'`), or null (default) for
  `<admin>/<key>`. Validated like a key (lowercase, digits, hyphens, `/` allowed between segments); its first segment
  must not be taken by another route at boot (same check style as `Pages::takenSegments()` for the admin; here against
  the routes already registered — Hata's `settings`, `login`, … — so the account cluster reserves `settings`).
- `Cluster::requiresAdminAccess(): bool` — default true. False only makes sense with a `path()`; a cluster under the
  admin returning false is a registration mistake (`InvalidArgumentException`).
- `PageEntry::path()` / `route()`: for a page of a cluster with its own path, the path is `<cluster path>/<slug>` and
  the route name is `<cluster key>.<slug>` (so `account.profile`); otherwise unchanged (`admin.pages.<key>`). The
  cluster's redirect route is `<cluster key>` at `<cluster path>` (so `account` at `/settings`), via `ClusterController`.
- `Page::routeMiddleware(): array` (Filament's name) — extra middleware for the page's route; default `[]`. Security
  returns `['password.confirm']`.
- `Page::allows()` / `GuardsPage`: `admin.access` is required only when the page's cluster requires it.
- `routes/admin.php`'s page registration splits pages into two groups: admin (unchanged) and own-path clusters,
  `['web', 'auth']` + the page's `routeMiddleware()`. (`verified` is not added: today's account routes have only `auth`,
  and email verification stays disabled, decision 2.)
- The layout's cluster tabs (`ClusterNavigation`) and the header's cluster title work as for any cluster; the admin
  sidebar is the same layout (`hata::layouts.app`) it is today on `/settings/*`.
- Cost: route registration only (cached route lists run none of it); per request one registry lookup, as for every page.

### `Hata\Pages\AccountCluster` and `Hata\Pages\AccountPage`

- `AccountCluster` (final, Hata's own, `addOwnCluster`): key `account`, path `settings`, `requiresAdminAccess()` false,
  title `hata::settings.heading`, side tabs (`SubNavigationPosition::Start`), natural width like the settings cluster.
- `AccountPage` (abstract, like `SettingsPage`): `cluster()` = `AccountCluster`, `permission()` = null (any signed-in
  user). Hata's pages are `ProfilePage` (key `profile`), `LanguagePage`, `SecurityPage`, `AppearancePage` in
  `src/Livewire/Account/`, slugs = keys (`profile|language|security|appearance`). A site's
  page in the cluster need not extend `AccountPage`; it then sets `cluster()` and `permission()` itself.
- Hata's own pages are added with `addOwn()`; their permission and cluster are locked as for Hata's other own pages.

### The pages

| Page | Address | Route | Content |
|---|---|---|---|
| Profile | `/settings/profile` | `account.profile` | form: Section (name, email) + form cards `profile`; below it, the delete-account block |
| Language | `/settings/language` | `account.language` | form: Select `locale` from `hata.panel.interface_locales` |
| Security | `/settings/security` | `account.security` | form: Section "password" (current, new, confirm); below it the 2FA and passkeys blocks |
| Appearance | `/settings/appearance` | `account.appearance` | own view: the light/dark/system choice (browser state, no form) |

`/settings` redirects to the first page (`account` route).

- **Profile.** `save()` keeps today's behaviour: one transaction for the user and the cards, email change resets
  `email_verified_at`, `FormCardFailed` rolls back and shows the failure. Form cards (target `profile`, areas
  top/main/side) are drawn **in the card frame** now that the fields are in a Section card (one column: top, the
  Section, main, side). `register` stays bare. The page needs the form-card support the resource form has
  (`HasFormExtensions`); it is used here on a Page for the first time — the builder wires it into the page form's
  render and save, keeping it reusable for any Page later.
- **Delete account** stays the existing `delete-user-form` / `delete-user-modal` component, drawn under the Profile form
  in a "danger" card (no header-actions API in this release).
- **Language.** `save()` stores `users.locale`, then a full redirect to the page with `Toast::success` (so the interface
  and `<html lang>` switch). The Select gets the dropdown search automatically above seven options (decision 98).
- **Security.** Password change is the form (`save()` = today's `updatePassword()`: fields reset on a failed validation
  and after success, Fortify's password rules). The 2FA and passkeys parts move from the SFC into the page's own view
  under the form, keeping their component logic (the two-factor modal and recovery codes components unchanged). Route
  middleware `password.confirm`. The well-known passkey endpoints point at `account.security`.
- **Appearance.** A Page with its own view (no form, no Save bar); the segmented radio as today, inside a card.

### Renames and removals

- Route names `profile.edit|language.edit|security.edit|appearance.edit` → `account.profile|language|security|appearance`
  (no aliases: no real site yet). Updated: sidebar user menu, desktop user menu, `routes/web.php` dashboard redirect for
  users without admin access, the "My profile" menu item (its active routes become `account.*`), the passkey
  well-known route, tests, docs.
- Removed: `routes/settings.php` page routes (the file keeps the well-known route, or that route moves to `web.php`),
  `resources/views/livewire/settings/{profile,language,security,appearance}.blade.php`,
  `resources/views/components/settings/layout.blade.php`, `partials/settings-heading` if unused.

### Docs

- `docs/specs/user-settings.md` rewritten (rename to `account.md`, CLAUDE.md link updated); `hata-pages.md` gets
  `Cluster::path()`, `requiresAdminAccess()`, `Page::routeMiddleware()`, account cluster extension example;
  `admin-extensions.md` (form cards on `profile` now framed); `admin-menu.md` (route names).
- Decision 106: "The account pages are a cluster of Pages outside the admin" (date, reason: shared API, panel seam).

### Owner additions (2026-12-13)

- **`hata.account.profile_page`**: a site's `ProfilePage` subclass is named in `config/hata.php` (`account.profile_page`,
  default `Hata\Livewire\Account\ProfilePage`), as `hata.users.resource` names a `UserResource` subclass; another class
  is refused at boot.
- **Profile saves through `SaveRecord`**: the form is a resource's form of the user model, so a subclass may add
  relationship fields (a relationship Repeater is refused); the form cards save in the same transaction.

## Left to the builder

- Where the 2FA/passkeys logic lives (page class methods vs. a small Livewire child component) — keep behaviour and
  tests identical; prefer the smallest move.
- Whether `HasFormExtensions` hooks into `Page`'s form through the trait directly on `ProfilePage` or through a generic
  `Page::formCardTarget(): ?string` — prefer the generic one if it is cheap (one method, null by default).
- The exact check of `Cluster::path()`'s first segment against existing routes.

## Plan (4 tasks, branch `account-pages`)

1. **Engine** (Opus): `Cluster::path()`, `requiresAdminAccess()`, `Page::routeMiddleware()`, route registration of
   own-path clusters, guard, `PageEntry` names/paths, `ClusterController` for both kinds, mistakes refused. Tests:
   a workbench cluster with a path, guest → login, user without `admin.access` → 200, page permission still checked,
   middleware applied, refusal cases; existing Pages/cluster tests green.
2. **Profile and Language** (Opus): `AccountCluster`, `AccountPage`, `ProfilePage` with framed form cards and the
   delete block, `LanguagePage`; renames in menus/redirects; old SFCs and settings layout removed for these two.
   Tests: `ProfileUpdateTest`, `ProfileCardsTest`, `LanguageUpdateTest`, `SetLocaleTest`, menu/access tests updated.
3. **Security and Appearance** (Opus): `SecurityPage` (form + 2FA/passkeys view, `password.confirm`), `AppearancePage`,
   well-known route, remaining old files removed. Tests: `SecurityTest`, 2FA/passkey tests updated.
4. **Docs and decision 106** (Sonnet): specs, CLAUDE.md, decision; then final review (Opus), full 3-DB suites,
   `npm run build` if views changed classes, republish demo assets, owner's browser pass, ask before merge/push/tag.
