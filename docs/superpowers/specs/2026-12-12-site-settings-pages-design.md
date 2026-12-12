# Site settings on the shared API: design and plan

Roadmap item 5. Target **v0.17.0**, branch `site-settings-pages`. Design and plan in one document (mid-size project,
faster process). Owner's choices (2026-12-12): the old `?tab=` addresses go without redirects; conditional fields
are `visibleJs()`/`hiddenJs()`, not `live()`; a module adds a section as an ordinary page of the cluster.

## Goal

The site settings page stops being a one-off shell with its own registry and base class. It becomes a **cluster of
Hata pages** (as Maintenance did in v0.15.0), and each section is a page whose form is Hata's shared form. What stays:
every stored key, the config overrides (decision 36), changed-only saving, secrets never sent to the browser, all or
nothing per save, per-section access.

## What goes

- `Hata\Support\Admin\SettingsSections`, `SettingsSection`, `Hata::settings()`, `SettingsSections::ALIASES`.
- `Hata\Livewire\Admin\Settings\SettingsSectionPage` and `Concerns\AuthorizesSettingsSection`.
- The shell `livewire/admin/settings/edit.blade.php`, the route `admin.settings.edit`, `<x-hata::admin.settings-section>`
  and the seven SFC sections under `livewire/admin/settings/sections/`.
- `?tab=<key>` and the aliases `general`, `logo`, `colors` (no redirects: no real site yet).

## What comes

### `Hata\Pages\SettingsCluster` (Hata's own)

Key `settings` (so `/admin/settings` is the cluster's address and redirects to the user's first page), title
`hata::site_settings.title`, icon `cog-6-tooth`, group `administration`, the current menu sort,
`SubNavigationPosition::Start` (the sections stay a column at the side, a scrolling row on a phone, as now). Registered
with `addOwnCluster()` next to `MaintenanceCluster`. The menu entry shows when the user may open at least one of its
pages, decided from permissions only (the cluster rule that exists).

### `Hata\Pages\SettingsPage` (base, Filament's name from spatie-settings)

