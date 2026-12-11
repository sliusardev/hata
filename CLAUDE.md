# Project notes for Claude Code

Hata is a Composer package (`sliusardev/hata`, namespace `Hata\`): a content management framework (CMF) for Laravel, with an admin panel (users, roles, permissions, site settings, media library, maintenance, content types with public pages). A client site is a fresh Laravel app that requires it and runs `php artisan hata:install`. This repository is the package; the app to look at it in a browser is the demo at `/Users/vitalii/Herd/hata-demo` (https://hata.test), which requires this checkout through a Composer path repository (symlink), so an edit here shows there at once. Laravel Boost (its guidelines, MCP server, `AGENTS.md`) is installed in the demo, not here. Install, update and the extension API: [docs/specs/package.md](docs/specs/package.md).

## Stack (verified 2026-12-11)

| Package | Version |
|---|---|
| PHP | `^8.4` (local 8.5; CI 8.4 and 8.5) |
| laravel/framework | `^13.46` (locked 13.46) |
| livewire/livewire | `^4.4` (locked 4.4.12; SFC, no Volt) |
| livewire/flux | `~2.22.0` **free** (no `livewire/flux-pro`); pinned to the minor because Flux's CSS is compiled into `dist/` |
| livewire/blaze | 1.0 |
| spatie/laravel-permission | 8.6 (Hata supplies its config defaults; the site needs no `config/permission.php`) |
| laravel/fortify | 1.45 (auth backend, passkeys, 2FA; configured at runtime by Hata) |
| orchestra/testbench | 11.3.1 (dev: the test application; `testbench.yaml`, `workbench/`) |
| pestphp/pest | 5.4 |
| larastan/larastan | 3.16, level 7 (`composer types:check`) |
| laravel/pint | 1.32 |
| intervention/image | 4.4 (image driver for `Illuminate\Image`; imagick if loaded, else gd) |
| league/flysystem-aws-s3-v3 | 3.35 (S3 adapter for the optional cloud media disk; any S3-compatible service) |
| symfony/html-sanitizer | 8.2 (allowlist sanitizer for record bodies, `Hata\Support\Content\BodySanitizer`; PHP's `Dom\HTMLDocument` parser) |
| Tailwind | 4, built by vite-plus (`npm run build` → `dist/`, committed; sites never run npm) |
| @tiptap/core, @tiptap/pm, @tiptap/starter-kit | 3.35.2 (npm, the rich text editor; loaded with `import()` only on pages with an editor) |
| @codemirror/state, view, commands, language; @lezer/html, @lezer/highlight | 6.7.6, 6.44.3, 6.11.2, 6.13.1; 1.3.13, 1.2.5 (npm, the editor's HTML mode; its own chunk, loaded on the first switch to HTML) |

## Package structure

- **Layout:** `src/` (`Hata\`), `config/hata.php` (the one published config; `config/internal/` holds the language catalogue and the permission groups, never published), `database/{migrations,factories,seeders}` (`Hata\Database\…`), `resources/{views,lang,lang-framework,css,js,static}`, `routes/{web,admin,settings}.php`, `dist/` (built assets, committed), `stubs/` (installer stubs and `htaccess`), `tests/` (Pest on Testbench), `workbench/` (the test host's `App\Models\User`, its factory, seeders and `WorkbenchServiceProvider` with the host defaults).
- **Documentation site:** `website/` (Astro Starlight, published to https://sliusardev.github.io/hata/ by `.github/workflows/docs.yml`). Its reference pages are copied from `docs/specs`, `docs/decisions.md`, `docs/theme-guide.md` and `docs/installing.md` (the install guide; `README.md` is the GitHub showcase) at build time (`website/scripts/sync.mjs`), so documents are edited in `docs/`, never in `website/src/content/docs/reference`; see `docs/specs/package.md` → Developing Hata.
- **Service provider:** `Hata\HataServiceProvider` (auto-discovered) does what the app's `AppServiceProvider`, `bootstrap/app.php` and `routes/console.php` did: merges `hata.*` (`HataConfig`), applies `SiteSettings`, registers routes, the `Route::localized()` macro, middleware (`SetLocale` and `UseThemeForLivewire` on `web`, `RedirectToLanguagePrefix` and then `LookUpContent` before `StartSession`), views, translations, Livewire and Blade namespaces, Flux overrides, migrations, commands, the schedule, the morph map, the admin menu and the asset directives. It registers `Hata\Providers\ContentServiceProvider` and `FortifyServiceProvider`.
- **Livewire SFC pages:** `resources/views/livewire/**/name.blade.php`, namespace `hata::` (`Livewire::addNamespace('hata', …)`), e.g. `hata::admin.users.index`. File names are plain ASCII, without Livewire's ⚡ prefix (Livewire finds both): macOS's `unzip` cannot extract UTF-8 names from the release archive, and Composer's fallback needs `php-zip`, which some hosts lack (`PackageFilesTest` guards it). Every full page declares its layout: `#[Layout('hata::layouts.app')]` (crop: `hata::layouts.focus`).
- **Full-page routes:** `Route::livewire('settings/profile', 'hata::settings.profile')->name(...)`. Layout `hata::layouts.app` → `resources/views/layouts/app/sidebar.blade.php`; every layout is also the component `<x-hata::layouts.…>` (`HataServiceProvider::LAYOUTS`).
- **Views and components:** views are `hata::…` (`hata::welcome`, `hata::site.entry`, `hata::partials.head`); anonymous components `<x-hata::confirm-modal>`, `<x-hata::admin.row-actions>`, `<x-hata::admin.page-header>`, `<x-hata::admin.table>` and the rest under `resources/views/components`. A site overrides a Blade view, component or layout in `resources/views/vendor/hata/…`; Livewire SFC pages cannot be overridden that way.
- **Page titles:** set with the `#[Title('...')]` attribute, which takes a literal string, so it can't be translated. Translated titles go through `render()`/`->title(__('...'))`; see the decisions (`docs/decisions.md`).
- **Auth views:** `resources/views/auth/*.blade.php` (`hata::auth.login` and so on; plain Blade, rendered by Fortify via `Hata\Providers\FortifyServiceProvider::configureViews`).
- **Settings:** `routes/settings.php` (profile, language, appearance, security), sub-navigation in `<x-hata::settings.layout>` (`resources/views/components/settings/layout.blade.php`).
- **Toasts:** `Flux::toast(...)` with `<flux:toast.group>` persisted in the sidebar layout.
- **Existing Actions:** `src/Actions/Fortify/*` (Fortify contracts, method names set by Fortify). `src/Concerns/*ValidationRules.php` are validation-rule traits.
- **The user model is the site's:** Hata resolves it with `Hata::userModel()` (from `auth.providers.users.model`) and never names `App\Models\User`; the model implements `Hata\Contracts\HataUser` and uses `Hata\Models\Concerns\IsHataUser` (written by `hata:install`); see `docs/specs/users.md`.
- **Host defaults:** `Date::use(CarbonImmutable::class)`, `DB::prohibitDestructiveCommands()` and `Password::defaults()` are the host's (its `AppServiceProvider`, written by `hata:install` from `stubs/app-service-provider-defaults.stub`), never Hata's; the suite runs without them (decision 71).
- **Assets:** `npm run build` writes `dist/` (`base: /vendor/hata/`, manifest `dist/.vite/manifest.json`); a site gets them in `public/vendor/hata` through the `hata-assets` publish in its `post-autoload-dump` (every `composer install`, update and dump-autoload; also under `laravel-assets` on `composer update`). Views print them with `@hataAssets`/`@hataFonts` (`Hata\Support\Assets\HataAssets`, its own `HataVite`); a module adds its own with `Hata\Support\Admin\AdminAssets::add()`. Commit `dist/` with every change to `resources/css` or `resources/js`; CI fails when it is stale.
- **Media batches:** `Hata\Actions\Media\MediaBatchEngine` (run state, lock, heartbeat, budgets, pause/resume/stop) is the base of `OptimizeExistingMedia` and `MoveMediaToDisk`; each has its queue job (`Hata\Jobs\MediaBatchJob` base), command (`Hata\Console\Commands\MediaBatchCommand` base: `hata:media-optimize`, `hata:media-move-disk {public|s3}`) and page (`Hata\Livewire\Admin\MediaBatchPage` base: `/admin/media/optimize`, `/admin/media/move`).
- **Scheduler:** `hata:media-prune-deleted`, `hata:content-prune-trash` and `hata:resources-prune-trash` run `daily()` (registered by `HataServiceProvider` on the host's `Schedule`); the first deletes the objects in `media_pending_deletions` when due: replaced objects on S3 and on the `public` disk, and their originals on `local`. Batches, the library page and a resource's list (its own trash, hourly) prune too, so no cron is required.
- **Media disks:** `config/hata.php` → `hata.media.disk` is `public` (rasters, static after `storage:link`) or `s3`; `local` stays private for originals, SVG and documents. `HATA_MEDIA_DISK=local` in `.env` is the private mode (everything through the app, no link, no move offered); saving the Media section stores `public` and ends it (decision 52, kept by decision 75). `Hata\Support\Media\MediaDisks` holds placement, `DirectServing` the link/probe state; see decision 52.
- **Cache locks:** media rebuilds, moves and batches use cache locks, so web, queue and CLI need one shared cache store (database, redis or file on one server), never `array`.
- **Migrations:** Hata's own load from `database/migrations` (`loadMigrationsFrom`); Laravel's users, cache and jobs tables are the host's. From the first release on, a shipped migration is never edited: a change is a new migration (decision 71).
- **Tests:** Pest on Orchestra Testbench (`Tests\TestCase`, `testbench.yaml`, `workbench/`), SQLite `:memory:` by default (phpunit.xml). Suites `Unit`, `Feature`, `AdminPath` (a custom admin path set before the routes load), `SeoRoutesOff` (sitemap and robots switched off before the routes load) and `Install` (no `RefreshDatabase`; the installer against host fixtures in `tests/fixtures/host`). `Tests\TestCase::call()` resets the scoped instances before every request, as separate requests would. `composer test` = pint --test + phpstan + pest. Run one database's suite at a time (SQLite, MySQL, PostgreSQL), and don't use `pest --parallel` (it crashes in Pest's Paratest wrapper). CI (`.github/workflows/tests.yml`): Pint and PHPStan, the `dist/` freshness check, and the suite on PHP 8.4/8.5 × SQLite/MySQL/PostgreSQL.
- **Translations** live in `resources/lang/en` and `resources/lang/uk` as `hata::` (PHP files; see Conventions).
- **Public site:** the home page (`HomeController`: the chosen page, the plain `hata::site.home-plain` where it is not public, or the Hata introduction `hata::site.home` while none is chosen, decision 79) and the records of the public sources at their addresses (`Hata\Support\PublicSite\*`: `PublicSources` behind `Hata::publicSources()`, the `PublicSource` contract with content's `ContentSource` and the resources' `ResourceSource`, `PublicLookup`/`PublicMatch`/`PublicRecord`, `PublicPage` and the hooks `PublicViewData`/`PublicMetaHooks`, the shared `Slugs`, `PathPrefix`, `SaveLock`, `PreviewNote`; decision 100), both inside `Route::localized()`, the content route a `fallback()` so a site's own routes win. Records are plain Blade (`ContentController`, `hata::layouts.site`, `hata::site.entry`, `site.list`, `site.term`, `site.resource`, `site.resource-list`, `partials/site/language-switcher.blade.php`), never Livewire, styled by their own small Vite entry `resources/css/site.css` (not the admin's `app.css`); see decision 59. With a theme in use, its views draw them first and the built-in views are the chains' last step (`ThemeViews`, decision 85). The head is printed by `@hataHead` from the scoped `Hata\Support\Seo\PageMeta`; `/sitemap.xml` and `/robots.txt` are `SitemapController` and `RobotsController` (decisions 76–78).
- **Content:** the registry `Hata\Support\Content\ContentTypes` (`Hata\Content\ContentType` classes with fields from `Hata\Forms\Components\*`: the kit's `PagesType`, `PostsType`, `CategoriesType`, `TagsType` in `src/Content/Types`, a site's in its `app/Hata/ContentTypes`; listed in `config/hata.php` → `content.types` and registered by `ContentServiceProvider`; a new one is written into the site by `php artisan hata:content-type`), the models `Entry`/`EntryGroup`/`EntryRedirect`, paths and slugs in `EntryPaths`, bodies through `BodySanitizer` (save; the per-field buttons and the tags each allows are `EditorButtons`, attributes checked by `EmbedAttributeSanitizer`, `FixedValueAttributeSanitizer`, `MediaIdAttributeSanitizer` and `TextAlignAttributeSanitizer`) and `BodyRenderer` (render; YouTube and Vimeo links and players are `VideoLink`), save and trash actions in `Hata\Actions\Content`, the admin pages `hata::admin.content.*` (their logic in the classes `Hata\Livewire\Admin\EntryListPage`, `EntryFormPage` and `EntryEditPage`, the pages hold the markup), and the public side `LookUpContent`/`ContentRouter` (which asks the public sources, content's own being `ContentSource`)/`ContentController`, with `Hata\Support\PublicSite\PublicLookup` and `PublicMatch`. Spec: `docs/specs/content.md`.
- **Admin menu:** `Hata\Support\Admin\AdminMenu` (groups and items, Hata's own sections register through it); spec `docs/specs/admin-menu.md`.
- **Admin extension points:** the registries `AdminMenu`, `AdminTopbar`, `DashboardWidgets` and `SettingsSections` extend `Hata\Support\Admin\Registry\Registry` (`add`, `remove`, `modify`, `has`, `find`; entries implement `Entry` and use `HasChanges`), are reached through the one entry point `Hata\Hata` (`Hata::menu()`/`topbar()`/`dashboard()`/`settings()`/`pages()`/`resources()`/`assets()`; decision 91; for the public site `Hata::publicSources()` and the targeted `publicViewData()`/`publicMeta()`, decision 100), and Hata registers its own in an application `booting` callback. Targeted registries (`Hata\Support\Admin\Registry\TargetedRegistry`, `TargetScope`) hold the lists' columns, filters, row actions and bulk actions (`src/Support/Admin/Lists`) and the forms' cards (`src/Support/Admin/Forms`, `FormExtension`), reached through `Hata::columns()`/`filters()`/`rowActions()`/`bulkActions()`/`formCards()` with a target (`users`, `profile`, `register`, `content.*`, `content.@records`, `content.@taxonomies`, `content.@blocks`, `content.<type key>`, `resources.*`, `resources.<key>`); information cards (`FormCard::info()`, a view with `$record` and `$context`, no values) and the form area `top` (above the fields) on every card target (decision 92); the list pages use `Hata\Livewire\Admin\Concerns\HasListExtensions`, the forms `HasFormExtensions`, a list's tests `Hata\Testing\AssertsListQueries`, and a content type switches form parts off with `without()`. The site's `app/Providers/HataProvider.php` (`App\Providers\HataProvider`) is written by `hata:install` from `stubs/hata-provider.stub`; `hata:admin` lists what is registered (the public sources and hooks too); dashboard widgets extend `Hata\Widgets\Widget` (`Hata\Widgets\DashboardWidget` entries; `hata:dashboard-widget` writes `app/Hata/Widgets` and `resources/views/hata/widgets`). Every admin page's central area is `<x-hata::admin.content>` (`Hata\Support\Admin\ContentWidth`: a resource's, content type's or page's `maxContentWidth()`/`contentAlignment()`, else `hata.panel.max_content_width`/`content_alignment`, else the page's own width; the header's toggle switches left/center/full in `localStorage`, decision 93). Spec `docs/specs/admin-extensions.md`.
- **Forms and fields:** the field kinds `Hata\Forms\Components\*` (`Field` base: `TextInput`, `Textarea`, `Select`, `Toggle`, `DatePicker`, `ColorPicker`, `RichEditor`, `MediaFile`, `Gallery`, `Link`, `MenuItems`, `Repeater`, `Placeholder`, the layout `Section`, the internal `Relationships\{BelongsToSelect,HasManyRepeater}`), used by resources (`ResourceForm`), Hata pages' forms (`Page::form()`), content and block types (`ContentType::fields()`, `EntryInput`) and theme settings (`ThemeRepository`, `ThemeSettings`); `Select::searchable()` is the dropdown's search, automatic above `Select::SEARCH_THRESHOLD` (7) options (`Concerns\HasSearchableOptions`, the wrapper `<x-hata::admin.searchable-select>` around a `flux:select`, the Alpine `searchableSelect`), and `Select::searchableInList()` the search index (decision 98); the input views in `resources/views/partials/admin/content/fields` and `partials/admin/resources/fields`; tests in `tests/Feature/Forms`. Spec `docs/specs/forms.md`.
- **Forms core:** `Hata\Forms\Form` (components, `FormPlace` `Hata\Forms\FormPlace`, the columns and cards, `rules()` keyed `data.<name>`, labels through `labelsUsing()`, `stateFor()`/`dehydrate()`/`validateState()`, `mediaIds()`/`editorImageIds()`, `recordMediaUsages()`, bound to a Livewire component by `livewire()` for `fill()`, `getState()` and `toHtml()`) and its Livewire side `Hata\Forms\Concerns\InteractsWithForm` (`data`, `$this->form` through `__get`, defaults after mount, media lookup, `record-saved` after a passed `getState()`, editor images, repeater rows, `saveAndGo()`, `localUrl()`); which methods apply where is one rule, `Field::problemIn(FormPlace)` (refused at registration, in a theme's manifest or when a page's form is built; decision 97), with `default()`, `placeholder()` (`Concerns\HasPlaceholder`), `disabled()` and `helperText()` drawn below every kind; `ResourceForm extends Form` (refuses `validateState()`), `ResourceFormPage` and `Hata\Pages\Page` use the concern; the shared partials `resources/views/partials/admin/forms/{form,fields,save-bar,leave-modal}.blade.php`, the Alpine `adminForm` (`resources/js/record-form.js`), texts `hata::forms.*`. Specs `docs/specs/forms.md`, `docs/specs/resources.md`.
- **Resources:** a site's own Eloquent models in the admin (decision 89): `Hata\Resources\Resource` (form, table, filters, menu, permissions `<key>.view|create|edit|delete`, `modelLabel()`/`pluralModelLabel()`, `navigationIcon()`/`navigationGroup()`/`navigationSort()`/`navigationParentItem()`, `getEloquentQuery()`, `getRecordTitle()`, `readOnly()`, `getPages()` to replace a page, `scopeFor()`, hooks), the registry `Hata\Resources\Resources` built by `Hata\Providers\ResourcesServiceProvider` from `config/hata.php` → `resources` (a module: `Hata::resources()->register()` in `boot()`), the fields `Hata\Forms\Components\*` (with `Select::relationship()` and `Repeater::relationship()`, which become the internal `Relationships\{BelongsToSelect,HasManyRepeater}`, and `Section`), `ResourceForm`, the list parts `Hata\Tables\Columns\{TextColumn,IconColumn,ImageColumn,ViewColumn}` and `Hata\Tables\Filters\{SelectFilter,TernaryFilter,DateFilter}` compiled into the list registries under `resources.<key>`, the model traits `Hata\Resources\Concerns\{Searchable,UsesMediaAsResource,Translatable,Publishable}` and Laravel's `SoftDeletes` (`$table->searchable()` adds `search_index`, `translatable()` `locale`/`translation_group`, `publishable()` `status`/`published_at`; `Hata\Resources\Translations::fill()` backfills an existing table; decision 99), the actions `Hata\Actions\Resources\{SaveRecord,DeleteRecord,LinkTranslation,UnlinkTranslation,SetRecordStatus,PublishRecord,UnpublishRecord,RestoreRecord,ForceDeleteRecord,EmptyRecordTrash,PruneRecordTrash}` (`NewTranslation`, `TranslationState`; the translation chips and card are the partials `partials/admin/translations/{chips,rows}` over `Hata\Support\Admin\Translations\TranslationSlot`, shared with content), the pages `hata::admin.resources.index|create|edit` (logic in `Hata\Livewire\Admin\ResourceListPage`/`ResourceFormPage`; routes `admin.resources.*`, a replaced page `admin.resources.pages.<key>.<page>` guarded by `AuthorizeResourcePage`), the menu group `data` (700), the commands `hata:resource` (`Hata\Support\Resources\ResourceGenerator`, into `app/Hata/Resources`), `hata:resources-reindex-search`, `hata:resources-paths` and `hata:resources-prune-trash`; public pages (decision 100): `publicAddress()` (`Hata\Resources\PublicAddress`: `base()`, `under()`, `nestedIn()`, `fields()`), the model trait `HasPublicAddress` with `$table->sluggable()` (`slug`, `path`), the paths, moves and redirects in `Hata\Support\Resources\ResourcePaths` (old paths in Hata's `resource_redirects`, the event `Hata\Events\ResourcePathsMoved`), the source `ResourceSource`, the page `ResourcePage` (`hata::site.resource`, `site.resource-list`), the theme helper `resource_records()` (`PublicResourceRecords`), the Address card; the site's labels in `lang/<locale>/hata_resources.php`. Fixtures in `tests/fixtures/Resources` (tables in `workbench/database/migrations`), tests in `tests/Feature/Resources` (the sources in `tests/Feature/PublicSite`). Spec `docs/specs/resources.md`.
- **Hata pages:** admin pages that are not a model's form (decision 90): `Hata\Pages\Page` (a full-page Livewire component declared like a resource: `key()`, `title()`, `navigationIcon()`, `navigationGroup()`, `navigationSort()`, `navigationParentItem()`, `permission()` = `<key>.view`, and for a table `$model`, `table()`, `filters()`, `getEloquentQuery()`, `defaultSort()`, `perPage()`; for a form `form()` with `$this->form->fill()`/`getState()`/`recordMediaUsages()` over `data` and the page's own public `save()`, drawn by `{{ $this->form }}`, decision 96; `GuardsPage` authorizes every request), the registry `Hata\Pages\Pages` (`PageEntry`; `config/hata.php` → `pages` or `Hata::pages()->add()`; refuses at once), the route `admin.pages.<key>` at `<admin path>/<key>`, the default view `hata::partials.admin.page`, the shared `<x-hata::admin.page-header>` and `<x-hata::admin.table>` (`partials/admin/lists/records`, also the resource list's) with `Hata\Livewire\Admin\Concerns\WithRecordTable` (sort in the address, a key tie-breaker skipped on grouped, distinct, union and keyless selects), the command `hata:page` (into `app/Hata/Pages`), the site's labels in `lang/<locale>/hata_pages.php`. Fixtures `tests/fixtures/Pages/{ReportsPage,CompanyPage,OwnViewFormPage}.php`, tests in `tests/Feature/Pages`. Spec `docs/specs/hata-pages.md`.
- **Themes:** `Hata\Themes` (records beside a page's own through `Hata\Support\Content\PublicRecords` and the helpers `records()`/`content_type()`/`list_url()`/`home_url()`, a resource's through `resource_records()`; the chains `theme::resources.<key>.show|list` and the per-record templates chosen in code, `ContentType::template()` and `Resource::template()`; `ThemeRepository` reads the manifests of `config('hata.themes.path')`, `Themes` decides the theme in use per request behind the guard, `ThemeViews` the chains and the render fallback, `ThemeSettings` the per-theme settings row, `ThemeErrorPages` the public error pages, `ThemePreview`, `ThemeAssetPaths`, `ActiveTheme`, the base class `Theme`, the helpers `theme()`/`theme_asset()` in `src/Themes/helpers.php`); the asset route `theme.asset` (`ThemeAssetController`, no `web` group), the commands `hata:theme` (from `stubs/theme/**`) and `hata:themes-link`, the admin pages `hata::admin.themes.index`/`settings` (`ThemesPage`, `ThemeSettingsPage`, permission `themes.manage`), fixtures in `tests/fixtures/themes`, tests in `tests/Feature/Themes`. Spec `docs/specs/themes.md`.
- **Blocks:** block types are content types that are never routed (`Hata\Content\BlockType`, `ContentType::routable()`, `ContentTypes::routable()`/`blocks()`; the shipped `TextBlock`, `ContactsBlock`, `SliderBlock`, `MenuBlock` in `src/Content/Types/Blocks`, listed in `config/hata.php` → `content.types`; `hata:content-type --block`), with the fields `Repeater`, `MenuItems` and `Link` (`src/Forms/Components`); the table `block_placements` (`Hata\Models\BlockPlacement`, one row per block group; the actions `Hata\Actions\Blocks\SaveBlockPlacement` and `ReorderBlockPlacements`); the public side in `Hata\Blocks` (`Blocks` draws a position, `BlockContext` the page's context for the rules, `BlockFields` the values ready to print, `BlockView` the guarded render, `MenuResolver`/`MenuLink` the links, `BlockPositions` the theme's position labels), printed by a theme's `positions` with `@hataBlocks('key')`, `blocks()` or `blocks_in()` through `theme::blocks.<type>` → `hata::blocks.<type>` (`resources/views/blocks`); the admin's Blocks menu entry (one item, no submenu) and the Blocks page with two tabs, All blocks `hata::admin.blocks.index` (`BlockListPage`, sharing `Concerns\ListsEntries` and the `partials/admin/content/list-*` partials with the content list; a block type's `content/{type}` redirects there, `ContentType::adminListUrl()`) and Positions `hata::admin.blocks.positions` (`BlockPositionsPage`), the Placement card (`HasBlockPlacement`) and the Type and Position columns; tests in `tests/Feature/Blocks` and `tests/Feature/Admin/Blocks`. Spec `docs/specs/blocks.md`.
- **Installer:** `php artisan hata:install` (`InstallCommand`, the host-file edits in `Hata\Support\Install\HostFiles`); see `docs/specs/package.md`.
- A local MySQL and PostgreSQL 18 are available via Herd (`mysql`, `psql`; user `root`, database `hata_testing`) for running the suite against them.

## Flux free vs Pro

Flux 2.22 free ships `table` (with `sortable` columns, `paginate`), `pagination`, `toast`, `modal`, `select` (native), `checkbox`, `badge`, `callout`, `dropdown`. Because `flux:table` is in the free package, we use it instead of a custom table component. Pro-only components (e.g. `flux:select variant="listbox"`, date pickers, `flux:autocomplete`) must not be used.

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
88. A language's address prefix is chosen from known variants, and the default language may carry its own
89. Resources are a site's own models in Hata's admin, on Hata's fields and registries, with no Filament dependency
90. Hata pages mirror the Resource API and share its header and table
91. Everything a site sees is named under "hata"
92. Information cards and the `Info` field
93. The admin config section is the panel; content width and alignment
94. The site-facing API uses Filament's names
95. The editor's tools are per-field buttons with Filament's names, enforced by the server's sanitizer
96. Hata pages may declare a form, on one form core shared with resources
97. Field methods refuse where they do not apply; default(), placeholder(), disabled()
98. `Select::searchable()` is the dropdown search, automatic above seven options; the search index is `searchableInList()`
99. Resource translations are a row per language in a group held on the model's own table
100. Resources have public pages declared in code, at stored nested paths, through public sources a module can extend

## Conventions

- **Translations:** PHP files only in `resources/lang/{en,uk}`, loaded as the `hata::` namespace (`__('hata::users.title')`; a site overrides a line in `lang/vendor/hata/`). Laravel's own groups (`validation`, `passwords`, `pagination`, `auth.failed|password|throttle`) are global and live in `resources/lang-framework`. A content type's labels come from `translationPrefix()` (`''` for a site's type, `hata::` for the kit's, read through `translationGroup()`) and a permission group's from the prefix it was registered with (`PermissionRegistry::register($group, $actions, 'shop::permissions')`). A site's own lines for Hata live in its `lang/<locale>/hata_content.php`, `hata_resources.php`, `hata_pages.php` and `hata_permissions.php` (never a plain `content.php` or `pages.php`: `__('Pages')` would return that group file as an array; Hata prints labels through `VendorTranslations::label()`, which falls back to the text; decision 91). Keys are snake_case and nested by page/block. Every new key goes into both languages in the same change. `tests/Feature/Localization/TranslationParityTest.php` checks file/key parity, empty values and placeholders (also for `resources/lang-framework`, against Laravel's own English), that every `__('hata::group.key')` used in `src/` and `resources/views/` exists, that none is used without `hata::`, and that every vendor-map target exists.
- **Languages:** interface languages are `config('hata.panel.interface_locales')`; the `SetLocale` middleware (web group) applies, for a signed-in user, `users.locale` else the site's default, and for a guest the last visited site language else the site's default (`ContentLocales::interfaceDefault()`, not `config('app.locale')`). Content languages are `Hata\Support\Localization\ContentLocales`; public routes go inside `Route::localized()` and build their addresses with `ContentLocales::route()`, which gives them the language's prefix (which may differ from its code: `uk` at `/ua/…`, `ContentLocales::prefix()`; the default language's only while `content_prefix_default` is on); the redirects to the right prefix are `RedirectToLanguagePrefix`'s, before the session.
- **Permissions:** declared in Hata's internal `config/internal/permissions.php` (`hata.permissions.groups`, not published), so a site or module adds its own groups only through `PermissionRegistry::register()`, never through config. Run `php artisan hata:permissions-sync` (`--prune` deletes stale ones). Labels are `permissions.groups.*`/`permissions.items.*` in the registering owner's translations (`hata::permissions` for Hata's own and the kit types, the site's `hata_permissions` by default (its content types, resources and pages), `shop::permissions` via the third argument of `register()`; `groupLabel()`/`permissionLabel()` fall back to the site's `hata_permissions.*`); a test checks that every permission has a translation. Code checks permissions (`can('users.edit')`), never role names; the only exception is super-admin in `Gate::before`.
- **Admin routes:** `routes/admin.php`, prefix `config('hata.panel.path')` (`HATA_PANEL_PATH`, default `admin`; one segment, validated by `Hata\Support\Admin\AdminPath` while the routes register; `/admin` in the specs and decisions means this path), names `admin.*`, middleware `auth, verified, can:admin.access`.
- **Tests:** `seedRolesAndPermissions()` (tests/Pest.php), and the factory states `User::factory()->withRole('editor')` and `->withPermissions([...])` (the workbench's `App\Models\User`, which plays the site's model). `Tests\TestCase` pins the content types to pages (decision 68).
- **Host code:** Hata never names the site's classes (`App\Models\User`, `App\…`); it reads them from config (`Hata::userModel()`) or receives them through its registries. A host file is changed only by `hata:install` or `hata:content-type`, by its skeleton shape, and is left untouched with printed by-hand lines when it does not match.


## Specs

Short specs for each section of the site. Read the relevant one before changing that section. **Every change to a section's routes, permissions, forms, actions or rules updates its spec in the same commit; every new section (pages, posts, themes, …) gets a new spec here.**

- [User settings](docs/specs/user-settings.md): profile, language, security, appearance
- [Users page](docs/specs/users.md): list, create/edit form, user actions and protection rules
- [Roles and permissions page](docs/specs/roles.md): permission registry, system roles, permission matrix, role actions
- [Content languages](docs/specs/languages.md): the language catalogue, the site's languages and the default, address prefixes (a language's variants, the default language's prefix switch, the redirects), `Route::localized()`, the language of service pages, reserved slugs, the Languages settings tab
- [Content](docs/specs/content.md): content types and their fields, the type registry, the per-type permissions, records and translations, paths and redirects, the body sanitizer and editor, the trash, the admin list and form, the public pages (routing, preview, hreflang, the switcher, cost per view)
- [Site settings page](docs/specs/site-settings.md): the registered sections (site, languages, content types, access, email, appearance, media), the key registry, per-section access, changed-only Save, and each section's fields
- [Media library](docs/specs/media.md): files and folders, upload, image optimization, crop/replace, picker, storage (public disk served by the web server, S3-compatible), optimizing and moving existing files, permissions
- [Admin menu](docs/specs/admin-menu.md): the sidebar registry (groups, items, lazy items, ordering, registration mistakes)
- [Admin extension points](docs/specs/admin-extensions.md): the shared registry base (verbs, keys, order, permission, mistakes, provider order), `Hata::`, `HataProvider`, `hata:admin`, the top bar, the dashboard widgets and `hata:dashboard-widget`, the targets (`resources.*` and `resources.<key>` too), list columns, filters, row and bulk actions, the form cards (`FormExtension`), information cards and the area `top`, `AssertsListQueries` and `without()`, with Hata's own keys and orders
- [Package](docs/specs/package.md): installing Hata into a site (public repository, `hata:install`), updating (with "Renamed in 0.9.0"), the published config, the environment variables, every command, what a site accepts, the extension API for sites and modules (resources, Hata pages, info cards, the site's `app/Hata` folders and `hata_*.php` lang files, adding a settings section), developing Hata with the demo
- [Maintenance page](docs/specs/maintenance.md): migrations, seeders and cache commands from the admin, the run journal, the log viewer, the reserved `maintenance.run` permission
- [Themes](docs/specs/themes.md): the themes folder, keys, the manifest, the theme in use and the guard, the template chains and the variables contract, per-record templates, error pages, assets (route, `hata:themes-link`, Vite), theme settings, the Themes page, preview, `hata:theme`, how a theme's code is laid out (markup-only views, the data Hata hands over ready, a block's look by position, named CSS components), `theme_vite()`, cost per request, theme independence, known limits
- [Theme guide](docs/theme-guide.md): the short step-by-step for turning a finished HTML template into a theme (for a site developer or a small model; the reference stays `docs/specs/themes.md`); keep it in step with the starter and the variables contract
- [Resources](docs/specs/resources.md): a site's own models in the admin: the `Resource` class, registering and its refusals, labels (`hata_resources.php`), fields (`Select::relationship()`, `Repeater::relationship()` rows and lists, `Section`, `aside()`, `rules()`, `unique()`, `Placeholder`), the list (columns, filters, search, Hata's own actions, cost), the form (layout, `SaveRecord`, `DeleteRecord`, read-only, media), permissions, menu and routes (replaced pages), read-only resources, data that is not in the database, `hata:resource`, the search index, translations, publishing and trash (`Translatable`, `Publishable`, `SoftDeletes`), extending a resource, cost per request, known limits
- [Forms and fields](docs/specs/forms.md): what a form is and where fields are used (resources, content and block types, theme settings), the common field API, every field kind (`TextInput`, `Textarea`, `Select` and `Select::relationship()`, `Toggle`, `DatePicker`, `ColorPicker`, `RichEditor` and its buttons, `MediaFile`, `Gallery`, `Link`, `MenuItems`, `Repeater` and `Repeater::relationship()`, `Placeholder`), layout (`Section`, `aside()`), validation, a field kind of one's own, the Filament fields not yet in Hata, cost per request
- [Hata pages](docs/specs/hata-pages.md): admin pages that are not a model's form: the `Page` class mirroring `Resource`, registering and its refusals, route, menu and permission, a page with a view of its own (`<x-hata::admin.page-header>`, `<x-hata::admin.table>`, `tableRecords()`), the page table (sort, filters, tie-breaker, limits), `hata:page`, cost per request
- [Blocks](docs/specs/blocks.md): block types and their fields, the shipped Text, Contacts, Slider and Menu, placements and their rules, positions, `@hataBlocks` and the view chain, the variables contract, menus and links, cost per request, the Blocks menu entry, the Placement card, the Position column, the Positions page and reordering, permissions, making a block type, known limits
