# Project notes for Claude Code

Hata is a Composer package (`sliusardev/hata`, namespace `Hata\`): a content management framework for Laravel with an admin panel (users, roles, site settings, media, maintenance, content types, resources, pages, themes, blocks). A site is a fresh Laravel app that requires it and runs `php artisan hata:install`. The demo at `/Users/vitalii/Herd/hata-demo` (https://hata.test) requires this checkout through a Composer path repository (symlink), so an edit here shows there at once; Laravel Boost is installed in the demo, not here. Install, update, commands and the extension API: [docs/specs/package.md](docs/specs/package.md).

This file is a map. The detail lives in the specs and decisions below: read the spec of the section you change before changing it.

## Stack (verified 2026-12-29)

PHP `^8.4` (local 8.4; CI 8.5), Laravel `^13.48`, Livewire `^4.4.14` (SFC, no Volt), Flux `~2.22.0` **free only** (pinned to the minor: its CSS is compiled into `dist/`), Blaze 1.0, spatie/laravel-permission 8.6, Fortify 1.45, Testbench 11.5, Pest 5.5, Larastan 3.16 level 7, Pint 1.33, intervention/image 4.4, flysystem-aws-s3-v3 3.35, symfony/html-sanitizer 8.2.2, openspout 5.20, Tailwind 4 built by vite-plus, Tiptap 3.35 and CodeMirror 6 (npm, lazy-loaded chunks). Exact versions: `composer.json`, `package.json`.

**Flux free:** `table` (sortable, paginate), `pagination`, `modal`, native `select`, `checkbox`, `badge`, `callout`, `dropdown`. Never a Pro component (`select variant="listbox"`, date pickers, `autocomplete`).

## Where things are

- `src/` (`Hata\`), `config/hata.php` (the one published config; `config/internal/` never published), `database/{migrations,factories,seeders}`, `resources/{views,lang,lang-framework,css,js,static}`, `routes/{web,admin,settings}.php`, `stubs/`, `tests/`, `workbench/` (the test host's `App\Models\User` and host defaults), `website/` (Astro docs site; its reference pages are copied from `docs/` at build, so edit `docs/`, never `website/src/content/docs/reference`).
- `Hata\HataServiceProvider` (auto-discovered) does what a site's providers, `bootstrap/app.php` and `routes/console.php` would: config, routes, middleware, views, translations, Livewire/Blade namespaces, commands, the schedule, the morph map, the admin menu, assets.
- Livewire SFC pages are `resources/views/livewire/**/name.blade.php` as `hata::…`, plain ASCII names (no ⚡ prefix, decision 74); every full page declares `#[Layout('hata::layouts.app')]`. Logic-heavy pages keep their class in `src/Livewire/Admin`. Blade views and components are `hata::…` / `<x-hata::…>`; a site overrides them in `resources/views/vendor/hata/…` (not SFC pages).
- Panels (decision 107, spec panels): `Hata\Panels\PanelProvider` classes in `config('hata.panels')`, the admin (`AdminPanelProvider`) first; resource/page definitions are global, each panel lists where they appear and owns its menu, topbar, dashboard and assets; `Hata::panel($id)`, `Hata::currentPanel()`; panel addresses only through `Panel::route()`, records through `recordQuery()`. A package joins a panel as a `Hata\Panels\Plugin` (decision 127; test package `workbench/packages/reviews`).
- One entry point for extensions: `Hata\Hata` (`menu()`, `topbar()`, `dashboard()`, `widgets()`, `pages()`, `resources()`, `assets()`, `publicSources()`, `features()`, `trackers()`, `globalFields()`, the targeted `columns()`/`filters()`/`recordActions()`/`bulkActions()`/`formCards()`), all on `Hata\Support\Admin\Registry\Registry`; spec admin-extensions.
- Forms: one core `Hata\Forms\Form` + `InteractsWithForm`, fields in `src/Forms/Components`, applicability by `Field::problemIn(FormPlace)`; used by resources, pages, content/block types and theme settings; spec forms.
- Tables: `Hata\Tables` (`TableView`, columns, filters, actions) shared by resource lists and pages; specs resources, hata-pages.
- Public site: plain Blade, never Livewire, `Route::localized()`, the wildcard `ContentRouter` over public sources, its own CSS entry `resources/css/site.css`; themes draw first, built-in views last; specs content, themes, blocks.
- Public forms (decision 125): `Hata\Inbox` over the tables `inbox_*` (`Hata\Forms` is the admin's form core), `POST /f/{code}`, `hata_form_url()`, channels in `src/Channels` (`Hata::channels()`, `hata:channel`), which any record may be told through; messages declared in code (`Hata\Outbox`, `Hata::outbox()`) send through them; specs inbox, channels, outbox.
- Online payments (decision 144): `Hata\Payments`, `Hata::payments()` (services, `hata:payment-provider`), `Cashier` the only writer, a `Payable` record, `/pay/{token}`, `hata_payment_url()`; spec payments.
- Assets: `npm run build` writes `dist/` (committed; CI fails when stale); a site gets them through the `hata-assets` publish. After a build, republish in the demo: `php artisan vendor:publish --tag=hata-assets --force`.
- Migrations load from `database/migrations`; a shipped migration is never edited, a change is a new migration (decision 71). Laravel's users, cache and jobs tables are the host's.
- Media locks need one shared cache store (never `array`) across web, queue and CLI.
- A local MySQL and PostgreSQL 18 run via Herd (user `root`, database `hata_testing`).

## Tests

Pest on Testbench (`Tests\TestCase`, `testbench.yaml`, `workbench/`), SQLite `:memory:` by default. Suites `Unit`, `Feature`, `AdminPath`, `Panels` (a second workbench panel), `SeoRoutesOff`, `Install` (no `RefreshDatabase`), and `Browser` outside the default run: drag and keyboard in Chromium through Pest's browser plugin (`vendor/bin/pest --testsuite=Browser`; once `npm ci && npx playwright install chromium`; it runs the committed `dist/`, so build first; Playwright held at `~1.63`, spec package → "The browser suite"). `composer test` = pint --test + phpstan + pest. The suite migrates once per process (each test a rolled-back transaction) and each process has its own storage and public folders (`<system temp>/hata-tests-<pid>`), so the SQLite, MySQL and PostgreSQL suites may run at the same time; a test's own temp folders go under `storage_path()` or carry a random part. Don't use `pest --parallel`. Helpers: `seedRolesAndPermissions()` (batched over empty tables, held equal to the seeder by a test), `User::factory()->withRole('editor')` / `->withPermissions([...])`; `TestCase` pins content types to pages (decision 68) and `call()` resets scoped instances per request. CI (light, no database container, no browser download): Pint, PHPStan, `dist/` freshness, the suite on PHP 8.5 / SQLite. Before a release the MySQL and PostgreSQL suites (in parallel with SQLite) and the browser suite run locally on PHP 8.4.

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
8. Toast after a redirect (superseded)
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
32. Base component `Hata\Livewire\Admin\RoleFormPage` (superseded)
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
75. Site settings are registered sections (superseded)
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
101. Hata's own admin pages are Pages; tables take array records wrapped in an unsaved `Record`, a card grid and record actions declared in code
102. Tabs in forms and clusters of pages; a theme's settings are one form with one Save
103. Users are a core resource, saved through `SaveRecord`; a site subclasses `UserResource` through config
104. Roles are a core resource; the permission matrix is a grouped `CheckboxList`
105. Site settings are a cluster of settings pages
106. The account pages are a cluster of Pages outside the admin
107. Panels: the admin is the first panel, definitions are global and panels list where they appear, one shared sign-in
108. Content types are resources over `entries`
109. Filament 5 state and lifecycle hooks
110. Slugs are transliterated in their record's language; Ukrainian by KMU 2010
111. Every public address is written and answered by the resource engine; any resource may own the root
112. The home page is its own content type, `HomeType`; content types lay their fields out as resources do
113. `Builder` is a field of blocks on the row core shared with `Repeater`; rows take rich text; blocks are drawn by theme views
114. Blocks run on the resource engine: a resource group, resources in clusters, and one shared drag
115. Drag and keyboard moves are tested in a real browser, in a suite of their own
116. CI is light: no database container, no browser; MySQL, PostgreSQL and the browser suite run locally before a release
117. Widgets on Filament's model: the dashboard is a page, ready stats/chart/table/notice widgets, widgets on every admin screen, and the site's own admin CSS
118. Relation managers: automatic related resource, mode and actions, one override map
119. List tabs are an override map over the built-in tabs
120. Collapsible cards: folded in the browser, kept per form
121. Notifications: one `Notification` for toasts and the bell, Hata's own toast stack, `type = hata`
122. Actions: one runner and Filament's `Action` for every button that does something
123. The media library is a wrapper Page
124. Replicate and a panel's own look; header items choose button or "⋮", and side cards and sections may open in a dialog
125. Public forms: a form is an address, messages are stored first, and channels are shared connections
126. The migrations are folded once more, before the first real site
127. A package connects to a panel through a plugin; a panel's lists add up; `translationPrefix()` on resources and pages
128. Features: parts of the site switched on and off, declared in code, for the whole site
129. Redirects are looked up at the 404, and kept one hop long as they are saved
130. Trackers load in the browser, after the visitor's yes, and the server prints one page for all
131. A page describes itself to search engines through `PageMeta::schema()`, and says only what is true and visible
132. The whole site has fields as a page has, and the site declares them in code
133. An export is the list itself, written to a file, and a resource switches it on by naming an exporter
134. A password protects what it was given for: other sessions end when it changes, and a new address or mail server asks for it again
135. The finished sitemap is kept on each server under a version of everything it is made of
136. The frame of the sign-in pages is replaceable (a layout, a picture, a theme's `auth.blade.php`), the form is always Hata's
137. Rows may belong to a group of translations (`sharedByTranslations()`), and then the group is kept
138. A list is put in order in a mode of its own (`reorderable()`), and a package's public look (`publicView()`) ends the theme's chain
139. Messages are declared in code (`Hata::outbox()`), their words are the admin's, layouts are files; channels belong to no module
140. A `Repeater` works in an action's dialog; its row actions belong to the action runner
141. Security: limits stop a flood, the mail is paused by one button and waits, nobody is blocked automatically
142. A public form's message may be about a record: a signed field in the page, a tab the resource switches on
143. The sign-in pages speak the site's languages, and a user without a panel goes where the site says
144. Online payments are in Hata's core, one class a service, and one writer
145. The installer writes a `deploy.sh`, and it is the site's file
146. Signing in as another user: the whole site open, the account's security closed
147. A page tells its events to `window.hataTrack`, and only the trackers agreed to get them

## Conventions

- **Translations:** PHP files only, `resources/lang/{en,uk}` as `hata::` (`__('hata::users.title')`); Laravel's own groups in `resources/lang-framework`. Every new key goes into both languages in the same change (`TranslationParityTest`). A site's lines for Hata live in `lang/<locale>/hata_{content,resources,pages,permissions}.php` (decision 91). Keys snake_case, nested by page.
- **Languages:** interface languages `hata.panel.interface_locales` (`SetLocale`); content languages `Hata\Support\Localization\ContentLocales`; public routes inside `Route::localized()`, addresses through `ContentLocales::route()`. Spec languages.
- **Permissions:** declared in `config/internal/permissions.php`; others only via `PermissionRegistry::register()`; every permission has a translation. Code checks permissions, never role names (only super-admin in `Gate::before`).
- **Admin routes:** `routes/admin.php`, prefix `hata.panel.path` (default `admin`), names `admin.*`, middleware `auth, verified, can:admin.access`.
- **Host code:** Hata never names the site's classes (`App\…`); it reads them from config (`Hata::userModel()`) or receives them through registries. Host defaults (`Date::use`, `DB::prohibitDestructiveCommands`, `Password::defaults`) are the host's (decision 71). A host file is changed only by `hata:install` / `hata:content-type`.
- **Page titles** are translated through `->title(__('…'))`, not `#[Title]` (decision 6).
- **Commands** are `hata:<thing>`; artisan output in English.

## Specs

What is built next, in which order, with a design each: [docs/roadmap.md](docs/roadmap.md). While building, whatever turns out differently goes into that design's "Changes" in the same commit.

Read the spec of a section before changing it. **Every change to a section's routes, permissions, forms, actions or rules updates its spec in the same commit; a new section gets a new spec, linked here.**

`docs/specs/`: [account](docs/specs/account.md), [panels](docs/specs/panels.md), [users](docs/specs/users.md), [roles](docs/specs/roles.md), [languages](docs/specs/languages.md), [content](docs/specs/content.md), [site-settings](docs/specs/site-settings.md), [media](docs/specs/media.md), [admin-menu](docs/specs/admin-menu.md), [admin-extensions](docs/specs/admin-extensions.md), [package](docs/specs/package.md), [maintenance](docs/specs/maintenance.md), [themes](docs/specs/themes.md), [resources](docs/specs/resources.md), [forms](docs/specs/forms.md), [hata-pages](docs/specs/hata-pages.md), [blocks](docs/specs/blocks.md), [widgets](docs/specs/widgets.md), [notifications](docs/specs/notifications.md), [inbox](docs/specs/inbox.md) (public forms and their messages), [channels](docs/specs/channels.md) (email, messengers, webhooks, and the log of what was sent), [outbox](docs/specs/outbox.md) (messages the site writes to its team and customers: words, email layouts), [payments](docs/specs/payments.md) (online payments, their gateways and services), [features](docs/specs/features.md) (parts of the site switched on and off), [redirects](docs/specs/redirects.md) (old address → new one), [analytics](docs/specs/analytics.md) (counters and cookie consent), [global-fields](docs/specs/global-fields.md) (fields of the whole site), [exports](docs/specs/exports.md) (lists to XLSX and CSV), [security](docs/specs/security.md) (limits on the sign-in pages, the check for robots, confirmed emails, the pause of the mail, blocked addresses, the "Site security" pages); the step-by-step [theme guide](docs/theme-guide.md) (keep in step with the starter).
