# Project notes for Claude Code

Hata is a Composer package (`sliusardev/hata`, namespace `Hata\`): a content management framework (CMF) for Laravel, with an admin panel (users, roles, permissions, site settings, media library, maintenance, content types with public pages). A client site is a fresh Laravel app that requires it and runs `php artisan hata:install`. This repository is the package; the app to look at it in a browser is the demo at `/Users/vitalii/Herd/hata-demo` (https://hata.test), which requires this checkout through a Composer path repository (symlink), so an edit here shows there at once. Laravel Boost (its guidelines, MCP server, `AGENTS.md`) is installed in the demo, not here. Install, update and the extension API: [docs/specs/package.md](docs/specs/package.md).

## Stack (verified 2026-11-23)

| Package | Version |
|---|---|
| PHP | `^8.4` (local 8.5; CI 8.4 and 8.5) |
| laravel/framework | `^13.17` (locked 13.43) |
| livewire/livewire | `^4.4` (locked 4.4.9; SFC, no Volt) |
| livewire/flux | `~2.21.0` **free** (no `livewire/flux-pro`); pinned to the minor because Flux's CSS is compiled into `dist/` |
| livewire/blaze | 1.0 |
| spatie/laravel-permission | 8.5 (Hata supplies its config defaults; the site needs no `config/permission.php`) |
| laravel/fortify | 1.42 (auth backend, passkeys, 2FA; configured at runtime by Hata) |
| orchestra/testbench | 11.3 (dev: the test application; `testbench.yaml`, `workbench/`) |
| pestphp/pest | 5.3 |
| larastan/larastan | 3.15, level 7 (`composer types:check`) |
| laravel/pint | 1.32 |
| intervention/image | 4.4 (image driver for `Illuminate\Image`; imagick if loaded, else gd) |
| league/flysystem-aws-s3-v3 | 3.35 (S3 adapter for the optional cloud media disk; any S3-compatible service) |
| symfony/html-sanitizer | 8.1 (allowlist sanitizer for record bodies, `Hata\Support\Content\BodySanitizer`; PHP's `Dom\HTMLDocument` parser) |
| Tailwind | 4, built by vite-plus (`npm run build` → `dist/`, committed; sites never run npm) |
| @tiptap/core, @tiptap/pm, @tiptap/starter-kit | 3.34.0 (npm, the rich text editor; loaded with `import()` only on pages with an editor) |

## Package structure

- **Layout:** `src/` (`Hata\`), `config/hata.php` (the one published config; `config/internal/` holds the language catalogue and the permission groups, never published), `database/{migrations,factories,seeders}` (`Hata\Database\…`), `resources/{views,lang,lang-framework,css,js,static}`, `routes/{web,admin,settings}.php`, `dist/` (built assets, committed), `stubs/` (installer stubs and `htaccess`), `tests/` (Pest on Testbench), `workbench/` (the test host's `App\Models\User`, its factory, seeders and `WorkbenchServiceProvider` with the host defaults).
- **Service provider:** `Hata\HataServiceProvider` (auto-discovered) does what the app's `AppServiceProvider`, `bootstrap/app.php` and `routes/console.php` did: merges `hata.*` (`HataConfig`), applies `SiteSettings`, registers routes, the `Route::localized()` macro, middleware (`SetLocale` and `UseThemeForLivewire` on `web`, `LookUpContent` before `StartSession`), views, translations, Livewire and Blade namespaces, Flux overrides, migrations, commands, the schedule, the morph map, the admin menu and the asset directives. It registers `Hata\Providers\ContentServiceProvider` and `FortifyServiceProvider`.
- **Livewire SFC pages:** `resources/views/livewire/**/name.blade.php`, namespace `hata::` (`Livewire::addNamespace('hata', …)`), e.g. `hata::admin.users.index`. File names are plain ASCII, without Livewire's ⚡ prefix (Livewire finds both): macOS's `unzip` cannot extract UTF-8 names from the release archive, and Composer's fallback needs `php-zip`, which some hosts lack (`PackageFilesTest` guards it). Every full page declares its layout: `#[Layout('hata::layouts.app')]` (crop: `hata::layouts.focus`).
- **Full-page routes:** `Route::livewire('settings/profile', 'hata::settings.profile')->name(...)`. Layout `hata::layouts.app` → `resources/views/layouts/app/sidebar.blade.php`; every layout is also the component `<x-hata::layouts.…>` (`HataServiceProvider::LAYOUTS`).
- **Views and components:** views are `hata::…` (`hata::welcome`, `hata::site.entry`, `hata::partials.head`); anonymous components `<x-hata::confirm-modal>`, `<x-hata::admin.row-actions>` and the rest under `resources/views/components`. A site overrides a Blade view, component or layout in `resources/views/vendor/hata/…`; Livewire SFC pages cannot be overridden that way.
- **Page titles:** set with the `#[Title('...')]` attribute, which takes a literal string, so it can't be translated. Translated titles go through `render()`/`->title(__('...'))`; see the decisions (`docs/decisions.md`).
- **Auth views:** `resources/views/auth/*.blade.php` (`hata::auth.login` and so on; plain Blade, rendered by Fortify via `Hata\Providers\FortifyServiceProvider::configureViews`).
- **Settings:** `routes/settings.php` (profile, language, appearance, security), sub-navigation in `<x-hata::settings.layout>` (`resources/views/components/settings/layout.blade.php`).
- **Toasts:** `Flux::toast(...)` with `<flux:toast.group>` persisted in the sidebar layout.
- **Existing Actions:** `src/Actions/Fortify/*` (Fortify contracts, method names set by Fortify). `src/Concerns/*ValidationRules.php` are validation-rule traits.
- **The user model is the site's:** Hata resolves it with `Hata::userModel()` (from `auth.providers.users.model`) and never names `App\Models\User`; the model implements `Hata\Contracts\AdminUser` and uses `Hata\Models\Concerns\IsAdminUser` (written by `hata:install`); see `docs/specs/users.md`.
- **Host defaults:** `Date::use(CarbonImmutable::class)`, `DB::prohibitDestructiveCommands()` and `Password::defaults()` are the host's (its `AppServiceProvider`, written by `hata:install` from `stubs/app-service-provider-defaults.stub`), never Hata's; the suite runs without them (decision 71).
- **Assets:** `npm run build` writes `dist/` (`base: /vendor/hata/`, manifest `dist/.vite/manifest.json`); a site gets them in `public/vendor/hata` through the `hata-assets` publish in its `post-autoload-dump` (every `composer install`, update and dump-autoload; also under `laravel-assets` on `composer update`). Views print them with `@hataAssets`/`@hataFonts` (`Hata\Support\Assets\HataAssets`, its own `HataVite`); a module adds its own with `Hata\Support\Admin\AdminAssets::add()`. Commit `dist/` with every change to `resources/css` or `resources/js`; CI fails when it is stale.
- **Media batches:** `Hata\Actions\Media\MediaBatchEngine` (run state, lock, heartbeat, budgets, pause/resume/stop) is the base of `OptimizeExistingMedia` and `MoveMediaToDisk`; each has its queue job (`Hata\Jobs\MediaBatchJob` base), command (`Hata\Console\Commands\MediaBatchCommand` base: `media:optimize`, `media:move-disk {public|s3}`) and page (`Hata\Livewire\Admin\MediaBatchPage` base: `/admin/media/optimize`, `/admin/media/move`).
- **Scheduler:** `media:prune-deleted` and `content:prune-trash` run `daily()` (registered by `HataServiceProvider` on the host's `Schedule`); the first deletes the objects in `media_pending_deletions` when due: replaced objects on S3 and on the `public` disk, and their originals on `local`. Batches and the library page prune too, so no cron is required.
- **Media disks:** `config/hata.php` → `hata.media.disk` is `public` (rasters, static after `storage:link`) or `s3`; `local` stays private for originals, SVG and documents. `MEDIA_DISK=local` in `.env` is the private mode (everything through the app, no link, no move offered); saving the Media section stores `public` and ends it (decision 52, kept by decision 75). `Hata\Support\Media\MediaDisks` holds placement, `DirectServing` the link/probe state; see decision 52.
- **Cache locks:** media rebuilds, moves and batches use cache locks, so web, queue and CLI need one shared cache store (database, redis or file on one server), never `array`.
- **Migrations:** Hata's own load from `database/migrations` (`loadMigrationsFrom`); Laravel's users, cache and jobs tables are the host's. From the first release on, a shipped migration is never edited: a change is a new migration (decision 71).
- **Tests:** Pest on Orchestra Testbench (`Tests\TestCase`, `testbench.yaml`, `workbench/`), SQLite `:memory:` by default (phpunit.xml). Suites `Unit`, `Feature`, `AdminPath` (a custom admin path set before the routes load), `SeoRoutesOff` (sitemap and robots switched off before the routes load) and `Install` (no `RefreshDatabase`; the installer against host fixtures in `tests/fixtures/host`). `Tests\TestCase::call()` resets the scoped instances before every request, as separate requests would. `composer test` = pint --test + phpstan + pest. Run one database's suite at a time (SQLite, MySQL, PostgreSQL), and don't use `pest --parallel` (it crashes in Pest's Paratest wrapper). CI (`.github/workflows/tests.yml`): Pint and PHPStan, the `dist/` freshness check, and the suite on PHP 8.4/8.5 × SQLite/MySQL/PostgreSQL.
- **Translations** live in `resources/lang/en` and `resources/lang/uk` as `hata::` (PHP files; see Conventions).
- **Public site:** the home page (`HomeController`: the chosen page, the plain `hata::site.home-plain` where it is not public, or the Hata introduction `hata::site.home` while none is chosen, decision 79) and the content records at their addresses, both inside `Route::localized()`. Records are plain Blade (`ContentController`, `hata::layouts.site`, `hata::site.entry`, `site.list`, `site.term`, `partials/site/language-switcher.blade.php`), never Livewire, styled by their own small Vite entry `resources/css/site.css` (not the admin's `app.css`); see decision 59. With a theme in use, its views draw them first and the built-in views are the chains' last step (`ThemeViews`, decision 85). The head is printed by `@hataHead` from the scoped `Hata\Support\Seo\PageMeta`; `/sitemap.xml` and `/robots.txt` are `SitemapController` and `RobotsController` (decisions 76–78).
- **Content:** the registry `Hata\Support\Content\ContentTypes` (`ContentType` classes: the kit's `PagesType`, `PostsType`, `CategoriesType`, `TagsType` in `src/Support/Content/Types`, a site's in its `app/ContentTypes`; listed in `config/hata.php` → `content.types` and registered by `ContentServiceProvider`; a new one is written into the site by `php artisan make:content-type`), the models `Entry`/`EntryGroup`/`EntryRedirect`, paths and slugs in `EntryPaths`, bodies through `BodySanitizer` (save) and `BodyRenderer` (render), save and trash actions in `Hata\Actions\Content`, the admin pages `hata::admin.content.*` (their logic in the classes `Hata\Livewire\Admin\EntryListPage`, `EntryFormPage` and `EntryEditPage`, the pages hold the markup), and the public side `LookUpContent`/`ContentRouter`/`ContentLookup`/`ContentMatch`/`ContentController`. Spec: `docs/specs/content.md`.
- **Admin menu:** `Hata\Support\Admin\AdminMenu` (groups and items, Hata's own sections register through it); spec `docs/specs/admin-menu.md`.
- **Admin extension points:** the registries `AdminMenu`, `AdminTopbar`, `DashboardWidgets` and `SettingsSections` extend `Hata\Support\Admin\Registry\Registry` (`add`, `remove`, `modify`, `has`, `find`; entries implement `Entry` and use `HasChanges`), are reached through `Hata\Admin::menu()`/`topbar()`/`dashboard()`/`settings()`/`assets()`, and Hata registers its own in an application `booting` callback. Targeted registries (`Hata\Support\Admin\Registry\TargetedRegistry`, `TargetScope`) hold the lists' columns, filters, row actions and bulk actions (`src/Support/Admin/Lists`) and the forms' cards (`src/Support/Admin/Forms`, `FormExtension`), reached through `Admin::columns()`/`filters()`/`rowActions()`/`bulkActions()`/`formCards()` with a target (`users`, `profile`, `register`, `content.*`, `content.@records`, `content.@taxonomies`, `content.<type key>`); the list pages use `Hata\Livewire\Admin\Concerns\HasListExtensions`, the forms `HasFormExtensions`, a list's tests `Hata\Testing\AssertsListQueries`, and a content type switches form parts off with `without()`. The site's `app/Providers/HataAdminServiceProvider.php` is written by `hata:install`; `hata:admin` lists what is registered; dashboard widgets extend `Hata\Livewire\Admin\Widget` (`make:dashboard-widget`). Spec `docs/specs/admin-extensions.md`.
- **Themes:** `Hata\Themes` (records beside a page's own through `Hata\Support\Content\PublicRecords` and the helpers `records()`/`content_type()`/`list_url()`/`home_url()`; `ThemeRepository` reads the manifests of `config('hata.themes.path')`, `Themes` decides the theme in use per request behind the guard, `ThemeViews` the chains and the render fallback, `ThemeSettings` the per-theme settings row, `ThemeErrorPages` the public error pages, `ThemePreview`, `ThemeAssetPaths`, `ActiveTheme`, the base class `Theme`, the helpers `theme()`/`theme_asset()` in `src/Themes/helpers.php`); the asset route `theme.asset` (`ThemeAssetController`, no `web` group), the commands `make:theme` (from `stubs/theme/**`) and `themes:link`, the admin pages `hata::admin.themes.index`/`settings` (`ThemesPage`, `ThemeSettingsPage`, permission `themes.manage`), fixtures in `tests/fixtures/themes`, tests in `tests/Feature/Themes`. Spec `docs/specs/themes.md`.
- **Blocks:** block types are content types that are never routed (`Hata\Support\Content\BlockType`, `ContentType::routable()`, `ContentTypes::routable()`/`blocks()`; the shipped `TextBlock`, `ContactsBlock`, `SliderBlock`, `MenuBlock` in `src/Support/Content/Types/Blocks`, listed in `config/hata.php` → `content.types`; `make:content-type --block`), with the fields `Repeater`, `MenuItems` and `Link` (`src/Support/Content/Fields`); the table `block_placements` (`Hata\Models\BlockPlacement`, one row per block group; the actions `Hata\Actions\Blocks\SaveBlockPlacement` and `ReorderBlockPlacements`); the public side in `Hata\Blocks` (`Blocks` draws a position, `BlockContext` the page's context for the rules, `BlockFields` the values ready to print, `BlockView` the guarded render, `MenuResolver`/`MenuLink` the links, `BlockPositions` the theme's position labels), printed by a theme's `positions` with `@hataBlocks('key')`, `blocks()` or `blocks_in()` through `theme::blocks.<type>` → `hata::blocks.<type>` (`resources/views/blocks`); the admin's Blocks menu entry (one item, no submenu) and the Blocks page with two tabs, All blocks `hata::admin.blocks.index` (`BlockListPage`, sharing `Concerns\ListsEntries` and the `partials/admin/content/list-*` partials with the content list; a block type's `content/{type}` redirects there, `ContentType::adminListUrl()`) and Positions `hata::admin.blocks.positions` (`BlockPositionsPage`), the Placement card (`HasBlockPlacement`) and the Type and Position columns; tests in `tests/Feature/Blocks` and `tests/Feature/Admin/Blocks`. Spec `docs/specs/blocks.md`.
- **Installer:** `php artisan hata:install` (`InstallCommand`, the host-file edits in `Hata\Support\Install\HostFiles`); see `docs/specs/package.md`.
- A local MySQL and PostgreSQL 18 are available via Herd (`mysql`, `psql`; user `root`, database `hata_testing`) for running the suite against them.

## Flux free vs Pro

Flux 2.21 free ships `table` (with `sortable` columns, `paginate`), `pagination`, `toast`, `modal`, `select` (native), `checkbox`, `badge`, `callout`, `dropdown`. Because `flux:table` is in the free package, we use it instead of a custom table component. Pro-only components (e.g. `flux:select variant="listbox"`, date pickers, `flux:autocomplete`) must not be used.

## Decisions

The decisions, each with its date and its reason, are in [docs/decisions.md](docs/decisions.md): read the ones that
touch what you are changing before changing it. A new decision is added at the end of that file, and its one-line
name to this index, in the same commit.

1. CLAUDE.md is committed
2. Email verification stays disabled
3. The dashboard moves into the admin area
4. Use `flux:table`
5. Registration toggle (superseded)
6. Page titles are translation keys
7. Vendor literals without JSON files
8. Toast after a redirect
9. Language page
10. `welcome.blade.php` is not translated (superseded)
11. spatie/laravel-permission 8.4
12. Fortify `home` stays `/dashboard`
13. DatabaseSeeder no longer creates "Test User"
14. RoleSeeder only adds permissions
15. `Hata\Enums\SystemRole`
16. `CreateSuperAdmin` is an action without an actor
17. Artisan command output is in English
18. Starter registration tests are skipped
19. Laravel Boost appends its guidelines to this file
20. Cyrillic-aware case-insensitive search
21. Protection rules
22. Extra rule derived from rule 2
23. Rule 3 when removing a role
24. Rule 5 for users
25. Actions with an actor
26. When an admin edits a user
27. Shared UI pieces
28. Roles
29. Rule 5 for roles
30. Deleting a role
31. `roles.edit` without `roles.view`
32. Base component `Hata\Livewire\Admin\RoleFormPage`
33. Minimum PHP 8.4
34. CI
35. Per-record actions in every table go into a "⋮" dropdown
36. Site settings override config
37. Registration is switched at runtime
38. The site timezone is for display only
39. Default logo and uploaded logos
40. Color schemes are CSS variables
41. Media is served by a route, with ULID keys
42. Images go through Laravel's `Illuminate\Image`
43. Resize twice, store as-is on failure
44. Deleting a folder deletes its contents, and every delete is confirmed
45. Media URLs carry `?v=`; only the current version is cached for a week
46. One rebuild service for crop, replace and restore
47. Folders: collapsible tree, moves and per-folder menus
48. Media optimization picks its driver itself, and queued jobs re-apply the site settings
49. Logos are library files
50. Media on S3-compatible storage
51. The media route runs without the `web` middleware group
52. Local raster images are static files of the `public` disk
53. The media library renders in islands, narrowing is an explicit flag, and nothing inside an island uses a `wire:` action
54. Maintenance page with a reserved permission
55. Log viewer on the maintenance page, without a package
56. Content languages are a second set of languages, with the default one unprefixed
57. Content types are a registry in code over one `entries` table
58. One record per language, linked by `entry_groups`
59. Public records are one wildcard route resolved by `ContentRouter`
60. The body is written in Tiptap and cleaned on the server with `symfony/html-sanitizer`
61. Trash for 30 days, and no orphans
62. The site's content types are a list of classes in `config/hata.php`, written by a generator
63. Translations can be linked, unlinked and moved to another language
64. The content list shows every language by default, and a new record starts as published
65. With every language listed the content list has one row per group of translations, and saving a record does not leave the page
66. Content saves lock their rows, and the translation picker is its own component
67. "All languages" lists every record, not one row per group
68. Content types are switched on and off in Site settings, and the test suite runs with the pages type alone
69. An editor previews pages in a switched-off language, and "remember me" counts as possibly signed in
70. Taxonomies are content types, and their terms are records per language
71. Hata's migrations are squashed, its morph types mapped, and it relies on none of the host's defaults
72. Hata is a Composer package
73. Hata is open source under MIT
74. Shipped file names are plain ASCII
75. Site settings are registered sections
76. The head of a public page is printed from a scoped `PageMeta`, through `@hataHead`
77. `/sitemap.xml` is built on request, with `Last-Modified`
78. `/robots.txt` is a route, and the installer removes the stock file
79. The home page is a chosen record that follows its translations, with the Hata introduction or a plain home as the fallback
80. The last visited site language applies to guests only
81. Admin extension points share one registry base
82. The suite runs on PostgreSQL too
83. Admin extension points, release 2: lists and forms are extended through targeted registries
84. A content type's fields are searched through the search index, not through query rules
85. Themes are folders in the site, drawn by a chain that always ends at Hata's built-in views, and each theme is independent of the others
86. Menu children fold into submenus, and a theme's settings open in tabs that save one at a time
87. Blocks are records of non-routable content types, placed per group of translations in the positions a theme declares

## Conventions

- **Translations:** PHP files only in `resources/lang/{en,uk}`, loaded as the `hata::` namespace (`__('hata::users.title')`; a site overrides a line in `lang/vendor/hata/`). Laravel's own groups (`validation`, `passwords`, `pagination`, `auth.failed|password|throttle`) are global and live in `resources/lang-framework`. A content type's labels come from `translationPrefix()` (`''` for a site's type, `hata::` for the kit's) and a permission group's from the prefix it was registered with (`PermissionRegistry::register($group, $actions, 'shop::permissions')`). Keys are snake_case and nested by page/block. Every new key goes into both languages in the same change. `tests/Feature/Localization/TranslationParityTest.php` checks file/key parity, empty values and placeholders (also for `resources/lang-framework`, against Laravel's own English), that every `__('hata::group.key')` used in `src/` and `resources/views/` exists, that none is used without `hata::`, and that every vendor-map target exists.
- **Languages:** interface languages are `config('hata.admin.interface_locales')`; the `SetLocale` middleware (web group) applies, for a signed-in user, `users.locale` else the site's default, and for a guest the last visited site language else the site's default (`ContentLocales::interfaceDefault()`, not `config('app.locale')`). Content languages are `Hata\Support\Localization\ContentLocales`; public routes go inside `Route::localized()` and build their addresses with `ContentLocales::route()`.
- **Permissions:** declared in Hata's internal `config/internal/permissions.php` (`hata.permissions.groups`, not published), so a site or module adds its own groups only through `PermissionRegistry::register()`, never through config. Run `php artisan permissions:sync` (`--prune` deletes stale ones). Labels are `permissions.groups.*`/`permissions.items.*` in the registering owner's translations (`hata::permissions` for Hata's own and the kit types, the site's `permissions` by default, `shop::permissions` via the third argument of `register()`; `groupLabel()`/`permissionLabel()` fall back to the site's `permissions.*`); a test checks that every permission has a translation. Code checks permissions (`can('users.edit')`), never role names; the only exception is super-admin in `Gate::before`.
- **Admin routes:** `routes/admin.php`, prefix `config('hata.admin.path')` (`HATA_ADMIN_PATH`, default `admin`; one segment, validated by `Hata\Support\Admin\AdminPath` while the routes register; `/admin` in the specs and decisions means this path), names `admin.*`, middleware `auth, verified, can:admin.access`.
- **Tests:** `seedRolesAndPermissions()` (tests/Pest.php), and the factory states `User::factory()->withRole('editor')` and `->withPermissions([...])` (the workbench's `App\Models\User`, which plays the site's model). `Tests\TestCase` pins the content types to pages (decision 68).
- **Host code:** Hata never names the site's classes (`App\Models\User`, `App\…`); it reads them from config (`Hata::userModel()`) or receives them through its registries. A host file is changed only by `hata:install` or `make:content-type`, by its skeleton shape, and is left untouched with printed by-hand lines when it does not match.


## Specs

Short specs for each section of the site. Read the relevant one before changing that section. **Every change to a section's routes, permissions, forms, actions or rules updates its spec in the same commit; every new section (pages, posts, themes, …) gets a new spec here.**

- [User settings](docs/specs/user-settings.md): profile, language, security, appearance
- [Users page](docs/specs/users.md): list, create/edit form, user actions and protection rules
- [Roles and permissions page](docs/specs/roles.md): permission registry, system roles, permission matrix, role actions
- [Content languages](docs/specs/languages.md): the language catalogue, the site's languages and the default, address prefixes, `Route::localized()`, the language of service pages, reserved slugs, the Languages settings tab
- [Content](docs/specs/content.md): content types and their fields, the type registry, the per-type permissions, records and translations, paths and redirects, the body sanitizer and editor, the trash, the admin list and form, the public pages (routing, preview, hreflang, the switcher, cost per view)
- [Site settings page](docs/specs/site-settings.md): the registered sections (site, languages, content types, access, email, appearance, media), the key registry, per-section access, changed-only Save, and each section's fields
- [Media library](docs/specs/media.md): files and folders, upload, image optimization, crop/replace, picker, storage (public disk served by the web server, S3-compatible), optimizing and moving existing files, permissions
- [Admin menu](docs/specs/admin-menu.md): the sidebar registry (groups, items, lazy items, ordering, registration mistakes)
- [Admin extension points](docs/specs/admin-extensions.md): the shared registry base (verbs, keys, order, permission, mistakes, provider order), `Hata\Admin`, `HataAdminServiceProvider`, `hata:admin`, the top bar, the dashboard widgets and `make:dashboard-widget`, the targets, list columns, filters, row and bulk actions, the form cards (`FormExtension`), `AssertsListQueries` and `without()`, with Hata's own keys and orders
- [Package](docs/specs/package.md): installing Hata into a site (public repository, `hata:install`), updating, the published config, what a site accepts, the extension API for sites and modules (including adding a settings section), developing Hata with the demo
- [Maintenance page](docs/specs/maintenance.md): migrations, seeders and cache commands from the admin, the run journal, the log viewer, the reserved `maintenance.run` permission
- [Themes](docs/specs/themes.md): the themes folder, keys, the manifest, the theme in use and the guard, the template chains and the variables contract, per-record templates, error pages, assets (route, `themes:link`, Vite), theme settings, the Themes page, preview, `make:theme`, how a theme's code is laid out (markup-only views, the data Hata hands over ready, a block's look by position, named CSS components), `theme_vite()`, cost per request, theme independence, known limits
- [Theme guide](docs/theme-guide.md): the short step-by-step for turning a finished HTML template into a theme (for a site developer or a small model; the reference stays `docs/specs/themes.md`); keep it in step with the starter and the variables contract
- [Blocks](docs/specs/blocks.md): block types and their fields, the shipped Text, Contacts, Slider and Menu, placements and their rules, positions, `@hataBlocks` and the view chain, the variables contract, menus and links, cost per request, the Blocks menu entry, the Placement card, the Position column, the Positions page and reordering, permissions, making a block type, known limits

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== herd rules ===

# Laravel Herd

- The application is served by Laravel Herd at `https?://[kebab-case-project-dir].test`. Use the `get-absolute-url` tool to generate valid URLs. Never run commands to serve the site. It is always available.
- Use the `herd` CLI to manage services, PHP versions, and sites (e.g. `herd sites`, `herd services:start <service>`, `herd php:list`). Run `herd list` to discover all available commands.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