An abstract `Page` whose form fields are **site setting keys** (a field's name is the key):

- `cluster()` → `SettingsCluster::class`; `permission()` → `settings.edit`; `slug()` defaults to the key without
  a `-settings` suffix; `naturalContentWidth()` `3xl` (the cluster bar takes it).
- `mount()`: fills the form with the values **in effect** (for a key over a config path, `config()` with the stored
  settings already applied; for a stored-only key, `SiteSettings::value()`), through
  `mutateFormDataBeforeFill(array $data): array` (Filament's name), and keeps that copy in a `#[Locked]` `$loaded`.
- A field whose key is not defined (`SiteSettings::isDefined()`) is a mistake: `LogicException` in local and
  testing, else left out and logged once (today's rule, now checked when the form is built).
- Encrypted keys and `TextInput::password()` fields are never filled (the field's own `password()` rule already
  starts it empty and writes it only when typed); an encrypted key without `password()` is refused when the form is
  built, so a secret can never reach the browser by mistake.
- `save()`: `$this->form->getState()` (validation, the fields' own casts), `mutateFormDataBeforeSave(array $data): array`,
  then **only the keys whose value differs from `$loaded`** (same normalisation as today) plus typed secrets; a blank
  becomes null (removes the row, `.env` takes over again). A hook `beforeSave(array $changed): bool` (for Media's
  confirmation dialog) and `persist(array $changed): void` (default `SiteSettings::put()`; Hata's pages call their
  actions) run inside one transaction. Then a success toast and a full redirect to the page itself (the layout shows a
  new site name or colours). Nothing changed → nothing written, the same toast.
- The shared form already draws the save bar and the unsaved-changes guard (leaving the page and switching tabs of the
  cluster are both navigation), so the section-level Alpine `isDirty()` goes.
- Labels: Hata's own pages set `label('hata::site_settings.…')`; a site's page uses `hata_pages.<key>.fields.<name>`
  as every page does.

A site or module adds a section by writing a `SettingsPage` (or any `Page` with `cluster(): SettingsCluster::class`)
and listing it in `config/hata.php` → `pages` or `Hata::pages()->add()`. It removes or changes Hata's own through the
pages registry's `remove()`/`modify()` as for any page. `tests/fixtures/ShopSettingsSection.php` becomes
`ShopSettingsPage` and keeps proving it.

### Forms: `visibleJs()` / `hiddenJs()` (Filament 4's names)

`->visibleJs(<<<'JS' $get('mail_mailer') === 'smtp' JS)`: a JavaScript expression evaluated in the browser, with
`$get(name)` reading the form's current state (`$wire.data`), drawn as Alpine `x-show` on the field's wrapper. No
request when the value changes. The field is still part of the form on the server: it is filled, validated and
saved; conditional requirements go through rules (`required_if`), as in Filament. A `Section` takes them too (hides
the whole card). Applies to a resource's and a page's form (theme settings and content types refuse it with the other
page/resource-only methods, `Field::problemIn()`). The forms spec moves it out of "Not yet in Hata"; `live()` stays
there.

### The seven pages

| Page class (`Hata\Livewire\Admin\Settings\…`) | Slug | Built as |
|---|---|---|
| `SiteSettingsPage` | `site` | `SettingsPage`: site name, timezone (searchable `Select`), home page (`Select` searchable over live `pages` records of the default language, "Built-in home page" as the empty option), description per active content language (`Textarea` `translatable()`), share image (`MediaFile` accept image); `persist()` → `UpdateSiteSettings` + `SetShareImage`/`RemoveShareImage` |
| `LanguagesSettingsPage` | `languages` | `Page` with its own view (changes apply at once, as now); the default interface language moves to a small `SettingsPage` form inside it or stays a one-field form on the page (decided in Task 3; one Save, no second shell) |
| `ContentTypesSettingsPage` | `content` | `Page` with its own view (switches applied at once, confirm on switching off), logic moved from the SFC into the class |
| `AccessSettingsPage` | `access` | `SettingsPage`: `Toggle` registration; `Select` role with `disableOptionWhen()` (not assignable) and the super-admin left out; the "role opens the admin" warning a `Placeholder` with `visibleJs()` over the roles that have `admin.access` (one query when the form is built) |
| `MailSettingsPage` | `mail` | `SettingsPage`: mailer `Select` (server/smtp), SMTP `Section` `visibleJs()`, password `password()->revealable()`; `mutateFormDataBeforeSave` adds the whole connection when SMTP is chosen; "Send a test email" a header action (`getHeaderActions()` if the page API has it, else a button in a custom view part) |
| `AppearanceSettingsPage` | `appearance` | `SettingsPage`: two `MediaFile` logos (accept image, SVG allowed), scheme `Select`, company colour `ColorPicker` and gray `Select` (`visibleJs()` for custom), tint `Toggle`; `persist()` → `SetLogo`/`RemoveLogo` + `UpdateSiteSettings` in the transaction; the live colour preview stays a view part of the page (Alpine watches `$wire.data.color_*` and asks the page for the CSS once per change: one small request, this page only); the dangling-logo "Remove" stays |
| `MediaSettingsPage` | `media` | `SettingsPage` on `MediaSection`'s logic: optimization fields (`visibleJs()` while on), limits, storage `Select` and the S3 `Section` (`visibleJs()`), secret `password()`; the test-connection result, direct-serving status, "optimize existing" and "other disk" blocks stay view parts; `beforeSave()` keeps the confirm-on-moved-bucket dialog |

Behaviour that stays exactly as the spec says today: the home page check (`home.unavailable`), share image and logo
rules and usages, mail "store the whole connection", media storage tests, limits against the server cap, the
private-disk rule, the direct probe on these pages.

### Links that change

`Setting::usageUrl()` (logo → appearance page, share image → site page), `partials/site/home-hint`,
`partials/media-direct-probe` (forces the probe on `admin.pages.media-settings` instead of `admin.settings.edit`),
the media index and optimize pages, `ContentWidthTest`, `AdminTopbarTest`. Route names are `admin.pages.<key>-settings`.

### Panels (roadmap, after "everything on the shared API")

The settings cluster is site-wide and belongs to the main panel only (as the 2026-12-08 panels plan says Hata's own
sections do). Nothing here blocks panels: the cluster and its pages are ordinary `Page` API, which panels will scope;
per-panel brand and colours will be the Panel object's, and Appearance edits the main panel's.

### Cost per request

Unchanged or less: one page per request instead of the shell plus a dynamic component; the form is built only on the
page's own requests; the menu entry decides from permissions; `visibleJs()` adds no request. Appearance's preview: one
request per colour change, on that page only (today: the same, via `wire:model.live`).

### Decision 105

"Site settings are a cluster of settings pages on the shared form" — supersedes decision 75 (registered sections);
decision 36 kept (changed-only saving).

## Plan

Tests: SQLite only during the tasks (focused files + phpstan on touched paths); all three databases in parallel at the
end. Existing section tests are rewritten per page (same assertions on behaviour, new addresses and state `data.*`
instead of `values.*`).

### Task 1 (subagent, Opus): the base and the simple pages

- `visibleJs()`/`hiddenJs()` on `Field` and `Section`, the views (`x-show`), `problemIn()` refusals, tests
  (`VisibleJsTest`).
- `SettingsCluster`, `SettingsPage` (fill from config in effect, `$loaded`, changed-only, secrets, mutate hooks,
  `beforeSave`, `persist`, transaction, toast + redirect, undefined-key check), tests (`SettingsPageTest`, the shop
  fixture as `ShopSettingsPage`).
- `SiteSettingsPage`, `AccessSettingsPage`, `MailSettingsPage` with their tests (port `SiteSectionTest`,
  `AccessSectionTest`, `MailSectionTest`, `ShareImageTest`, `HomePageTest` links).
- The old shell stays registered until Task 3, so the suite stays green.

### Task 2 (subagent, Opus): Appearance and Media

- `AppearanceSettingsPage` (logos, colours, preview part), `MediaSettingsPage` (on `MediaSection`'s logic, view
  parts, confirm dialog), ports of `AppearanceSectionTest`, `MediaSettingsTest`, `MediaStorageSettingsTest`,
  `MediaDirectCheckTest`.

### Task 3 (me, inline): Languages, Content types, removal

- `LanguagesSettingsPage`, `ContentTypesSettingsPage` (own views, logic into classes), ports of
  `LanguagesSectionTest`, `ContentTypeSwitchTest`, `ContentLanguagesTest`.
- Remove the shell, the registry, `Hata::settings()`, `SettingsSectionPage`, the component, the route; fix the links
  listed above; `SettingsShellTest`/`SettingsSectionsTest` become a cluster test.

### Task 4 (me, inline): docs, demo, review

- Decision 105 + CLAUDE.md index line; specs: site-settings (rewritten Page/Sections parts), hata-pages
  (`SettingsPage`, `SettingsCluster`), forms (`visibleJs()`), admin-extensions and package (adding a section),
  admin-menu, media (links).
- `npm run build` if views need it, republish in the demo, browser check of the seven pages in the demo.
- Final whole-branch review (Opus), fix wave, full suite on three databases, owner's browser pass, then ask before
  merge, push and tag v0.17.0.
