# Package

Hata is the Composer package `sliusardev/hata` (decision 72 in `docs/decisions.md`; design
`docs/superpowers/specs/2026-11-23-hata-package-design.md`). A client site is a fresh Laravel 13 app that requires it
and runs `php artisan hata:install`. This spec is the contract between Hata and a site or a module: how it is
installed and updated, what it changes in the site, and the names a site or module may rely on. `docs/installing.md` holds the
same as a guide with examples.

## Distribution

- Public GitHub repository `sliusardev/hata`, `license: MIT` (decision 73). Listed on Packagist
  (`https://packagist.org/packages/sliusardev/hata`, updated by the GitHub hook on every push and tag); a site
  runs `composer require sliusardev/hata` with no `repositories` entry, token or SSH key.
- Versions: semantic versioning from `v0.1.0` (2026-11-24). While Hata is `0.x`, a breaking change raises the minor
  version, so the `^0.x` a site's `composer.json` gets takes only that minor's fixes.
- Requirements: PHP `^8.4` with `intl`, Laravel `^13.48`, GD or Imagick. `livewire/flux` is pinned to `~2.22.0`
  because Flux's CSS is compiled into Hata's assets; a site gets a newer Flux minor only with a Hata release built on
  it. No Flux Pro.
- Built assets are committed in `dist/` (`npm run build`, `base: /vendor/hata/`), so a site never runs npm for Hata.

## Install: `php artisan hata:install`

`Hata\Console\Commands\InstallCommand`, options `--name`, `--email`, `--password`, `--no-migrate`. Every step is
idempotent; the command may run again at any time. It refuses to run with a cached config (`config:clear` first),
because a published `config/hata.php` and the `HATA_*` values would not be read.

Steps, in order:

1. Host-file edits (`Hata\Support\Install\HostFiles`, paths from `HostPaths`). Each edits the file by the shape
   Laravel's skeleton and Pint give it, never writes a file that no longer parses, and otherwise leaves it untouched
   and prints the lines to add by hand:
   - `app/Models/User.php` (found through Composer's class loader): `implements HataUser` and `use IsHataUser`
     with their imports.
   - `routes/web.php`: the skeleton's `/` → `welcome` route removed (Hata's `home` takes `/`), then
     `resources/views/welcome.blade.php` deleted when this run removed the route.
   - `public/robots.txt`: deleted only when it is exactly Laravel's stock file (`User-agent: *` / `Disallow:`), since
     the web server would serve it before Hata's `/robots.txt` route, which adds the `Sitemap:` line; a changed
     file is kept and the line to add is printed. Skipped when `hata.seo.robots` is off. A site installed before
     v0.3.0 deletes a stock `public/robots.txt` by hand.
   - `app/Providers/AppServiceProvider.php`: `configureDefaults()` (`Date::use(CarbonImmutable::class)`,
     `DB::prohibitDestructiveCommands()` in production, `Password::defaults()`) from
     `stubs/app-service-provider-defaults.stub`, called first in `boot()`. These are the site's defaults, not Hata's.
   - `app/Providers/HataProvider.php`: the site's own provider for admin extensions, written from
     `stubs/hata-provider.stub` (every example commented out but the admin CSS registration, below) and listed in `bootstrap/providers.php`
     (sorted, as `ServiceProvider::addProviderToBootstrapFile()` does). Both skeleton shapes are recognized: the
     fully qualified entries, and the real Laravel 13 one with `use` imports (the installer adds the sorted `use` line
     and the short `HataProvider::class,` entry; the by-hand text then gives both lines). An existing file is never overwritten; a
     providers file that is not in the skeleton shape is left for a by-hand line.
   - `resources/css/admin.css` from `stubs/admin-css.stub` (only when missing; never overwritten): the site's own
     Tailwind classes for its admin code, as utilities in the `components` layer, with Tailwind's theme and Hata's
     tokens (`resources/theme-tokens.css`) as references ([widgets](widgets.md), "Your own classes in the admin").
   - `vite.config.js`: `'resources/css/admin.css'` added to the `input` list of its one `laravel({ input: [...] })`
     call, in the list's own quotes and layout; already there, nothing; a config of another shape (several or no
     `laravel(` calls, the input from a variable, a single string, a spread entry) is left for a by-hand line. The
     provider written from the stub registers it (`Hata::assets()->add('build', ['resources/css/admin.css'])`); a
     provider of the site's own is checked, never edited, and the line printed when missing.
   - `database/seeders/DatabaseSeeder.php`: `$this->call(HataSeeder::class)`; the skeleton's Test User and
     `WithoutModelEvents` are removed (Faker is dev-only; `WithoutModelEvents` would leave the admin without a
     search index). A changed seeder that uses `WithoutModelEvents` is left for a by-hand fix.
   - `deploy.sh` from `stubs/deploy.sh`, executable (only when missing; never overwritten): what a server runs to put
     the newest code live, below in "Deploying" (decision 145).
   - `composer.json` → `scripts.post-autoload-dump`: `@php artisan vendor:publish --tag=hata-assets --force --ansi`
     right after `@php artisan package:discover --ansi` (at the end when that line is missing), and
     `scripts.post-update-cmd`: both `@php artisan vendor:publish --tag=laravel-assets --ansi --force` and
     `@php artisan view:clear --ansi`. A script written as a single string is read as a one-line list; a missing key is
     added; a file whose scripts are not lists of strings is left for a by-hand fix.
2. `config/hata.php` copied from the package unless the site has one (the same file as
   `vendor:publish --tag=hata-config`). Spatie's migration is never published (Hata ships those tables).
3. `vendor:publish --tag=laravel-assets --force` (Hata's `dist/` → `public/vendor/hata`).
4. `migrate --force` (unless `--no-migrate`).
5. Seeding: the super admin from `HATA_NAME`/`HATA_EMAIL`/`HATA_PASSWORD` (`hata.panel.initial_admin`), else the
   options, else prompts on an interactive console, else a by-hand `php artisan hata:admin-create`; never a made-up
   password. Then `HataSeeder` (permissions sync, system roles, the super admin, the content languages: decision 56
   and `docs/specs/languages.md`). When this process still holds the user model from before step 1, the seeder runs
   in a new process with the admin passed in the environment.
6. `storage:link` when a link of `filesystems.links` is missing.
7. The report: one row per step, `done`, `already done`, `do by hand`, `skipped` or `failed`; the by-hand lines; the
   web-server caching reminder (Apache: copy `vendor/sliusardev/hata/stubs/htaccess` to `public/.htaccess`; nginx:
   the location blocks of `docs/installing.md`); the sign-in URL.

Exit code: 1 when any step `failed` (assets, migrations, seeding, an unexpected exception); 0 otherwise, also with
by-hand lines. The report is always printed.

## Update

- `composer update` (or `composer update sliusardev/hata`) brings code, views, translations, migrations and `dist/`.
  The site's `post-update-cmd` republishes `public/vendor/hata` and clears compiled views (Blade recompiles a template
  only when its own file changes, not when a component it uses moved). Both lines are ensured by `hata:install`.
- Then `php artisan migrate` (Admin → Maintenance can run it) and `php artisan db:seed --force` or
  `php artisan hata:permissions-sync` when the update adds permissions (both are safe to rerun).
- After changing `.env` or `config/hata.php` on a site that caches: `php artisan optimize`.
- An update never writes into `themes/`: a theme is the site's code, and only `hata:theme` writes there.

`seo` holds `description` (`[code => text]`, the site description per content language), `image` (a media id, the share
image), `sitemap` (`HATA_SITEMAP`, default true) and `robots` (`HATA_ROBOTS`, default true): the last two switch off
Hata's `/sitemap.xml` and `/robots.txt` routes for a site that serves its own files (read while the routes register,
so set them before the routes load). The first two are stored by Site settings. `content.home` is the home page's content type (`HomeType::class`, a
subclass, or null for none; `hata:home` writes a subclass and sets it; [content](content.md), "The home page type").

`content.prefixes` (default `[]`) is the site's own list of address-prefix variants per language code
(`['uk' => ['ua']]`): a language listed there replaces the catalogue's shipped variants (`'uk' => []` leaves it none
and frees the slug), one not listed keeps them. The variants are part of the route pattern and reserved slugs, so a
change needs a route cache rebuild (`php artisan optimize`) on a site that caches; an invalid one is dropped and
listed by `php artisan hata:content-check`. `content.prefix_default` (default false) is written by Site settings
(`content_prefix_default`): whether the default language's addresses carry its prefix. Which variant a language uses
is chosen in Site settings → Languages and stored in `content.locales`. See `docs/specs/languages.md`.

### What changed for v0.57.1 (security update)

No migration, no permission, no new assets. A site keeps its own lock, so it updates the package itself:
`composer update spomky-labs/cbor-php` (3.5.2, under the passkeys of Fortify).

### What changed for v0.57.0 (events of a page)

To update: `composer update sliusardev/hata`. No migration, no permission; new assets.

- A page tells its events through `window.hataTrack(name, data)`; they reach the trackers the visitor agreed to
  ([analytics](analytics.md), "Events"). A site's tracker may take them with `Tracker::event()`.

### What changed for v0.56.0 (sign in as a user)

To update: `composer update sliusardev/hata`, then `php artisan hata:permissions-sync`. No migration, no new assets.

- A new permission `users.impersonate`, reserved: only a super admin has it until it is ticked for a role
  ([users](users.md), "Sign in as a user").

### What changed for v0.55.0 (the deploy script)

To update: `composer update sliusardev/hata`. No migration, no permission, no new assets.

- `hata:install` writes `deploy.sh` ("Deploying" below). A site installed before runs `php artisan hata:install`
  again, or copies `vendor/sliusardev/hata/stubs/deploy.sh` and makes it executable.

### What changed for v0.54.5 (Laravel 13.50.0, openspout)

To update: `composer update sliusardev/hata --with-all-dependencies`, then `php artisan view:clear`. No migration, no
permission, no new assets.

- On Laravel 13.50.0, pages of the admin failed with "Call to undefined function" until their views were compiled: the
  compiler remembered paths of the folder Blaze folds components in. Hata stops it remembering them on that version
  alone; Laravel fixes it itself ([laravel/framework#63273](https://github.com/laravel/framework/pull/63273)).
- Hata now needs openspout 5.21 or newer (a crafted XLSX file took very long to read).

### What changed for v0.54.4 (security updates of packages)

To update: `composer update sliusardev/hata --with-all-dependencies`, then check `composer audit`. No migration, no
permission, no new assets.

- Hata now needs Livewire 4.4.14 or newer: versions 4.3.2 to 4.4.13 let a visitor run code on the server through a
  paginated component ([GHSA-cj62-77f8-5j8p](https://github.com/livewire/livewire/security/advisories/GHSA-cj62-77f8-5j8p)).
  A site that was reachable from the internet with such a version should change `APP_KEY` and the passwords and keys of
  its `.env`. Do not keep the old key in
  `APP_PREVIOUS_KEYS`, or it goes on being accepted; what was stored encrypted with it (secrets of channels, of payment
  services, of the check for robots) is then typed again.
- Hata now needs openspout 5.20.1 or newer (memory limits when a crafted XLSX file is read).

### What changed for v0.54.3 (the check's widget)

To update: `composer update sliusardev/hata`. No migration, no permission, no new assets.

- A widget of the check for robots whose box left the page while Cloudflare's script was on its way is not drawn.

### What changed for v0.54.2 (the check's widget)

To update: `composer update sliusardev/hata`. No migration, no permission, no new assets.

- The widget of the check for robots asks Cloudflare only once its dialog or form is on screen, and gives a new answer on
  the event `hata-bot-check-reset` ([security](security.md#the-check-for-robots)). A custom `BotCheck` with single-use answers
  should do the same.

### What changed for v0.54.1 (the logo alone, a buyer's message switched on)

To update: `composer update sliusardev/hata`, then publish the assets. No migration, no permission.

- Site settings → Appearance can show the logo without the site name, and larger ([site-settings](site-settings.md)).
- An outgoing message may declare `startsActive()` ([outbox](outbox.md)); a customer's message stays off unless it does.

### What changed for v0.54.0 (Stripe, PayPal and Paddle)

The reference is [payments](payments.md). To update: `composer update sliusardev/hata`. No migration, no permission, no new assets.

- A site's own provider may not have the type `stripe`, `paypal` or `paddle`, or it replaces Hata's.
- A provider's calls are given `test_mode` among the settings (`PaymentGateway::providerSettings()`).
- A notice about an attempt of another gateway is answered 200, not 404.

### What changed for v0.53.0 (WayForPay and LiqPay)

The reference is [payments](payments.md). To update: `composer update sliusardev/hata`. No migration, no permission, no new assets.

- A site's own provider may not have the type `wayforpay` or `liqpay`, or it replaces Hata's.
- `NextStep` and `FormPost` take `reuseUntil`; `PaymentAttempt` has `wasTaken()` and `awaitsRefund()`.

### What changed for v0.52.0 (online payments)

Decision 144; the reference is [payments](payments.md). To update: `composer update sliusardev/hata` (a new helper file is autoloaded), `php artisan migrate`
(the tables `payment*`), `php artisan hata:permissions-sync` for `payments.view|manage` and `payment-gateways.*` (`db:seed --force` also gives them to the role
`admin`), and the assets republished.

- **Addresses**: `/pay/…` is the pages of payments and the services' notices. The segment `pay` is reserved (`hata.payments.path`), as `f` is.
- **Taken names**: a site's resource or page may not have the key `payments` or `payment-gateways`, nor its own permissions of these names.
- **For code**: `Hata::payments()`, `hata:payment-provider`, `Payable` with `HasPayments`, `hata_payment_url()`, the event `Hata\Events\PaymentChanged`. A new scheduled
  command, `hata:payments-check`.
- `MessageSubject::show()` is `Hata\Support\Admin\RecordLink::to()`; `hata::features.forms.off_link` is `hata::features.off_link`.

### What changed for v0.43.0 (lists of resources by name and by link, fields ready to print)

The reference is [resources](resources.md), [blocks](blocks.md) and [themes](themes.md). To update: `composer update sliusardev/hata`.
No migration, no permission, no new assets.

- **`Resource::publicListLabel()`**: the name of a public list for visitors (heading, title, trail, menu), apart from the
  admin's plural, which it is by default.
- **A menu item, a `Link` field and `list_url()`** may lead to the public list of any resource, not of content types alone; `Resource::listUrl($locale)`.
- **`Entry::publicFields()`**: every field of a content record as a theme prints it, pictures and relations loaded at once.

### What changed for v0.42.0 (order by hand, a package's own public views)

Decision 138; the reference is [resources](resources.md). To update: `composer update sliusardev/hata`, then
`php artisan vendor:publish --tag=hata-assets --force`. No migration, no permission.

- **`Resource::reorderable()`**: "Order" over a list opens it to be dragged.
- **`Resource::publicView()`, `publicListView()`**: a package's own look of its public pages, behind the theme's; `@stack('head')` in
  the built-in site layout takes its stylesheet (a site that overrides `layouts/site` adds the line).
- **`Resource::getPublicAncestors()`**: the trail of a tree the address does not show.
- **`minItems()`** works on a relationship `Repeater`. It was dropped without a word when given before `relationship()`: a
  form that has it now asks for its rows.

### What changed for v0.40.0 (sign-in pages)

Decision 136; the reference is [account](account.md#sign-in-pages). To update: `composer update sliusardev/hata`, then
`php artisan vendor:publish --tag=hata-assets --force`. No migration, no permission.

- **Site settings → Appearance → Sign-in pages**: a layout (simple, card, two halves), a picture, a heading and a text per language. A site
  that changes nothing looks as before.
- **Themes**: `auth.blade.php` draws the frame of all six pages, with `@hataAuthHead` and `@hataAuthScripts` ([theme guide](../theme-guide.md)).
- **Config** `hata.panel.auth` (`layout`, `image`, `heading`, `text`).
- **Forms**: `Radio::optionPreview()`, a drawing in each card.
- The sign-in pages are `noindex`. The split layout no longer shows a random quote.
- The folder of the kept sitemap (`storage/framework/hata-sitemap`) has a `.gitignore` of its own.

### What changed for v0.39.2

To update: `composer update sliusardev/hata`, then `php artisan migrate`, and restart the queue workers (`queue:restart`): the cached site
settings have a new shape.

- **Account** (decision 134; [account](account.md)): a changed password signs the user's other sessions out; another email address needs the
  current password; the Security page's password confirmation holds for its actions too; five wrong passwords a minute; the last super
  admin cannot delete their own account. A site's own page behind `password.confirm` is asked on its updates as well.
- **Mail**: another SMTP host, port, encryption or username needs the password again ([site-settings](site-settings.md)).
- **Translations**: a new translation keeps the group's value of a `shared()` field its form does not take, never the field's default.
- **Sitemap, menus and lists of content** follow a type's `hasPublicList()`, `inSitemap()` and `getPublicEloquentQuery()`.
- **Search index**: at most 1,000 characters of a field, for resources too. An existing index is not shortened until its record is saved or
  `php artisan hata:resources-reindex-search` runs.
- **openspout** 5.16.1 or newer.
- **Migration** `add_listing_indexes`: indexes for the content lists, the recent changes and the foreign keys PostgreSQL and SQLite leave
  without one. On MySQL it also turns `entries.created_at` into a `dateTime`, which rewrites the table (2.5 s for 100,000 records).
  MariaDB gets no index for the lists' order: it cannot index an expression.
- **Media library**: a file's details and its delete dialog name the first 20 places it is used in and count the rest.
- **Sitemap**: the finished `/sitemap.xml` is kept in `storage/framework/hata-sitemap` until something changes, for the host in
  `APP_URL`. A module's public source takes part once it has `sitemapVersion()`; without it the sitemap is built each time, as before.
- **Resources**: the checks that build a model (its integer key, the relations an address names) no longer run on a web request of a
  production site, as the bases' already did not.

### What changed for v0.39.1

- A settings page (global fields included) comes back to the open tab after Save, when its `Tabs` have `persistTabInQueryString()`.
- An exported XLSX has a bold heading and wider columns: dates were shown as `#####` until one widened the column.

### What changed for v0.39.0 (exports)

Decision 133; the reference is [exports](exports.md). To update: `composer update sliusardev/hata` (it brings `openspout/openspout`), then
`php artisan hata:permissions-sync` for the new permission `form-messages.export`, and give it to the roles that need it. No
migration, no assets.

- **Form messages** export to XLSX or CSV: the whole list as it is filtered, or the ticked ones.
- **A site's own lists**: `protected static ?string $exporter` on a resource or a content type.
- **Queue workers** read roles and permissions anew before each job, so a permission given now needs no restart. Restart them after
  the update as always (`queue:restart`).
- **Config** `hata.exports` (`disk`, `connection`, `queue`, `keep_days`), the command `hata:exports-prune` in the daily schedule, the addresses
  `/exports/…`.

### What changed for v0.38.0 (structured data and global fields)

Decisions 131 and 132; the reference is [content](content.md), "Structured data", and [global-fields](global-fields.md). To update:
`composer update sliusardev/hata`. No migration, no new permission, no assets.

- **Global fields** ([global-fields](global-fields.md)): `Hata::globalFields()->add('contacts', fn () => [...])` declares fields of the whole
  site, Site settings → Global fields edits them, `global_field('phones')` reads them. The key `global-fields-settings` is Hata's now.
- **Public pages** describe the organization, the site, breadcrumbs and posts in JSON-LD. A theme or module that printed such blocks by
  hand removes them, or they are there twice.
- **Code**: `PageMeta::schema()`, `ContentType::schemaType()` (a site's own posts type names `BlogPosting` itself),
  `Page::isAvailable()` (false takes a page's tab out of its cluster).

### What changed for v0.37.0 (analytics)

Decision 130; the reference is [analytics](analytics.md). To update: `composer update sliusardev/hata` and the assets
republished. No migration and no new permission.

- **Site settings → Analytics**: Google Analytics, Google Tag Manager and the Meta Pixel by their numbers, and the banner that asks
  a visitor first. A theme that pasted such code by hand removes it, or visits are counted twice.
- **Themes**: add `@hataConsent` to the footer, so that visitors can change their answer.
- **Code**: `Hata::trackers()`, `PageMeta::withoutTrackers()`, `config/hata.php` → `analytics`.

### What changed for v0.36.0 (redirects)

Decision 129; the reference is [redirects](redirects.md). To update: `composer update sliusardev/hata`, `php artisan migrate`
(the table `url_redirects`; until then every 404 reports an error), `php artisan db:seed
--class='Hata\Database\Seeders\HataSeeder' --force` for the new permissions, and the assets republished.

- **Administration → Redirects**: old address → new one, one at a time or a pasted list; `Hata\Redirects\Redirects::put()` for
  import commands. A 404 costs one more query, a page that opens none.
- **Permissions**: `redirects.*`; the role `admin` gets them.
- **Taken names**: a site's page or resource may not have the key `redirects`, nor its own permissions `redirects.*`.
- **Fields**: `Textarea::rows()` and `maxLength()`.
- **Fixed**: an action's `modalWidth()` above `xl` had no effect on a centred dialog.

### What changed for v0.35.0 (features)

Decision 128; the reference is [features](features.md). To update: `composer update sliusardev/hata` (a new helper file is
autoloaded) and `php artisan db:seed --class='Hata\Database\Seeders\HataSeeder' --force`, which makes the new permissions and
gives them to the role `admin`; `hata:permissions-sync` alone only makes them, to be ticked in Roles. No migrations, no assets
changed.

- **`Hata::features()`**: a site or a package declares parts of the site that its owner switches on and off in Administration →
  Features. Checks: `hata_feature('cart')`, `@hataFeature('cart')`, the middleware `hata.feature:cart`.
- **The feature `forms`** switches every public form of the site off: `hata_form_url()` then gives an empty string, so show a form
  inside `@if ($action = hata_form_url('contact'))` or `@hataFeature('forms')`.
- **Permissions**: `features.view`, `features.edit`.
- **Taken names**: a site's page or resource may not have the key `features`, nor its own permissions `features.*`.

### What changed for v0.34.0 (plugins)

Decision 127; the reference is [panels](panels.md), "Plugins". Nothing to migrate, no assets changed.

- **`Hata\Panels\Plugin`**, `Panel::plugin()`, `plugins()`, `getPlugins()`, `hasPlugin()`, `getPlugin()`: a package is
  switched on in a panel by one line. `hata:admin` lists each panel's.
- **`Panel::resources()`, `pages()` and `widgets()` add** to what was listed before; they replaced it. A subclass that
  called one to drop its parent's list must not call the parent's instead.
- **`theme_view('shop.cart', 'hata-shop::cart')`**: the view of a package's own public route, the theme's when it has one.
- **`translationPrefix()`** on resources and pages, as content types had: a package's labels and permission names come from
  its own files. A site's resource or page that has a method of its own named `translationPrefix`, `translationGroup` or
  `translationKey` renames it.

### What changed for v0.33.0 (public forms)

Decision 125; the reference is [inbox](inbox.md). To update: `composer update sliusardev/hata` (a new helper file is
autoloaded), `php artisan migrate` (the tables `inbox_*`), `php artisan db:seed --force` or `hata:permissions-sync` for the
new permissions, and the assets republished.

- **Public forms**: Admin → Forms, Messages and Channels; `hata_form_url('key')` in a theme; `POST /f/{code}`, from this site's
  pages alone unless the form says otherwise. The
  segment `f` is reserved (`hata.forms.path`): a page already at an address under it is hidden.
- **For code**: the event `Hata\Events\FormMessageReceived`; a channel gets a `Hata\Channels\ChannelMessage`.
- **Migrations**: the changes made since the first release are folded into the migrations that create the tables (decision
  126). A site on v0.32.0 or v0.32.1 has them all and updates as usual. One on an older version updates to v0.32.1 first and
  runs `php artisan migrate`, then to this one.
- **Taken names**: a site's resource or page may not have the key `forms`, `form-messages` or `form-channels`, nor its own
  permissions `forms.*`, `form-messages.*` or `form-channels.*`. Rename such a one before updating.
- **Behind a proxy or a CDN** set Laravel's trusted proxies, or all visitors share a form's limit ([inbox](inbox.md), "Receiving").
- **Channels**: email, Telegram, Slack, webhook; `Hata::channels()`, `hata:channel`. New scheduled commands
  `hata:forms-deliver` (every minute) and `hata:forms-prune` (daily).
- **Permissions**: `forms.*`, `form-messages.*`, `form-channels.*`; the role `admin` gets them.
- **Resources**: `getContentTabPosition()` puts the form's tab after the relation managers' tabs; `getPages()` takes `false`
  for `create` or `edit`; the event `hata-relations-refresh`.
- **Fields**: `Select::selectablePlaceholder(false)`; a text field's input has its real `maxlength` (it was always 255).

### What changed for v0.32.1 (a page's sections in a dialog)

Additive: nothing to migrate, no assets changed. `Section::inModal()` and `inMenu()` work on a Hata page's form too,
where v0.32.0 refused them; the page header draws their buttons ([forms](forms.md), "A section in a dialog";
[hata-pages](hata-pages.md)).

### What changed for v0.32.0 (Replicate, a panel's own look, dialogs and the header's "⋮")

Nothing to migrate and nothing stored changes shape. Republish the assets (`php artisan vendor:publish
--tag=hata-assets --force`): the JS (the record form) and the CSS changed. Decision 124; the reference is
[resources](resources.md) ("Replicate", "Side cards in a dialog", "The header's "⋮" menu"), [forms](forms.md) ("A
section in a dialog"), [admin-extensions](admin-extensions.md) (Actions, Form cards), [hata-pages](hata-pages.md)
and [panels](panels.md) ("A panel's own look").

New:

- `Hata\Actions\ReplicateAction` (`replicate`): off by default in a resource's rows and edit header, on with
  `'replicate' => true` in `recordActions()` / `getHeaderActions('edit')`; `relationships()`, `excludeAttributes()`,
  `beforeReplicaSaved()`.
- `Panel::viteTheme()`, `font()`, `favicon()`, `darkMode()`; `hata:panel` also writes `resources/css/panels/<id>.css`
  (`stubs/panel-css.stub`) and its Vite input. A panel made earlier adds them by hand ([panels](panels.md)).
- `Resource::publicationPlacement()` and `languagePlacement()` (`'aside'`, `'modal'`, `'menu'`);
  `addressPlacement()` gains `'modal'` and `'menu'`.
- `Section::icon()`, `Section::inModal()`, `Section::inMenu()`; `Form::layout()` / `groups()` gain the `modal` bucket.
- `FormCard` area `modal` (a heading required) and its `inMenu:` argument (`FormCard::info()` too).
- `Action::inMenu(bool $condition = true)` / `getInMenu()` for a page header; `ActionGroup::mergesIntoHeaderMenu()`.

Behaviour changes:

- **The record page's built-ins are in "⋮".** On a resource's edit page View on site, Replicate, Delete and Delete
  for good stand in the header's "⋮" menu on every width; Save and Restore stay buttons. Bring one back with
  `getHeaderActions('edit')` → `['delete' => fn (DeleteAction $action) => $action->inMenu(false)]`, or
  `Hata::headerActions('resources.<key>', page: 'edit')->modify(…)`. A test that clicked `delete-record` finds it as an
  item of `header-more`.
- **Every page header folds on a phone.** Below `sm` a header action that does not choose (`inMenu()` not called, not
  `primary`) becomes an item of "⋮"; the width toggle is hidden there. From `sm` up nothing changes for such an action.
- **A header `ActionGroup` in its "⋮" look** joins the header's one "⋮" instead of drawing a dropdown of its own; a
  `button()` group is unchanged.
- **The page header's slots.** `<x-slot:actions :primary="n">` counts the slot's buttons that never fold (1 by
  default when the slot holds anything), and a new slot `<x-slot:menu :auto="n" :always="m">` holds a page's own
  "⋮" items. A site's own view that put more than a Save in `actions` passes `:primary` so the header counts right.
- `RelationManagerMode::needsPages()` is true for a related resource whose form has `inModal()` sections.
- `HostFiles::addAdminCssToVite()` is now `addViteInput(string $viteConfig, string $entry)` (no alias).

### What changed for v0.31.0 (the media library on the Page API)

Nothing to migrate and nothing stored changes shape; no assets changed. The media library, its optimize page and its
move page are Hata's own Pages (decision 123; [media](media.md), [hata-pages](hata-pages.md)). Renamed, **with no
alias** (no real site yet):

| Before | Now |
|---|---|
| route `admin.media.index` (`/admin/media`) | `admin.pages.media` (same address) |
| route `admin.media.optimize`, `/admin/media/optimize` | `admin.pages.media-optimize`, `/admin/media-optimize` |
| route `admin.media.move`, `/admin/media/move` | `admin.pages.media-move`, `/admin/media-move` |
| menu item `media` (`Hata::menu()->modify('media', …)`) | `pages.media`; the page itself is `Hata::pages()->modify('media', …)` / `remove('media')` |
| SFCs `hata::admin.media.index`, `.optimize`, `.move` (`Livewire::test('hata::admin.media.index')`) | classes `Hata\Livewire\Admin\Media\MediaLibraryPage`, `MediaOptimizePage`, `MediaMovePage`; views `hata::admin.media.{index,optimize,move}` |
| a content width chosen in the browser under `hata.content-width.media` (the library and both batch pages) | `hata.content-width.pages.media`, `…pages.media-optimize`, `…pages.media-move` (an earlier choice is forgotten once) |

Unchanged: crop (`admin.media.crop`), zip, direct-check and source routes, the `media.*` permissions, the picker.
New on every `Page`: `navigationLabel()`, `shouldRegisterNavigation()`, `navigationActiveRoutes()`.

### What changed for v0.30.0 (actions)

Nothing to migrate and nothing stored changes shape. Republish the assets (`php artisan vendor:publish
--tag=hata-assets --force`): the JS (the rows' drag) and the CSS changed. Decision 122; the reference is
[admin-extensions](admin-extensions.md) ("Actions"), [resources](resources.md), [hata-pages](hata-pages.md) and
[forms](forms.md) (field actions, the rows' actions).

Renamed or removed, **with no alias** (no real site yet):

| Before | Now |
|---|---|
| `Hata\Tables\Actions\Action`, `BulkAction` (a resource's, a page's, a manager's actions) | `Hata\Actions\Action`, `Hata\Actions\BulkAction` (Filament's API; one runner in every placement) |
| `Hata::rowActions($targets)` with `RowAction::link()`/`RowAction::handler(…, HandlerClass::class)` | `Hata::recordActions($targets)->add(Action::make('…')->url(…)` or `->action(fn (Model $record) => …))`; also `Hata::toolbarActions()`, `headerActions()`, `formActions()` |
| `Hata::bulkActions()` with `Support\Admin\Lists\BulkAction` | `Hata::bulkActions()` with `Hata\Actions\BulkAction` (`fn (Collection $records) => …`) |
| `RowAction::view()` (an item drawn by a view of one's own) | gone; an item is drawn from its label, icon, color and look |
| a resource's own `recordActions()` refusing Hata's names | an override map: a key names a built-in (`'delete' => false`, `'delete' => fn (DeleteAction $action) => …`), an unkeyed action is added; also `bulkActions()`, `toolbarActions()`, `getHeaderActions(string $page)`, `getFormActions()` |
| built-in keys `show` (read view), `view` (View on site), `force-delete` | `view`, `viewOnSite`, `forceDelete` (Filament's camelCase; every action name is `^[a-z][a-zA-Z0-9]*$`) |
| `Resources::OWN_ROW_ACTIONS` | the ready classes in `Hata\Actions` (`CreateAction`, `EditAction`, `ViewAction`, `ViewOnSiteAction`, `PublishAction`, `UnpublishAction`, `DeleteAction`, `RestoreAction`, `ForceDeleteAction`, the bulk twins, `EmptyTrashAction`, `SaveAction`, `CancelAction`, `AttachAction`, `DetachAction`, `AssociateAction`, `DissociateAction`) |
| the list's and the record page's confirm dialogs and their methods (`confirmRowAction`, `runRowAction`, `confirmDelete`, `delete`, `restore`, `forceDelete`, …) | `mountAction()` / `callMountedAction()` on the runner (`Hata\Actions\Concerns\InteractsWithActions`); one modal, stacked for a footer action |
| `RelationManager::actions()` (one map) and the manager's own dialog | `getHeaderActions()`, `recordActions()`, `bulkActions()` (Filament's names, override maps); create, edit, attach and associate are slide-over actions |
| `NoticeWidget::getActions()` returning `NoticeAction`s | `Hata\Actions\Action`s with `url()` |
| `HasRows`' public `addRow()`, `removeRow()`, `moveRow()`, `moveRowTo()`, `cloneRow()`, `toggleRow()` (and a relationship Repeater's `addChildRow()`, …) | the list field's `add`, `delete`, `clone`, `reorder` and `collapse` actions, changed by `addAction()`, `deleteAction()`, `cloneAction()`, `reorderAction()`, `collapseAction()` |
| a theme's own drag markup calling `moveRowTo` | `sortableRows({ mount: 'reorder', context, byId })` (`$wire.mountAction('reorder', {item, position}, context)`) |
| a hidden or out-of-context action answering 404 | 403 for a hidden, disabled or refused action; 404 stays for an unknown name, path or record |
| a form's Save only drawn (`'save' => false` hid the button, `save()` still saved) | Save enforced: `save()` and "Save and go" answer 403 without a Save to run; a Save with a modal or hooks is mounted through the runner |
| `InteractsWithForm::searchFormSelect($name, $search)`, `toggleCheckboxListOptions($name, …)` (the page's form only) | on the runner (`InteractsWithActions`), with the form's state root as their last argument (`data` or `mountedActionsData.<n>`); an action's form may use `getSearchResultsUsing()` and `bulkToggleable()` |

New:

- **Actions** in every placement: a page's header, a record's row, the selection bar, the toolbar, under a form, a
  field (`suffixAction()`, `hintAction()`), a list field's rows and a modal's footer. Modals with a form
  (`schema()`, `steps()`, `fillForm()`), `requiresConfirmation()`, `slideOver()`, lifecycle hooks, `halt()`/`cancel()`,
  success and failure notifications, `authorize()` re-checked on every call.
- **Custom action classes**: `getDefaultName()` and `setUp()`; `php artisan hata:action Name [--bulk]` writes one.
- A field of an action's form reads its label from the owner's lines (`hata_resources.<key>.fields.<name>`), else the
  headline of its name.
- `ResourceFormPage::refreshFormData(['status'])` (Filament's): reads named fields back into the edit form after an
  action changed the record.
- **Testing helpers** on Livewire's testable: `mountAction()`, `callAction()`, `setActionData()`,
  `callMountedAction()`, `assertActionVisible()`/`Hidden()`/`Exists()`/`DoesNotExist()`, `assertActionHalted()`,
  `assertActionMounted()`, `assertHasActionErrors()`, `assertActionDataSet()`.
- Not in this release (later, on the same design): `ExportAction`, `ReplicateAction`.

### What changed for v0.28.0 (relation managers, list tabs, collapsible cards)

Nothing to migrate and nothing stored changes shape. Republish the assets (`php artisan vendor:publish
--tag=hata-assets --force`): the CSS and JS changed. Decisions 118–120; the reference is [resources](resources.md)
("Relation managers", "The list" → "Tabs") and [forms](forms.md) (`Section`).

Renamed or removed, **with no alias** (no real site yet):

| Before | Now |
|---|---|
| `Repeater::make('…')->relationship()->asList()` (a read-only card of related records on the edit page) | a relation manager listed by the resource's `getRelations()` (`php artisan hata:relation-manager <Resource> <relationship>`) |
| the `?<foreign key>=<id>` prefill of a create page opened from that card | the tie through `?return=` (the parent's edit address), drawn read-only and set on save |
| `ResourceListPage::$tab` | `$activeTab` (the address keeps `?tab=`, the default tab left out) |
| the list's built-in tabs (All, Published, Drafts, Scheduled, Trash) as fixed markup | `Hata\Tables\Tab`s in a `TabSet`, changed by `getTabs()` and `Hata::tabs()` |

New:

- **Relation managers** (`Hata\Resources\RelationManagers\RelationManager`, `RelationGroup`): tabs under the record on
  its edit page, one lazily mounted table each; the related resource, the mode (a flyout dialog or the related
  resource's pages) and the actions (by the relation's kind) are automatic; `actions()` is one override map;
  `pivotForm()` for a many-to-many's pivot; a module adds managers with `Hata::relations('<resource key>')` and reaches
  their tables under `relations.<resource key>.<relationship>`; `hata:relation-manager` writes one.
- **List tabs**: `getTabs()`, `getDefaultActiveTab()`, `$automaticTabs` on resources, Hata pages with a table and
  relation managers; `Tab::make()->modifyQueryUsing()->badge()->icon()`; `Hata::tabs($targets)`.
- **Collapsible cards**: `Section::collapsible()`, `collapsed()`, `persistCollapsed()`; the form's side cards and a
  `FormCard` with a heading fold too (Language and translations starts folded); `Resource::collapsibleSideCards()`
  and `FormCard(..., collapsible: false)` turn it off.

### What changed for v0.27.0 (widgets)

Nothing to migrate and nothing stored changes shape. Republish the assets (`php artisan vendor:publish
--tag=hata-assets --force`): charts are a new lazy chunk, and the CSS and JS changed. Decision 117; the reference is
[widgets](widgets.md).

Renamed or removed, **with no alias** (no real site yet):

| Before | Now |
|---|---|
| `Widget::title()` | `protected ?string $heading` / `getHeading()` (and `$description` / `getDescription()`) |
| `new DashboardWidget(key, component, permission, width: 'third'\|'half'\|'full', order)` | `new DashboardWidget(key, component, permission, columnSpan, order)` (`1`…`12`, `'full'`, or per breakpoint), or `DashboardWidget::make(Class)` / `Hata::dashboard()->add(Class::class)`; `DashboardWidget::WIDTHS` and `cellClass()` are gone |
| `php artisan hata:dashboard-widget Name [--width=]` | `php artisan hata:widget Name [--stats\|--chart\|--table\|--notice] [--resource=key]` |
| the `Route::view` at the admin's root and `resources/views/dashboard.blade.php` (an override of it in `resources/views/vendor/hata/dashboard.blade.php` is no longer read) | `Hata\Pages\Dashboard`, a Hata page served per panel; replace it with a subclass keyed `dashboard` |
| `resources/views/livewire/admin/widgets/{content,recent-changes}.blade.php` | `content` is a `StatsOverviewWidget`, `recent-changes` a `TableWidget` (their views under `partials/admin/widgets/`) |
| the dashboard's remembered content width under `…dashboard` | `hata.content-width.pages.dashboard` (the toggle resets once) |

A site's widget: rename `title()` to `$heading` (or `getHeading()`), give `$columnSpan` instead of the entry's
width, and keep `body()`. Every request of a widget now answers 403 when its `canView()` says no.

New ([widgets](widgets.md)):

- **The dashboard is a page** (`Hata\Pages\Dashboard`) with Filament's `getWidgets()`, `getColumns()`
  (`['md' => 2, 'xl' => 3]`) and a filters form (`filtersForm()`, kept in the session, given to every widget as
  `$pageFilters`); a second dashboard is any subclass with its own key; `Pages::dashboardFor($panelId)`.
- **The widget base on Filament's names**: `$heading`, `$description`, `canView()`, `$sort`, `$columnSpan`,
  `$pollingInterval` (no polling unless set), `$isLazy`, `key()`, `headerControls()`; `$pageFilters`, `$record`,
  `$tableFilters`.
- **Ready widgets**: `StatsOverviewWidget` with `Stat` (server-drawn sparkline), `ChartWidget` (Chart.js 4.5.1, a
  lazy chunk; `Hata\Support\RawJs`), `TableWidget` (on the shared table; `Hata::columns('widgets.<key>')`,
  `Hata::recordActions('widgets.<key>')`), `NoticeWidget` with url actions (Hata's own; `NoticeAction` until v0.30.0).
- **Widgets on every admin screen**: header and footer widgets on Hata pages (`Page::getHeaderWidgets()`, …), on a
  resource's list, create and edit pages (`Resource::getHeaderWidgets()`, `getCreateHeaderWidgets()`,
  `getRecordHeaderWidgets()` and their footer twins), on content and block types, settings, account, maintenance,
  themes and theme settings; a module adds them with `Hata::widgets($target)` and `WidgetEntry`. Maintenance and
  theme settings use the shared page header.
- **The site's own admin CSS**: `hata:install` writes `resources/css/admin.css`, adds it to `vite.config.js` and the
  new provider registers it (below). A site installed before v0.27.0 runs `php artisan hata:install` again: the CSS
  file and the Vite input are added, and since its provider is its own, the line
  `Hata::assets()->add('build', ['resources/css/admin.css']);` is printed to add to `HataProvider::boot()`. Then
  `npm run build`.
- **Lists**: columns flow when the first is plain text, and later plain-text columns are capped otherwise, with the
  whole value as tooltip ([resources](resources.md), "Widths"). A form's header Save shows a busy state while saving.
- **`AdminAssets`**: an entry that is not built (no manifest, or a manifest without it) no longer answers 500: it is
  left out, logged once an hour, and named in an HTML comment with `app.debug`.
- **`Form::statePath()`** / `getStatePath()` (Filament's names, `data` by default) and `FormPlace::DashboardFilters`
  ([forms](forms.md)).

### What changed for v0.26.0 (blocks on the resource engine, drag to reorder)

Nothing to migrate and nothing stored changes shape. Republish the assets (`php artisan vendor:publish
--tag=hata-assets --force`): the drag is a new lazy chunk. Decision 114.

New, for any site ([resources](resources.md), "Resources in clusters" and "Resource groups";
[hata-pages](hata-pages.md); [forms](forms.md), "Reordering rows"; [admin-extensions](admin-extensions.md), "Drag to
reorder"):

- **Resources in clusters**: `Resource::cluster()` and `slug()` put a resource's list and forms under a cluster of
  Hata pages (`<admin>/<cluster>/<slug>`, `admin.<cluster>.<slug>.index|create|edit`), a tab beside its pages;
  `activatesClusterMenu()` lights the cluster's entry elsewhere; a replaced page shows the tab bar with
  `ShowsResourceCluster`.
- **Resource groups**: `Hata\Resources\ResourceGroup`, one list over several resources of one model, each record acted
  on through its member (`Resource::recordResource()`); `Resource::createLabel()`, `isGroup()`.
- **Filters**: `persistsOnClear()` and `rowsOnly()` on a resource's filter (`TableFilter::$persistsOnClear`,
  `$rowsOnly`).
- **`Page::permission()` may return a `Closure(HataUser): bool`**, which decides alone (a super admin too).
- **Drag to reorder** everywhere an order is kept: `Repeater`, `Builder` and relationship `Repeater` rows drag by a
  handle (`reorderable()`, on by default, Filament's name; `reorderable(false)` draws neither the handle nor up and
  down), the Positions page drags its blocks, the menu editor runs on the same core. `HasRows`' move to a place (the `reorder` row action since v0.30.0),
  `ReorderBlockPlacements::moveTo()`. A module's flat list uses the Alpine data `sortableRows`, its tree
  `sortableTree` (drop: `action(id, parent, position)`), with the partials `hata::partials.admin.sortable.templates`
  and `.handle`.
- **`AdminMenuItem::$current`** adds to the route match (or) instead of replacing it.
- **Empty state of a list**: `emptyStateHeading()`, `emptyStateDescription()`, `emptyStateIcon()` on `Resource` and
  `Page` (Filament's names; [resources](resources.md), "Empty state"); All blocks says "No blocks yet" with them (new
  keys `hata::blocks.list.empty_state.heading`, `.description`).
- **The built-in menu's depth in config**: `hata.content.menu_depth` (3 by default) sets the Menu block's depth; a
  subclass's `maxDepth()` still wins. Republish or copy the key into a site's `config/hata.php` to change it.
- **A browser suite** for drag and the keyboard (`tests/Browser`, Pest's browser plugin and Playwright), outside the
  default run and run locally before a release (not in CI, decision 116); dev dependencies `pestphp/pest-plugin-browser` and `playwright` (npm).
- **Undo on Positions**: after a move a bar offers Undo for the last move, refused once the position changed
  (`ReorderBlockPlacements::undo()`; `handle()` and `moveTo()` now return `{from, to, order}`). New keys
  `hata::blocks.positions.moved`, `undo`, `undone`, `undo_stale`.
- **The keyboard and screen readers in every drag list**: on a focused handle the arrows move the item (right and
  left change a tree item's level), Enter or Space drops it, Escape puts it back; a live region says each step
  ([admin-extensions](admin-extensions.md), "Drag to reorder"); Enter or Space on a handle takes the item up. New keys
  `hata::common.sortable.*` (11).
- **A menu too deep for its position in another language** refuses the position change, naming the language; a form
  left open is checked against the position stored at save. Block views get `$menuDepth`, and Hata's menu view draws no
  deeper. New key `hata::content.form.menu.too_deep_translation`.
- **A theme's menu depth per position**: `positions.<key>` may be `['label' => …, 'menuDepth' => n]`; a menu block's
  editor and save hold to the lower of the field's and the position's depth, flagging deeper items
  ([themes](themes.md), "A position's menu depth"). New keys `hata::content.form.menu.theme_depth`,
  `too_deep_for_position`, `too_deep_item`.
- **Menu depth per field**: `MenuItems::maxDepth(int|Closure)`, 1 (a flat list) or more, three unless set, no upper
  limit ([forms](forms.md), "MenuItems"); the shipped Menu block takes it from a subclass's `maxDepth()`. The editor
  indents by `--sort-indent`, which shrinks for a deep tree or a narrow column; a module's tree may set it too.

**Breaking**, with no alias (no site depends on them yet):

- **Addresses.** The Blocks screen is a cluster: `/admin/blocks` redirects (`admin.clusters.blocks`) to All blocks at
  `/admin/blocks/all` (`admin.blocks.all.index`) or to Positions at `/admin/blocks/positions` (now
  `admin.pages.block-positions`). The routes `admin.blocks` and `admin.blocks.positions` are gone. The Type filter is
  `?filter[type]=<key>` (was `?type=<key>`), the Position filter `?filter[position]=` (was `?position=`). A block
  type's `content/<type>` still redirects there.
- **All blocks remembers its language like every list** (`content.@blocks.locale`, opening on "All languages"; was
  `content.list_locale`). Its data-test hooks are the shared list's (`create-record*`, `list-filter-type`,
  `list-filter-position`, `row-action-<key>-<id>`, `cluster-tab-*`).
- **Removed classes and views**: `Hata\Livewire\Admin\BlockListPage` (and `livewire/admin/blocks/index`),
  `Hata\Livewire\Admin\BlockPositionsPage` (now `Hata\Content\Pages\BlockPositionsPage`, view
  `hata::admin.blocks.positions`), `Hata\Livewire\Admin\Concerns\ListsEntries`, `Hata\Support\Content\EntryListQuery`,
  the actions `Hata\Actions\Content\TrashEntry`, `RestoreEntry`, `DeleteEntry`, `EmptyEntryTrash`, `BulkEntries`,
  `SetEntryStatus` and `PruneEntryTrash` (use `DeleteRecord`, `RestoreRecord`, `ForceDeleteRecord`,
  `EmptyRecordTrash`, `SetRecordStatus`, `PruneRecordTrash`), the partials `content/list-tabs`, `list-table`,
  `list-dialogs`, `blocks/tabs` and `blocks/create`, `ContentServiceProvider::BLOCKS_ORDER`.
- **Removed command**: `hata:content-prune-trash` and its schedule line: `hata:resources-prune-trash` prunes block
  types too. Remove it from a site's own schedule or cron if it was named there.
- **Removed translation keys** (58 per language), the old list's: in `hata::content.list` the lines of the search,
  the language select, the row actions, the bulk bar, the trash and delete dialogs, the status toasts and the empty
  states (`search`, `locale`, `locale_all`, `off`, `actions.*`, `bulk.*`, `trash.*`, `delete.*`, `status.*`,
  `restored`, `empty_tab.*`, `no_results.*`, `empty_trash.*`), the old trash refusal `hata::content.entry.trashed`,
  the unused `hata::content.list.tabs.*` (5), `hata::content.list.columns.actions` and `hata::common.bulk.select_all`,
  `hata::blocks.list.description`, `.create_other`, `.empty.*`, `hata::blocks.positions.title` and
  `hata::common.actions.edit`. New: `hata::blocks.model`, `hata::blocks.list.refused`, `hata::blocks.positions.drag`,
  `hata::resources.list.create_other`, `hata::content.form.menu.hint_flat`; `hata::blocks.list.empty_scope*` now name the Position filter only. A site's
  override of a removed line in `lang/vendor/hata` is unused.
- **`MenuItems::MAX_DEPTH` is `MenuItems::DEFAULT_MAX_DEPTH`**, and the field's own depth is `getMaxDepth()`;
  `MenuItems::rows()` takes the depth as its third argument. `hata::content.form.menu.too_deep` is a plural line
  (`one level only|at most :depth levels`; Ukrainian in three forms): a site's override in `lang/vendor/hata` needs
  the same forms.
- **Reserved keys**: `blocks` is Hata's own (All blocks): a content type, a resource or a cluster keyed `blocks` is
  refused by `ContentTypes::register()`, `Resources::register()`, `hata:content-type`, `hata:resource` and
  `hata:cluster`. A cluster holding a resource may not be keyed `pages` or `clusters`, and `hata:cluster` refuses
  both. `Pages::RESERVED` no longer lists `blocks` (it is the locked cluster's key).
- **The menu editor's Alpine API and the drag's templates.** `menuItems()` runs on the shared drag: `start()` is
  `dragStart()`, `cancel()` is `dragCancel()`, and the dashed place and the ghost are
  `hata::partials.admin.sortable.templates` (the handle `hata::partials.admin.sortable.handle`). A site's override of
  the views `partials/admin/content/fields/menu-items`, `partials/admin/content/fields/rows`,
  `partials/admin/resources/fields/has-many-rows` or `partials/admin/blocks/position-row` must be copied anew.
- **Livewire names** `hata::admin.blocks.index` and `hata::admin.blocks.positions` are gone (All blocks is
  `hata::admin.resources.index`, Positions a Hata page).
- **All blocks' columns** on `content.@blocks`: `type` moved to order 12 (was 3) and shows while the list holds more
  than one type (was: while no type is chosen); `position` moved to order 14 (was 5). A site's column ordered between
  them moves relative to them.
- **Positions' content width** is remembered under `pages.block-positions` (was `blocks`): a width chosen before
  resets once.
- **`AdminMenuItem::$current` is additive**: it is or'ed with the route match, so an item that used it to narrow its
  highlight now lights on its route as well.
- **Behaviour**: Publish and Unpublish (`SetRecordStatus`) are refused for every resource whose `publishesInForm()` is
  false (a term among them), where `SetEntryStatus` kept a term quietly; "Empty the trash" on All blocks is hidden while searching, as on every list.

### What changed for v0.25.0 (the `Builder` field, rows with rich text)

Nothing to migrate and nothing stored changes shape. New: `Hata\Forms\Components\Builder` with
`Builder\Block` (a field of blocks of kinds declared in code, [forms](forms.md), "Builder"), drawn in a theme by
`@hataBuilder($entry, 'content')` / `Hata::builder()` through `builder/<field>/<type>.blade.php`, else
`builder/<type>.blade.php` ([themes](themes.md), "Builder blocks in a theme"). A `Repeater` takes a `RichEditor` among
its row fields and gains `collapsible()` (on by default), `collapsed()`, `cloneable()`, `itemLabel()`, `minItems()` and
`searchable()`. **Breaking**, with no alias, for a site's own code only: a form component's row actions are
`addRow()`, `removeRow()`, `moveRow()`, `cloneRow()` and `toggleRow()`, taking the list's path (they were
`addRepeaterRow()`, `removeRepeaterRow()`, `moveRepeaterRow()` with a field's name; the trait is
`Hata\Livewire\Admin\Concerns\HasRows`); a field's own class overrides `canSitIn(RowPlace $place)` instead of
`canBeNested()`, and `problemInRow()` takes the place; a site's own field view that drew rows includes
`partials/admin/content/fields/rows`; the rows' texts moved from `hata::content.form.repeater.*` to
`hata::content.form.rows.*`; `maxItems()`/`minItems()` throw for a value they used to coerce. Republish the assets
(`php artisan vendor:publish --tag=hata-assets --force`). Decision 113.

### What changed for v0.24.0 (the home page type, content-type layout)

Run `php artisan migrate`: migration `remove_home_page_setting` deletes the stored `home_page` setting (where there was one it also moves the sitemap's Last-Modified marker, `sitemap_changed_at`, and forgets the cached settings). **Breaking**,
with no alias: the home page is no longer a pages record chosen in Site settings but a record of the built-in content
type `Hata\Content\Types\HomeType` (key `home`, menu item "Home page"), one per content language; the setting
`hata.content.home_page`, its Site settings field, the pages' "Home page" badge and card and the 301 from the chosen
page's address are gone, and the page that was the home is an ordinary page again (copy its text into the home
record). A theme's `home.blade.php` reads `$record` (the home record or `null`) instead of `$entry`. `hata.content.home`
(default `HomeType::class`) takes a site's subclass (`php artisan hata:home` writes one) or `null`. Roles: the editor
role gets `home.view` and `home.edit`: `hata:permissions-sync` only creates the permissions, so run
`php artisan db:seed --class='Hata\Database\Seeders\HataSeeder' --force` (it syncs the permissions, then the role
seeder adds the system roles' missing defaults and never revokes; or `php artisan db:seed --force` when the site's
`DatabaseSeeder` calls `HataSeeder`), or grant them on the Roles page. A home record's `url()`/`publicUrl()` is the
home address of its language. `ContentType::fields()` may hold
`Section`s and `Tabs`, and its fields take `aside()`, `columnSpan()`, `hidden()`/`visible()`, `visibleJs()`, the
state hooks and `afterStateUpdatedJs()`; a field may not be named `fields`, `shared`, like a field of the common form (`ContentType::FORM_KEYS`) or `terms_<key>`. `Section`, `Tabs` and `Tab`
implement `Hata\Forms\Components\Contracts\Container`; `Form::fieldsOf()`, `Form::groupsOf()` and `Form::narrow()`
are gone (use `Hata\Forms\Schema`). New resource seams: `allowsTranslationRegrouping()`, `formBackLabel()` may return
null; content type seams `permissionActions()`, `removesRecords()`, `hasTemplates()`. Section cards in the main and
side columns have their frame again (lost since v0.15.0). **Home templates moved** (breaking, no alias): the home
record's templates are now the theme's `home/<key>.blade.php` files, listed in the home form without a manifest entry;
`templates/` entries (also with `types => ['home']`) are no longer offered for or drawn on the home, so move a home
variant from `templates/home-promo.blade.php` to `home/promo.blade.php` and store the new key. A language whose home
is not public draws `home/unpublished/<key>.blade.php` (`HomeType::unpublishedTemplate($locale)`), then
`home/unpublished/default.blade.php`, then `home.blade.php`. Decision 112.

### What changed for v0.23.0 (content's addresses on the resource address engine)

Run `php artisan migrate`: migration `merge_entry_redirects_into_resource_redirects` moves every `entry_redirects` row
into `resource_redirects` (`resource` = the type's key, `record_key` = the entry's id) and drops `entry_redirects` (a row
`resource_redirects` already holds at the same address is kept); its `down()` moves them back. Pages and posts are now public resources of `entries` ([resources](resources.md), "Public
pages: declaring"; [content](content.md), "Slugs, paths and redirects"): every Eloquent save of an entry builds its
slug and path (an empty slug from the title), moves its descendants and stores redirects, as for a resource; a block
keeps an internal slug. `php artisan hata:resources-paths` builds content types' paths too. **Breaking**, with no
alias: `Hata\Support\Content\EntryPaths`, `Hata\Rules\EntrySlug` (use `ResourceSlug`), `Hata\Models\EntryRedirect`
(use `ResourceRedirect`), `Hata\Resources\RecordAddress`, `Resource::addressWriter()` (use `hasPublicPages()` and
`ResourcePaths`) and the `hata::content.slug.*` messages (now `hata::resources.form.slug.*`) are gone. Content types'
trash is pruned by `hata:resources-prune-trash`; `hata:content-prune-trash` prunes block types only (until roadmap
item 7; removed in v0.26.0, which prunes them with the resources). A reserved name is refused at the first level below a type's base too, and a page and a root record share
one address space at the root. **After upgrading, run `php artisan hata:content-check`**: before v0.23.0 two content
types at the root could each hold `/about`; the command lists every address at the root held by more than one root
owner in a language (and fails then), and only the earliest registered answers it now, so change the slug of every
record but one. Saves at a root with more than one owner take a short cache lock (`RootPathLock`, on the default cache
store, which must be shared by web, queue and CLI as for media).

The public side is one source too (decision 111): `ResourceSource` (key `resources`, order 0) answers every content
type and resource, and `ResourcePage` draws every page. **Breaking**, with no alias: `Hata\Support\Content\ContentSource`
and `Hata\Support\Content\EntryPage` are gone, `Hata::publicSources()->find('content')` finds nothing, and
`Hata\Events\PublicPageResolved` for a content page carries `sourceKey` `resources` and a `ResourceRecord` wrapping the
`Entry` (the hook targets `content.*` and the theme's view names do not change). New: any resource may live at the
site's root (`PublicAddress::root()`, one address space with the pages); a theme's block positions show on resource
pages; a content type may override `publicAddress()` (every address of its records follows it:
`ContentType::publicBase()`), `publicViewData()`, `publicMeta()`, `publicListViewData()` and `getPublicPages()`;
a site's own `Route::get('/')` wins over Hata's home (the other languages' homes stay Hata's, and the chosen page keeps
its own address in the language whose `/` the site holds), and without it `/` is the chosen page, the theme's `home.blade.php`, or Hata's plain home or introduction.

### What changed for v0.22.0 (Ukrainian slugs by KMU 2010)

No migration; saved slugs stay as they are. A **new** slug is made in its record's language: Ukrainian by Ukraine's
passport standard (KMU 2010: `Жовта хата` → `zhovta-khata`, was `zovta-xata`), other languages by Laravel's
`Str::slug()` rules for that language (German `Müller` → `mueller`). Media file names stay Ukrainian, now by KMU 2010.
New: `config/hata.php` → `content.transliterators` (a code, or `*`, to a
`Hata\Contracts\Transliterator` class; null for Laravel's rules), `Slugs::from($text, $locale = null)`,
`EntryPaths::slugFrom($title, $locale = null)` (gone in v0.23.0; [content](content.md), "Slugs, paths and redirects"; decision 110). A
`slugFor()` override that calls `Str::slug()` itself keeps its own rule; call `Slugs::from()` with the record's language
to follow the site's.

### What changed for v0.21.0 (Filament 5 state and lifecycle hooks)

No migration. **Breaking:** a resource's `saving()`, `saved()` and `deleting()` are gone, with no alias: rename them to
`beforeCreate()`/`beforeSave()`, `afterCreate()`/`afterSave()` and `beforeDelete()` (same arguments; a hook that served
both operations is a private method called from both). New on `Resource`: `beforeFill()`, `afterFill()`,
`mutateFormDataBeforeFill/Create/Save()`, `beforeValidate()`, `afterValidate()`, `afterDelete()`, `afterCommit()`
([resources](resources.md), "Lifecycle hooks"). New on fields: `live()`, `afterStateUpdated()`, `afterStateHydrated()`,
`beforeStateDehydrated()` with `Hata\Forms\Get`/`Set` ([forms](forms.md)).

### What changed for v0.20.0 (content types on the resource engine)

Run `php artisan migrate`: two migrations move each group's shared values to every record of it (`entries.shared`)
and rename the media usage field of a record's image (`image` → `image_id`). Both have a working `down()`.

- **A content type is a resource** (decision 108): `ContentType extends Resource`. Rename in a site's types and
  themes: `label()` → `modelLabel()`, `pluralLabel()` → `pluralModelLabel()`, `icon()` → `navigationIcon()`
  (`content_type('posts')?->pluralModelLabel()` in a theme). Every resource hook (columns, filters, record actions,
  form cards, `saving()`, `saved()`, `deletionDenial()` …) now works on a content type.
- **Saving content from code** goes through the resource actions: `SaveRecord` (the `slug` in `address:`, the
  status, date and `author_id` in `publication:`, an `author_id` left out keeping a saved record's author and making
  the actor a new one's, a translation through `NewTranslation`), `DeleteRecord`, `RestoreRecord`,
  `ForceDeleteRecord`, `SetRecordStatus`, `LinkTranslation` and `UnlinkTranslation` of `Hata\Actions\Resources`.
  `CreateEntry`, `UpdateEntry`, `EntryWriter`, `LinkTranslations` and content's `UnlinkTranslation` are gone; the
  Entry trash actions serve the Blocks list only until roadmap item 7 (removed in v0.26.0).
- **The admin pages**: the addresses and route names are unchanged; the route parameters are `{resource}` and
  `{record}` (were `{type}` and `{entry}`), so build links with `getUrl()`. `EntryListPage`, `EntryFormPage` and
  `EntryEditPage` are gone. Validation errors are keyed `data.*`, `publication.*`, `address.slug` and `locale`;
  the browser events are `record-saved` and `record-form-invalid` (were `entry-saved`, `entry-form-invalid`).
- **Changes for existing resources**: a resource whose records form a tree (`treeRelation()`) gets the tree order
  in its list, and its trash takes a record's subtree and brings it back together; a translatable resource's list
  opens on "All languages" until a language is chosen.
- **New for every resource**: fields in a JSON column (`shared.price`), `afterStateUpdatedJs()` (Filament 5),
  the `SeoPreview` field, `getTableSelect()` (the columns a list reads), `applyDefaultSort()`, `isAvailable()`,
  `targets()`, moving a record to another language, `TextColumn::description()` (Filament's: a muted line under or
  above the value).
- **The public address in the admin**: a resource with public pages shows each record's address under its list's
  first text column (turn it off with `->description(null)` on that column), and its form draws the address as a
  field right under the title instead of the side Address card; `Resource::addressPlacement()` returning `'aside'`
  keeps the card in the side column.
- The `hata::content.form.*` lines of the old form are gone; a site that overrode them can delete its lines.
- **The terms column of a content list is one column per taxonomy**: `terms_<taxonomy>` (`terms_categories`,
  `terms_tags`) on `content.@records`, each headed by its taxonomy's name, in place of the one `taxonomies` column
  ("Categories / Tags"). A site that removed or changed `taxonomies` names the new keys; the view
  `partials/admin/lists/columns/content/taxonomies` is now `…/content/terms` (given `record` and `taxonomy`), and the
  line `hata::content.list.columns.taxonomies` is gone.
- **`Hata\Resources\RecordAddress`** has a new method, `pathIndex(Resource $resource): array` (the columns of the
  unique index that holds the path); a site's own address writer adds it.

### What changed for v0.19.0 (panels)

A site with only the admin needs nothing: `/admin`, `admin.*` and `Hata::menu()` etc. are unchanged. For code that
touched the engine:

- New: `Hata\Panels\{Panel, PanelProvider, AdminPanelProvider, Panels, CurrentPanel, PanelPath, PanelRoutes}`,
  `Hata\Panels\Concerns\InteractsWithPanel`, middleware `ServePanel`, gate `hata.panel`, config key `hata.panels`
  (the admin's provider first), `hata:panel` ([panels](panels.md)). `Hata::panel()`, `panels()`, `currentPanel()`.
- `Hata\Support\Admin\AdminPath` is removed: `Hata\Panels\PanelPath::configured()` / `resolve($path, $panelId)`.
- `Resource::getUrl()`, `routeName()`, `hasPage()`, `PageEntry::route()` and `Cluster::routeName()` take an
  optional panel; with none, the current panel when the class appears in it, else the first panel it appears in.
  `getUrl()` throws `LogicException` for a resource that is not registered (it used to build an admin address).
- Records the engine reaches go through `Resource::recordQuery()` / `Page::recordQuery()`; a site keeps overriding
  `getEloquentQuery()`.
- `Resources::register()` / `Pages::add()` of a class already registered adds a panel instead of throwing; they
  take the panel id (default `admin`). `Resources::in()`, `panelsOf()`, `Pages::in()`, `panelsOf()`.
- `Page::allows()` and `Cluster::requiresAdminAccess()` check access to the page's panel (`hata.panel`); for the
  admin that is `admin.access` as before.
- The layout reads the chrome panel (`Panels::chromeFor()`): the account pages show the first panel the user may
  enter, and a user with no panel sees the site's brand and no menu (before: the admin's chrome, empty).
- Routes registered in `app()->booted()` moved from `routes/admin.php` into `PanelRoutes`; Hata's own admin routes
  stay in `routes/admin.php` and gain `ServePanel:admin`.

### What changed for v0.18.0 (account pages as a cluster of Pages)

Breaking for code that touched the old account pages; a site that only installs Hata needs nothing:

- The account pages are Pages of the cluster `Hata\Pages\AccountCluster` (key `account`, path `settings`, open to
  every signed-in user): `Hata\Livewire\Account\{ProfilePage,LanguagePage,SecurityPage,AppearancePage}` at the same
  addresses `/settings/{profile,language,security,appearance}`; `/settings` redirects to the first. Route names
  `profile.edit`, `language.edit`, `security.edit`, `appearance.edit` → `account.profile`, `account.language`,
  `account.security`, `account.appearance`, with no aliases. `routes/settings.php` is gone; the passkey well-known
  route is in `routes/web.php` and points at `account.security`.
- Removed: the Blade component `<x-hata::settings.layout>`, the partial `hata::partials.settings-heading`, the SFCs
  `hata::settings.{profile,language,security,appearance}` (a site's override of them in `resources/views/vendor/hata`
  stops applying; the delete-account, two-factor and recovery-code components stay). Removed translation keys:
  `hata::settings.description`, `settings.profile.title`, `settings.profile.heading`, `settings.language.title`,
  `settings.language.heading`, `settings.appearance.title`, `settings.appearance.heading`, `settings.security.title`.
  New key: `settings.profile.section`.
- Every `Hata\Pages\Page` now uses `HasFormExtensions`: the public property `$extensions` and the computed
  `formCards` and `formCardContext` are taken, so a site page that defines those names clashes. `Page::formUrl()`
  follows the page's registered route (`account.<slug>` for a page of an own-path cluster).
- New API: `Cluster::path()`, `Cluster::requiresAdminAccess()`, `Page::routeMiddleware()`, `Page::formCardTarget()`
  (with `formCardRecord()`), `TextInput::autocomplete()` ([hata-pages](hata-pages.md), [forms](forms.md)).
- New config key `hata.account.profile_page` (default `Hata\Livewire\Account\ProfilePage`): a site's subclass of the
  Profile page. The Profile page saves through `SaveRecord` (an internal resource of the user model), with the form
  cards in its transaction ([account](account.md)).

### What changed for v0.17.0 (site settings as a cluster of pages)

Breaking for code that touched the old settings page; a site that only installs Hata needs nothing (decision 105):

- Site settings are the cluster `Hata\Pages\SettingsCluster` (`/admin/settings` redirects to the first tab the user may
  open) and seven pages at `/admin/settings/<slug>` (`site`, `languages`, `content-types`, `access`, `mail`,
  `appearance`, `media`), routes `admin.pages.<key>-settings` (`admin.pages.site-settings`, ...). The route
  `admin.settings.edit`, `?tab=<key>` and its aliases (`general`, `logo`, `colors`) are gone, with no redirects.
- Removed: `Hata::settings()`, `Hata\Support\Admin\SettingsSections` and `SettingsSection`, `SettingsSectionPage`,
  `AuthorizesSettingsSection`, the Blade component `<x-hata::admin.settings-section>`, the SFC shell and sections
  under `livewire/admin/settings`. A module that added a section now adds a `Hata\Pages\SettingsPage` ("Adding a
  settings section" below); Hata's own tabs are changed through the pages registry (`Hata::pages()->remove('mail-settings')`,
  `modify()`).
- The page state is `data.<key>` (it was `values.<key>`); the SMTP/S3/custom-colour fields show and hide with
  `visibleJs()` instead of a request.
- New form pieces: `Radio`, `Slider`, `Section::description()`, `visibleJs()`/`hiddenJs()`, `Select::getSearchResultsUsing()`,
  `Textarea::recommendedLength()` ([forms](forms.md)).

### What changed for v0.16.0 (users as a resource)

- The users pages are Hata's core resource `Hata\Resources\UserResource` on the generic resource pages
  (`hata::admin.resources.index|create|edit`); the addresses and route names (`admin.users.*`) are unchanged.
  `hata::admin.users.*`, `Hata\Livewire\Forms\UserForm`, `partials/admin/user-form` and
  `partials/admin/lists/columns/users/*` are gone; a site that overrode one of those views moves to a subclass of
  `UserResource` named in `config/hata.php` → `users.resource`.
- The extension target `users` is now `resources.users` (`Hata::columns('resources.users')`, and the same for
  `filters()`, `rowActions` (now `recordActions()`), `bulkActions()` and `formCards()`); `users` is refused as a target. Entries on
  `resources.*` reach the users list and form too, and the users list has Hata's bulk Delete.
- The user form's fields are `data.*` (was `form.*`); create redirects to the new user's edit page, edit stays.
- A user the actor may view but not edit (no `users.edit`, a super admin seen by a non-super-admin, or a user with a
  permission the actor lacks: rule 8) opens read-only, with "View" in the list (Hata's row action `show`), instead of a
  403. A non-super-admin may no longer remove a role they could not assign (`cannot_remove_role`).
- The user model must have an auto-incrementing integer key; any other is refused at boot (in development, the test suite and any Artisan command), naming `hata.users.resource`.
- Forms: `TextInput::password()` writes only what was typed unless `dehydrated()` says otherwise; `unique()` checks the
  value as it is stored (after `dehydrateStateUsing()`); a `required()` closure is drawn as resolved; a `CheckboxList`
  keeps its disabled options as stored on a resource's and a page's form (a page form's from its last `fill()`;
  `disableOptionWhen()` is refused in a content type and a theme setting), takes option groups
  (nested `options()`), "Select all"/"Clear all" touch only enabled options (a server call, no longer
  `flux:checkbox.all`), and caps the values at the options' count. `Field::formatStateUsing()` is new.
- The roles pages are Hata's core resource `Hata\Resources\RoleResource` the same way (addresses and route names
  `admin.roles.*` unchanged; config `roles.resource` names a subclass). `hata::admin.roles.*`,
  `Hata\Livewire\Admin\RoleFormPage`, `Hata\Livewire\Forms\RoleForm` and `partials/admin/permission-matrix` are gone;
  the role form's fields are `data.*`, the roles are listed by `id` (system first, as seeded), and the extension target
  is `resources.roles`. `CreateRole`/`UpdateRole`/`DeleteRole` keep their signatures and run through
  `SaveRecord`/`DeleteRecord`. A role's technical name left empty is made from its label on save (was: filled in as the
  label was typed).
- `Field::hidden()` / `visible()` (a bool or a closure given `$record`, `$operation`, `$context`): a hidden field is
  neither drawn, validated nor written; resources and page forms only. The user form shows "Email verified" as a
  toggle on create only and as a line with the date on edit.
- `Resource::deletionDenial()`: a reason the delete dialog shows instead of its confirm button, and `DeleteRecord`
  refuses with.

### What changed for v0.14.0 (the admin on Hata's own API)

Hata's own Themes page is a Hata page (`Hata\Livewire\Admin\ThemesPage extends Hata\Pages\Page`, registered in
`Hata::pages()` before the site's pages): its cards are the shared table's card grid and Settings, Preview and Activate
are record actions. A site may remove it (`Hata::pages()->remove('themes')`) or move its menu item, never change its
permission; no site page can take the key `themes`. The menu item's key is `pages.themes` (was `themes`).
Maintenance is a cluster of three Hata pages the same way (`Hata\Livewire\Admin\Maintenance\{MaintenanceCluster,
MaintenanceActionsPage,MaintenanceJournalPage,MaintenanceLogsPage}`, keys `maintenance-actions|journal|logs`), their
permission `maintenance.run` locked (decision 54). Decision 101.

**New.** A page's table takes records from an array (`records()`, each shown record wrapped in the unsaved model
`Hata\Tables\Record`), any page or resource table is drawn by `{{ $this->table }}`, switches to a card grid with
`contentGrid()` (`Stack`/`Split` arrange a card) and declares record actions with `recordActions()`
(the record actions of that release; `Hata\Actions\Action` since 0.30.0) and row classes with `recordClasses()`; see [hata-pages](hata-pages.md) and
[resources](resources.md). The config gets `panel.card_width` (default `'22rem'`), the card width of a fixed-width grid
(`contentGrid('cards')`); a site's older `config/hata.php` gets it from the defaults, nothing to change.

#### Renamed in 0.15.0

| Old | New |
|---|---|
| a theme's settings page: Save of the open tab only, tabs switched by navigation, state `values.<name>` | one Save over every tab of the shared form, tabs switched in the browser (`?tab=<key>` still opens one), state `data.<name>` (`data.<name>.<locale>`) |
| `ThemeSettings::rules($theme, $names)` (`values.<name>`) | `ThemeSettings::form($theme)->rules()` (`data.<name>`) |
| keys `hata::themes.settings_page.description_tabs`, `.tabs`, `.unsaved.*`, `.in_language` | removed (the shared form's `hata::forms.*`) |
| page `Hata\Livewire\Admin\MaintenancePage`, key `maintenance`, one page with `?tab=actions|journal|logs` | the cluster `Hata\Livewire\Admin\Maintenance\MaintenanceCluster` (key `maintenance`, `/admin/maintenance` redirects to the Actions tab) and three pages: `MaintenanceActionsPage`, `MaintenanceJournalPage`, `MaintenanceLogsPage` |
| route `admin.pages.maintenance` | `admin.clusters.maintenance` (the cluster), `admin.pages.maintenance-actions` (`/admin/maintenance/actions`), `admin.pages.maintenance-journal`, `admin.pages.maintenance-logs` |
| route `admin.pages.maintenance.run` | `admin.pages.maintenance-actions.run` (same address) |
| route `admin.pages.maintenance.logs.chunk` | `admin.pages.maintenance-logs.chunk` (same address) |
| `Hata::pages()->modify('maintenance', …)`, menu item `pages.maintenance` | the cluster's menu entry, key `maintenance`; a page of it by `Hata::pages()->modify('maintenance-actions', …)` |
| view `hata::admin.maintenance.index`, `?tab=` and `?file=` on the one page | views `hata::admin.maintenance.{actions,journal,logs}`; `?file=` on the Logs page only |
| key `hata::maintenance.tabs.*` | kept (the tabs' page titles) |
| `ThemeSettingsPage` methods `openFields()`, `tabs()`, `fieldLabel()`, `optionLabel()`, `languages()`, `editorImages()`, `hasRichText()`, `authorizeThemes()`, `attributeNames()`, `languageLabel()` | removed: the page uses the form core (`InteractsWithForm`, `ThemeSettings::form()`); `themeName()` and `isActive()` stay, protected (the page's view reads them) |
| `flux:navbar`/`flux:navlist` markup of the Blocks tabs, the site settings' sections and the user settings' sub-navigation | `<x-hata::admin.tabs>` (links, `?tab=` and the `data-test` names kept: `blocks-tab-*`, `site-settings-tab-*`, `site-settings-tabs-row`; the user settings' items are `settings-tab-{profile,language,security,appearance}`) |
| none | new commands `hata:cluster {name}` and `hata:page --cluster=`; new `Hata\Pages\Cluster`, `Page::cluster()`, `Page::slug()`, and `Tabs`/`Tab` in `Hata\Forms\Components` |

#### Renamed in 0.14.0

Every old name stops working; update the site's files (a theme's own layout, a link in a view).

| Old | New |
|---|---|
| route `admin.themes.index` | `admin.pages.themes` |
| route `admin.themes.settings` | `admin.pages.themes.settings` |
| route `admin.themes.preview.stop` | `admin.pages.themes.preview.stop` |
| route `admin.themes.preview.start` (`POST admin/themes/preview`, `ThemePreviewController::store`) | removed: Preview is the record action `preview` of the Themes page |
| Livewire component `hata::admin.themes.index` | `Hata\Livewire\Admin\ThemesPage` (view `hata::admin.themes.index`) |
| admin menu item `themes` (`Hata::menu()->modify('themes', …)`) | `pages.themes`, or `Hata::pages()->modify('themes', …)` |
| `ThemesPage::confirmActivate()`, `activate()` | `confirmRowAction('activate', $key)`, `runPendingRowAction()` (`@builtin` for the built-in views) |
| route `admin.maintenance` | `admin.pages.maintenance` |
| route `admin.maintenance.run` | `admin.pages.maintenance.run` |
| route `admin.maintenance.logs.chunk` | `admin.pages.maintenance.logs.chunk` |
| Livewire component `hata::admin.maintenance.index` | `Hata\Livewire\Admin\MaintenancePage` (view `hata::admin.maintenance.index`) |
| admin menu item `maintenance` (`Hata::menu()->modify('maintenance', …)`) | `pages.maintenance`, or `Hata::pages()->modify('maintenance', …)` |
| `Page::$records` (the computed page of `$model`'s records) | `getTableRecords()` (also for `records()`; a page's own view draws `{{ $this->table }}`) |
| `confirmRowAction(string $key, int $id)`, `runRowAction(string $key, int $id)` | `int\|string $id`: a record's key may be a string (an array record's key, a ULID); a list extension that overrides them follows |
| `ResourceFormPage::unlinkTarget()` (public) | protected: the browser could call it and receive a translation's every attribute; a replaced form page calls it from its own code only |
| lang key `hata::navigation.themes` | removed: the menu label is the page's `title()` (`hata::themes.title`) |
| lang key `hata::navigation.maintenance` | removed: the menu label is the page's `title()` (`hata::maintenance.title`) |

### What changed for v0.12.0 (resource translations, publishing and trash)

A site's own models get what content records have: a record per language with the language card and chips, draft,
scheduled and published records, and a trash. Each is switched on per model by a migration line and a trait, and a
resource without them works and costs as before (decision 99; [resources](resources.md), "Translations, publishing
and trash"). No Hata migration and no new permission: run `composer update` as usual.

**New.**

- **Translations** (`$table->translatable()` + `Hata\Resources\Concerns\Translatable`): `locale` and
  `translation_group` on the model's own table, a record per content language. The form's language card (the
  language, the other translations with their state, Choose, Create as an empty form or a copy, Unlink), the chips
  under the title in the form's header and under each row's title in the list, and Hata's language filter `locale`
  (remembered as the language a new record starts in). `shared()` fields (one value for the group, a real column in
  every row), relationship `Select`s between translatable models kept to the record's language, `unique()` within the
  language. The actions `LinkTranslation` and `UnlinkTranslation`; `SaveRecord::handle()` takes a `NewTranslation`.
  Removing a content language is refused while a translatable resource has records in it.
- **An existing table with rows becomes translatable** in a migration of the site: `$table->translatable(nullable:
  true)`, then `Hata\Resources\Translations::fill('products')` (the default content language, a group per row; safe to
  rerun), then the columns made not null ([resources](resources.md) has the three lines).
- **Publishing** (`$table->publishable()` + `Publishable`): `status` and `published_at`, the Publication card, Save
  labelled by what it does (Publish, Schedule, Save draft, Save), the tabs All, Published, Drafts and Scheduled with
  their counts, the column `status`, and Publish and Unpublish in the "⋮" menu and the bulk bar (`SetRecordStatus`,
  `PublishRecord`, `UnpublishRecord`). A user who may only `create` saves drafts. `scopePublic()` and `isPublic()` on
  the model for a site's own pages.
- **A trash** (`$table->softDeletes()` + Laravel's `SoftDeletes`; the refusal of such a model at registration is gone):
  Delete moves a record to the trash, the Trash tab lists it with the day it is deleted for good (`trash_days`,
  content's setting), Restore and Delete for good per row and in bulk, "Empty the trash" (what the tab shows with its
  filters), a trashed record's read-only form with Restore and Delete for good. The actions `RestoreRecord`,
  `ForceDeleteRecord`, `EmptyRecordTrash` and `PruneRecordTrash`; the command `hata:resources-prune-trash`, scheduled
  daily, and a resource's list prunes its own at most once an hour, so no cron is required.
- **A relationship `Select` keeps a value whose record is in the trash**: the stored key passes `exists`, and the name
  is shown marked "in the trash". When it has no record in the form's language, a note says so with a link to create
  one.
- **`Resource::recordTitleAttribute()`** (Filament's `$recordTitleAttribute`): the column of a record's title, which
  `getRecordTitle()`, the chips, the language card and the translation picker read.
- **For a site's own admin views:** `TableFilter` takes a `placeholder` (the empty choice's text);
  `<x-hata::admin.page-header>` has a `below` slot under the title; a list page may override `bulkActionTexts()`, and a
  row action's confirmation may name the record with `:title`; the tab bar is the shared
  `hata::partials.admin.lists.tabs`.

**Changed for content.**

- **A new translation opens as an empty form**: the "+" chip and the language card's Create open the create page
  with the shared values, the parent's and the terms' translations and everything else empty (`Entry::blankFor()`);
  Create is a menu of "Empty form" and "Copy from <language>" (`copy=1`, the former behaviour, `Entry::copyFor()`).
- **A saved draft's Save reads "Save draft"** (it read "Save"), as a new draft's always did, on the header and the bar.
- **The translation picker has one Cancel**, in its footer (the inline one beside a confirmation is gone).
- **The content prune skips a `trash_days` below 1** instead of emptying the trash.

**Changes that may stop a site's code.**

- **The translation partials moved:** `partials/admin/content/translation-chips` and `translations-list` are gone;
  their markup is `partials/admin/translations/chips` and `rows`, drawn from `Hata\Support\Admin\Translations\TranslationSlot`
  lists (`$slots`; content builds them with `Hata\Support\Content\EntryTranslationSlots::for()`). A site that
  overrode the old views in `resources/views/vendor/hata/partials/admin/content/` moves its override to the new names
  and reads `$slots`.
- **`Resource` reserves the final methods `isTranslatable()`, `publishes()` and `trashes()`**, and the method
  `recordTitleAttribute()`: a site's resource that declared a method of one of those names renames it (an override of
  `recordTitleAttribute()` is allowed and changes what names a record).
- **`getRecordTitle()` reads `recordTitleAttribute()`**: the result is the same as before (the form's first text
  field that is not numeric, else `#<key>`) unless a resource overrides the new method.

### What changed for v0.11.0 (forms on Hata pages, searchable selects)

Forms on Hata pages, three field methods, and a long select that searches. Without a real site yet, the renames below
come with no aliases (decisions 96–98).

**New.**

- **A Hata page may declare a form** ([hata-pages](hata-pages.md), "A page with a form"; decision 96): `form(): array`
  (fields and `Section`s, as a resource's), filled in `mount()` with `$this->form->fill($model or $array)` and stored
  by the page's own public `save()` from `$this->form->getState()` (validated, cleaned, `name => stored value`), with
  `$this->form->recordMediaUsages($model, $state)` for a model that uses media. The default view draws it with Save in
  the header, the sticky bar, Ctrl/Cmd+S, the unsaved mark and the leave dialog; a view of its own prints
  `{{ $this->form }}`. The demo's `CompanyProfilePage` is the example.
- **One form core**: `Hata\Forms\Form` with its Livewire side `Hata\Forms\Concerns\InteractsWithForm`, shared by the
  resource form and the page form; the markup is `partials/admin/forms/{form,fields,save-bar,leave-modal}`.
- **`default()`, `placeholder()`, `disabled()`** ([forms](forms.md), "The common field API"; decision 97):
  `default(mixed $state)` (a value in its stored shape, or a `Closure`) fills a resource's create page, a content type's
  new record, a repeater's new row, a page form's missing key and a theme setting while nothing is stored (on the
  public side too: `theme('x')` gives the stored value, else the default, else the call's fallback);
  `placeholder(string $key)` on `TextInput`, `Textarea` and `Select` (where it names the empty choice);
  `disabled(bool|Closure $condition = true)` on a resource's or a page's field (drawn disabled, never validated, never
  taken from the request).
- **`helperText()` on every field kind**, drawn below the input (Filament's place). It used to be drawn only by a
  text `TextInput`, a `Textarea` and a relationship `Select`, under the label; the other kinds ignored it.
- **A theme setting without a label** reads the site's `hata_content.fields.<name>` before Hata's own line.
- **Searchable selects** (decision 98): a `Select` of more than 7 options searches in its dropdown; `searchable()`
  and `searchable(false)` force it on or off. The list's search moved to `searchableInList()`, see "Changes that may
  stop a site's code" below.

**Changes that may stop a site's code.**

- **`Select::searchable()` now means the dropdown search; use `searchableInList()` for the list's search.** A
  `Select` of more than 7 options searches in its dropdown on its own (in the browser: no request, no query);
  `searchable()` forces the search on a shorter one and `searchable(false)` keeps a long one native. The old meaning,
  the select's value kept in the record's search index so the admin list's search finds it, is
  `Select::searchableInList()`; every other field keeps `searchable()` for the index. A site that had
  `Select::make(…)->searchable()` in a resource or a content type for the list's search renames the call to
  `searchableInList()` (decision 98). No alias: there was no real site yet.
- **Field methods are refused where they do not apply** (`Field::problemIn()`, decision 97). They used to be accepted
  and ignored; now a resource refuses `shared()` and `translatable()` (`ResourceRegistrationException` when it
  registers), a content type refuses `aside()`, `unique()` and `disabled()` (`InvalidArgumentException` from
  `ContentTypes::register()`), a theme setting with `aside()`, `unique()`, `searchable()` or `disabled()` marks the
  theme broken (never a failure on a public page), and a repeater's sub-field refuses `aside()`, `disabled()`,
  `unique()` and the search index when `schema()` is called. Each message names the field and ends with the fix:
  `The field [code] of the resource [machines] uses shared(): only a content type's field may (one value for every
  language). Remove shared().`; a row's refusal ends the same way (`… uses aside() (a row has no side column). Remove
  aside().`). Remove the method the message names. The table "Where each method applies" in [forms](forms.md) lists
  every case.
- **`ResourceForm::fill(?Model $record): array` is `stateFor(array|Model|null $stored): array`.** `fill()` is now the
  bound form's (Filament's): it sets the component's `data` and returns the form. A site's code that took the array
  calls `stateFor()`. On a resource page replaced through `getPages()`, the form is `$this->form` (the component's
  `__get`), not `$this->form()`.
- **The form's texts moved from `hata::resources.form.*` to `hata::forms.*`**: `save`, `saved`, `unsaved`,
  `shortcut` and `leave.{title,body,submit,save}`. `new`, `created` and `read_only` stay under
  `hata::resources.form`. A site that overrode those lines in `lang/vendor/hata/<locale>/resources.php` moves them to
  `forms.php`.
- **Every Hata page now reserves the form's members**, form or not (`Hata\Pages\Page` uses
  `Hata\Forms\Concerns\InteractsWithForm`): the properties `public array $data` and `public bool $finished`,
  `$this->form` (answered by `__get`), the methods `form()`, `hasForm()`, `saveAndGo()`, `addRow()`,
  `removeRow()`, `moveRow()`, `cloneRow()`, `toggleRow()` (v0.25.0; until then `addRepeaterRow()`, `removeRepeaterRow()`,
  `moveRepeaterRow()`), the property `foldedRows`, `fieldReadOnly()`, `formGroups()`, `richTextNames()`, `formLocale()`,
  the hooks `mountInteractsWithForm()` and `renderingInteractsWithForm()`, and the computed `editorImages` and
  `readOnlyMedia`. What a site does:
  - a 0.10 page that declared its own `$data` (untyped, or of another type) stops loading, since PHP refuses the
    redeclared type: rename the property;
  - a page with its own `form()` method now declares the page's form with it (a page whose `form()` holds a field
    must have a public `save()`): rename the method, unless it is meant as the page's form;
  - a page that defined any other name above renames it;
  - a resource page replaced through `getPages()` that called `parent::rendering()` breaks:
    `ResourceFormPage::rendering()` is gone, its work is the trait's `renderingInteractsWithForm()`, which Livewire
    calls on its own: remove the call.
- **The Alpine component `resourceForm` is `adminForm`** (resource and page forms alike). A view of a site's own that
  used `x-data="resourceForm(…)"` renames it.

**Fixes.**

- **"Save and go" shows the save's toast, its heading included**, for a resource and for a page whose `save()` sends
  a toast: the server stores the form and sends the browser event `form-leave` with the checked address, the
  toast shows on the form's page, and `adminForm` navigates (the toast stays through it). In 0.10, a
  resource's "Save and go" redirected from the server, and its toast was lost on the page Livewire had prefetched
  when the sidebar link was pressed.
- **A theme's settings show a field's error once**: the card's own `values` error no longer repeats the fields'.
- **An empty colour field shows an empty swatch** (a struck-through square over a white picker), not black, and the
  browser no longer warns about a value that is not `#rrggbb`.
- **Disabled fields look disabled**: a disabled text input, textarea or select (and a read-only rich text box or
  colour swatch) gets a muted background, a flat border and muted text in both modes.
- **"Save and go" refuses an address a browser would rewrite**: `localUrl()` takes an address as this site's only when
  it holds no control character and no backslash (a browser drops a tab or a line break, so `/\t/evil.test` would be
  `//evil.test`, and reads `\` as `/`); any other address goes back to the form's own page.

### What changed for v0.9.0 (resources, Hata pages, names under hata)

Two new features and one rename of everything a site sees. Hata had no real site yet, so the rename comes **without
aliases**: a site on 0.8 updates its own files by the table below (decisions 91 and 94). The fields, columns, filters
and the resource and page methods take Filament's names where they mean the same, so a developer who knows Filament
finds them where expected (decision 94).

**New.**

- **Resources** ([resources](resources.md)): a site's own Eloquent models in the admin, with a list, a form, a menu
  item and four permissions, written with `php artisan hata:resource` into `app/Hata/Resources` and listed in
  `config/hata.php` → `resources`. A module registers its own with `Hata::resources()->register()` in `boot()`.
- **Hata pages** ([hata-pages](hata-pages.md)): admin pages that are not a model's form (a report, a tool), written
  with `php artisan hata:page` into `app/Hata/Pages` and listed in `config/hata.php` → `pages`; a module adds its own
  with `Hata::pages()->add()`.
- **Information cards and the `Placeholder` field**: `FormCard::info()` (a card that only shows a view), the form area
  `top`, and `Hata\Forms\Components\Placeholder` (information among a form's fields) ([admin-extensions](admin-extensions.md), "Form cards";
  [content](content.md), "Fields").
- **Field additions**: `rules()`, `aside()`, `unique()`, `TextInput::numeric()` and `integer()`, a site's own field
  view, `Field::holdsValue()`; for resources a relationship `Select` and a relationship `Repeater`, and `Section`.
- **The admin menu** has a new group, **Data** (key `data`, order 700), shown only when a resource or a page is in it.
- **Content width and alignment** of every admin page's central area (header, table or form): the panel's
  `hata.panel.max_content_width` and `hata.panel.content_alignment`, a resource's, a content type's or a page's
  `maxContentWidth()` and `contentAlignment()`, and a toggle in each page header that switches left, center and full
  in the browser ([admin-extensions](admin-extensions.md), "Content width and alignment"; decision 93).
- **New commands**: `hata:resource`, `hata:page`, `hata:resources-reindex-search`; the maintenance page has the action
  "Rebuild the data search index".
- No new migration. Run `php artisan hata:permissions-sync` after adding a resource or a page.
- **A config published before 0.9** has no `resources` and no `pages` keys. Add them at the top level of
  `config/hata.php` (`'resources' => [],` and `'pages' => [],`); otherwise `hata:resource` and `hata:page` leave the
  file alone and print the lines to add by hand.

#### Renamed in 0.9.0

Every old name stops working; update the site's files.

| Old | New |
|---|---|
| `make:content-type`, `make:theme`, `make:dashboard-widget` | `hata:content-type`, `hata:theme`, `hata:dashboard-widget` |
| `admin:create` | `hata:admin-create` |
| `content:check`, `content:prune-trash`, `content:reindex-search` | `hata:content-check`, `hata:content-prune-trash`, `hata:content-reindex-search` |
| `media:optimize`, `media:move-disk`, `media:prune-deleted` | `hata:media-optimize`, `hata:media-move-disk`, `hata:media-prune-deleted` |
| `permissions:sync`, `themes:link` | `hata:permissions-sync`, `hata:themes-link` |
| `make:resource`, `make:hata-resource`, `make:admin-page`, `hata:admin-page` (named in plans, never shipped) | `hata:resource`, `hata:page` |
| `Hata\Admin::menu()` and the other static methods (`Admin::…`) | `Hata\Hata::menu()` (`Hata::…`); `Hata\Admin` is removed |
| `app/Providers/HataAdminServiceProvider.php` (`App\Providers\HataAdminServiceProvider`) | `app/Providers/HataProvider.php` (`App\Providers\HataProvider`); rename the file, the class and its line in `bootstrap/providers.php` |
| `Hata\Contracts\AdminUser`, `Hata\Models\Concerns\IsAdminUser` | `Hata\Contracts\HataUser`, `Hata\Models\Concerns\IsHataUser` (on the site's `User`) |
| `ADMIN_EMAIL`, `ADMIN_NAME`, `ADMIN_PASSWORD` | `HATA_EMAIL`, `HATA_NAME`, `HATA_PASSWORD` |
| `ADMIN_DEFAULT_ROLE`, `ADMIN_TIMEZONE`, `ADMIN_COLOR_SCHEME`, `ADMIN_REGISTRATION_ENABLED` | `HATA_DEFAULT_ROLE`, `HATA_TIMEZONE`, `HATA_COLOR_SCHEME`, `HATA_REGISTRATION_ENABLED` |
| `MEDIA_DISK` | `HATA_MEDIA_DISK` |
| the `admin` section of `config/hata.php`, `config('hata.admin.…')` (`path`, `interface_locales`, `registration_enabled`, `default_role`, `timezone`, `colors`, `logo`, `initial_admin`) | the `panel` section, `config('hata.panel.…')`; rename the key `'admin' =>` to `'panel' =>` in a published `config/hata.php` |
| `HATA_ADMIN_PATH` | `HATA_PANEL_PATH` |
| `app/ContentTypes` (`App\ContentTypes`) | `app/Hata/ContentTypes` (`App\Hata\ContentTypes`) |
| `app/Livewire/Widgets` (`App\Livewire\Widgets`), `resources/views/livewire/widgets` | `app/Hata/Widgets` (`App\Hata\Widgets`), `resources/views/hata/widgets` |
| the site's `lang/<locale>/content.php`, `permissions.php` | `lang/<locale>/hata_content.php`, `hata_permissions.php` |
| `Hata\Support\Content\ContentType`, `BlockType`, `Types\*` | `Hata\Content\ContentType`, `Hata\Content\BlockType`, `Hata\Content\Types\*` |
| `Hata\Support\Content\Fields\*` | `Hata\Forms\Components\*`, with the renames below |
| `Text::make('x')` | `TextInput::make('x')` |
| `Number::make('x')` | `TextInput::make('x')->numeric()` (`->integer()` for a whole number) |
| `Date`, `Color`, `RichText` | `DatePicker`, `ColorPicker`, `RichEditor` |
| `Repeater::make('x')->fields([...])->max(n)`, `MenuItems::make('x')->max(n)` | `Repeater::make('x')->schema([...])->maxItems(n)`, `MenuItems::make('x')->maxItems(n)` |
| `->help('key')` | `->helperText('key')` (read back with `getHelperText()`) |
| a field's `rules()` getter (a custom field overriding it) | `validationRules()`; `rules([...])` now adds rules |
| `new TableColumn(..., hideBelow: 'md')` in a module | `new TableColumn(..., visibleFrom: 'md')` (`TableColumn::VISIBLE_FROM`) |
| `RowAction::handler(..., confirm: 'text')`, `new BulkAction(..., confirm: 'text')`; `BulkAction::asksFirst()` | `->requiresConfirmation('text')` on the entry; `isConfirmationRequired()` |

The resource and page API was written during 0.9's development and renamed before the release, so only a site built
on that branch (the demo) meets these:

| Before the release | 0.9.0 |
|---|---|
| `Hata\Fields\*`, `Hata\Resources\Fields\Section` | `Hata\Forms\Components\*` |
| `Hata\Resources\Tables\Column`, `Filter` | `Hata\Tables\Columns\*`, `Hata\Tables\Filters\*` |
| `Info::make('x')->text('key')` | `Placeholder::make('x')->content('key')` (`blade()` kept) |
| `BelongsTo::make('maker')->display('title')->scope(fn …)` | `Select::make('maker_id')->relationship('maker', 'title')->modifyQueryUsing(fn …)` |
| `HasMany::make('specs')->fields([...])->orderedBy('position')->max(n)` | `Repeater::make('specs')->relationship()->schema([...])->orderColumn('position')->maxItems(n)`; a list on the edit page is a relation manager (`getRelations()`, v0.28.0) |
| `Section::make('key')->fields([...])` | `Section::make('key')->schema([...])` |
| `->withRules([...])` | `->rules([...])` |
| `Column::make('x')` | `TextColumn::make('x')` |
| `Column::make('x')->boolean()`, `->image()`, `->view('v')` | `IconColumn::make('x')->boolean()`, `ImageColumn::make('x')`, `ViewColumn::make('x')->view('v')` |
| `Column::count('machines')` (sortable) | `TextColumn::make('machines_count')->counts('machines')->sortable()` |
| `->hideBelow('md')` | `->visibleFrom('md')` |
| `Filter::select('x', [...])`, `Filter::toggle('x')` | `SelectFilter::make('x')->options([...])`, `TernaryFilter::make('x')` |
| `Filter::relation('maker', 'title')`, `Filter::date('x')` | `SelectFilter::make('maker')->relationship('maker', 'title')`, `DateFilter::make('x')` |
| Resource `label()`, `pluralLabel()` | `modelLabel()`, `pluralModelLabel()` |
| Page `label()` | `title()` |
| `icon()`, `menuGroup()`, `menuOrder()`, `menuParent()` (Resource, Page) | `navigationIcon()`, `navigationGroup()`, `navigationSort()`, `navigationParentItem()` |
| `query(Builder $query): Builder` (Resource, Page) | `getEloquentQuery(): Builder`, starting from `parent::getEloquentQuery()` |
| `recordTitle()`, `pages()` (Resource) | `getRecordTitle()`, `getPages()` |
| `Hata\Livewire\Admin\Widget`, `Hata\Support\Admin\DashboardWidget` | `Hata\Widgets\Widget`, `Hata\Widgets\DashboardWidget` |

Kept as they were: the route names `admin.*`, the permission `admin.access`, the components `<x-hata::admin.*>`, the
theme helpers (`theme()`, `theme_asset()`, `records()`, …), the `@hata*` directives, `hata:install` and `hata:admin`,
the `Admin` class names and folders (`AdminPath`, `AdminMenu`, …), and the stored site settings (their keys, such as
`timezone` or `color_scheme`, never named the config section, so the move to `panel` needs no migration).

**After `composer update`:** rename the files above (the `User` model's interface and trait, the provider, the content
type and widget folders and namespaces, the two lang files, the `.env` keys, `HATA_ADMIN_PATH` among them), update `config/hata.php` → `content.types`
(the kit types are `Hata\Content\Types\…`) and its section `admin` (now `panel`), replace `Admin::` with `Hata::`, the old commands in scripts, cron lines
and deploy steps, then `composer dump-autoload` and `php artisan optimize:clear`. A site that overrode an admin view of
the lists or forms compares it with the new markup (the shared page header and table, the cards' `top` area).

### What changed for v0.8.0 (language address prefixes)

A language's addresses may carry a prefix other than its code (Ukrainian `uk` at `/ua/…`), and the default language
may carry its prefix too (`/` → `/ua`), both chosen in Site settings → Languages (decision 88). A site that changes
neither setting keeps its addresses. No migration. **Check after updating:** the shipped variants (`by`, `cn`, `cz`,
`dk`, `ee`, `ge`, `gr`, `il`, `jp`, `kr`, `kz`, `rs`, `tw`, `ua`, `vn`) are now reserved slugs and route prefixes, so a
record whose first segment is one of them can no longer be reached; `php artisan hata:content-check` lists such records.
*Do:* change the record's slug, or drop the variant with `content.prefixes` (`'uk' => []`). Rebuild the route cache
(`php artisan optimize`) on a site that caches.

### What changed for v0.7.0 (blocks and menus)

Blocks (`docs/specs/blocks.md`): pieces of content drawn inside the public pages (a text, contacts, a slider, a menu,
and a site's or module's own kinds), written and translated in the admin like pages and placed in the positions a
theme declares. No breaking change for a site that overrode nothing and uses none of the names below; two things
look different (block types get their own extension target `content.@blocks`, and a list of a type without an image
draws no thumbnail, below).

**Check before updating.** Four of the new names can clash with a site's or module's own, three of them silently:

1. **A content type keyed `text`, `contacts`, `slider` or `menu`.** `ContentTypes::register()` refuses a key twice, so
   the site fails at boot with "The content type [menu] is already registered." *Check:* the keys in `config/hata.php`
   → `content.types` and every `ContentTypes::register()` of the site's modules. *Do:* leave the clashing Hata type
   out of the list (a published config keeps its own list anyway, below), or rename the site's type.
2. **A permission group named `text`, `contacts`, `slider` or `menu`** (a module's `PermissionRegistry::register('menu',
   …)`: a restaurant's menu, a CRM's contacts). The registry merges a group registered twice, on purpose (a module may
   add actions to a type's group), so nothing fails: the module's `menu.edit` and the Menu block type's `menu.edit` are
   the same permission, a role holding it edits both, and the Roles matrix shows one group. Hata cannot tell this clash
   from an extension, so it does not report it. *Check:* on the site before updating, any permission whose name starts
   with `text.`, `contacts.`, `slider.` or `menu.` is the site's own (`php artisan tinker --execute
   'dump(Spatie\Permission\Models\Permission::query()->where(fn ($q) => $q->where("name", "like", "text.%")->orWhere("name", "like", "contacts.%")->orWhere("name", "like", "slider.%")->orWhere("name", "like", "menu.%"))->pluck("name")->all());'`).
   *Do:* rename the site's group (and move its roles' grants), or leave the clashing Hata block type out of
   `content.types`, which keeps it from registering the group, but see 3.
3. **The `editor` role's new defaults** (`config/internal/permissions.php`) name `text|contacts|slider|menu.view|create|edit|delete`.
   The seeder grants only permissions that are registered, so on a site whose own type or group has one of these
   keys (with or without Hata's block type) the next `db:seed` gives `editor` the site's own `menu.*` (etc.), which its
   administrator may have withheld on purpose; and since the seeder adds the defaults on every run (decision 14),
   taking them away in Roles lasts only until the next seed. *Check:* the same query as in 2. *Do:* rename the site's
   group or type before seeding; until then, do not run the seeder (`db:seed`, or Admin → Maintenance → the seeder).
4. **A function named `blocks()` or `blocks_in()`.** Hata's helpers (`src/Themes/helpers.php`, Composer's `files`
   autoload) are declared only when no function of that name exists yet, as `theme()` is, and are loaded before a
   theme's `functions.php` and before any helper file a site or module includes at boot. So another declaration
   *without* a `function_exists()` guard is a compile-time fatal ("Cannot redeclare blocks()"): in a theme's
   `functions.php` the public site is down as soon as that theme is put in use and the theme guard cannot catch it
   (decision 85's known limit; the admin, which never loads a theme's code, stays up: switch the theme in Admin →
   Themes, then rename the function); in a file the site loads on every request, the whole application fails.
   *With* a guard there is no fatal, but one name means one function: Hata's wins over a declaration loaded after it
   (a theme calling its own `blocks($x)` gets Hata's), and a file loaded before Hata's (another package's `files`
   autoload that comes first) makes Hata's helpers absent, so a theme's `{{ blocks('footer') }}` calls the other
   function. `@hataBlocks('footer')` and `app(Hata\Blocks\Blocks::class)->render()`/`in()` never depend on the
   helpers and work either way. *Check:* `grep -rn "function blocks\(\|function blocks_in\(" app themes
   packages` (and the site's own packages). *Do:* rename the site's function.

After `composer update`:

- **A new migration**, `2026_12_01_000001_create_block_placements_table` (table `block_placements`, where each block
  is placed): run `php artisan migrate` (or Admin → Maintenance → Run migrations).
- **Four block types.** The default `config/hata.php` → `content.types` lists them after the content types. A site that
  published `config/hata.php` keeps its own list, which replaces the default as a whole, so it adds them by hand (the
  file's `use` lines or full names):

  ```php
  'types' => [
      // the site's content types as they are, then:
      \Hata\Content\Types\Blocks\TextBlock::class,
      \Hata\Content\Types\Blocks\ContactsBlock::class,
      \Hata\Content\Types\Blocks\SliderBlock::class,
      \Hata\Content\Types\Blocks\MenuBlock::class,
  ],
  ```

  Their keys are `text`, `contacts`, `slider` and `menu` (clashes: "Check before updating" above). Nothing requires the
  four; Site settings → Content types switches each on and off.
- **New permissions** `text|contacts|slider|menu.view|create|edit|delete`: run `php artisan hata:permissions-sync`. The roles
  gain them only through the seeder, which adds permissions and never revokes (decision 14): `php artisan db:seed
  --force` (or Admin → Maintenance → the seeder) gives the `editor` role the four types' permissions and `admin` all of
  them (`*`). Without it, or for any other role, an administrator grants them on the Roles page; until then only a
  super admin sees the Blocks entry. Permissions of a site's own block type: `hata:permissions-sync` as for any type.
- **A new extension target, `content.@blocks`** (`docs/specs/admin-extensions.md`, "Targets"). Block types resolve
  `content.*`, then `content.@blocks`, then `content.<key>`; they never read `content.@records`. So a column, filter,
  row or bulk action or form card a site or module registered for `content.@records` (an "Open on site" action built
  on `Entry::url()`, an SEO card) stays off the block lists and forms, and one registered for `content.*` reaches them
  too: give such an entry a `visibleIn`, or move it to `content.@records`, when it makes no sense for a block. Hata's
  own Type and Position columns are registered on `content.@blocks`. Every block type's records are listed together
  on one page (below), which resolves `content.*` and `content.@blocks` only: **an entry registered for one block type
  (`content.<key>`) shows on that type's form, never on the list**. On that list a `ListContext` has `type` null and
  `types` the listed block types (`ListContext::supports($part)` asks them), so a column written for one type should
  allow a null `type`.
- **The admin menu** has a new entry in the Content group, **Blocks** (after the content types, before the media
  library), one item with no submenu, leading to the Blocks page with two tabs: **All blocks** (`/admin/blocks`: every
  block of every type the user may list, with filters by type, `?type=<key>`, position, language and search, the
  content list's tabs, row and bulk actions and trash, and Create offering the types) and **Positions**
  (`/admin/blocks/positions`, what is placed where, with reordering). It shows to a user who may list an active block
  type. A block type has no list page of its own: `/admin/content/<key>` of a block type redirects to
  `/admin/blocks?type=<key>`, and a link to a type's list is `ContentType::adminListUrl()`. A block's form has a
  **Placement** card.
- **Themes.** An existing theme shows no blocks until its manifest declares `positions` (`key => label`) and its
  layout prints them with `@hataBlocks('<key>')`; nothing changes on its pages before that, and without a theme the
  built-in pages print no blocks. A theme made with `hata:theme` now declares `header` and `footer` and prints them;
  an older starter theme can copy the lines from `vendor/sliusardev/hata/stubs/theme/` (`theme.php.stub`'s
  `positions`, `partials/header.blade.php.stub`, `partials/footer.blade.php.stub` and the "Blocks" part of
  `assets/css/theme.css.stub`). A theme's `settings` may not use the new fields `Repeater`, `MenuItems` or `Link` (the
  manifest is marked broken).
- **Two new global helpers**, `blocks()` and `blocks_in()` (`src/Themes/helpers.php`; a function of the same name
  elsewhere: "Check before updating", 4).
- **Lists without a thumbnail.** A content list draws the thumbnail column only for a type with an image
  (`supports('image')`): block types, every taxonomy (categories, tags) and a site's type with `without(['image'])`
  now show no "no image" square, so their rows are a little shorter (`docs/specs/content.md`, "Admin list").
- **New content fields** for any content type: `Repeater` (rows of sub-fields), `MenuItems` (a menu's tree) and `Link`
  (one link); `Field::help()` (a hint under the label), `Text::email()` and `Text::url()` (`docs/specs/content.md`,
  "Fields").
- **Overridden views.** Shipped Blade views that changed, for a site that overrode them in
  `resources/views/vendor/hata/` (an overridden view keeps the old markup and misses the change):
  `partials/admin/content/entry-form` (no address, "View on site" or Template for a block; the Placement card; the
  record picker for links), `partials/admin/content/fields/text` (the input type for `email()`/`url()` and the hint)
  and `fields/textarea` (the hint), `fields/media-file` and `fields/gallery` (an optional `$fieldKey` for a picker in
  a repeater's row). New views: `blocks/{text,contacts,slider,menu}` (the public default views, which a site may
  override like any view), `partials/site/menu-items`, `partials/admin/blocks/position-row`,
  `partials/admin/content/placement-card`, `partials/admin/lists/columns/content/position` and the field partials
  `link`, `link-editor`, `menu-items`, `menu-item`, `repeater`. The Livewire pages `admin.content.create` and
  `admin.content.index` changed too (they cannot be overridden).

### What changed for v0.6.2 (submenus, theme settings in tabs)

All backward compatible: nothing to run and nothing to change on a site.

- **The content list's language filter** lists the languages by name only ("Українська", not "Мова: Українська");
  the translation key `hata::content.list.locale_option` is gone (a site that overrode it can delete its line).
- **`LinkTranslations::handle($actor, $entry, $joining)`**: the docblock now says what the action always did — the
  third record moves into the second one's group — and the parameter is named `$joining` (was `$other`). A script that
  calls it with a named argument `other:` must use `joining:`; positional calls are unchanged.

- **Submenus in the admin menu** (`docs/specs/admin-menu.md`, "Submenus"): a menu item with children is drawn as a
  parent with a collapsible submenu. The parent keeps its link, a chevron folds its children, and the section you are
  in is open. A menu that registers no children looks as before; Hata's taxonomies and any item a site or module
  registered with `parent` are now folded under their parent unless you are in that section.
- **Theme settings in tabs** (`docs/specs/themes.md`, "Settings in tabs"): a theme's `settings` may be a map of tabs
  (`key => ['label' => …, 'icon' => …, 'fields' => [...]]`) instead of a list of fields; the theme's settings page
  then has the Site settings layout, and Save stores only the open tab's fields, keeping the other tabs' values. A
  list of fields keeps working as one form. A theme made with `hata:theme` now starts with the tabs Look and Footer;
  the settings page also asks before leaving with unsaved changes.

### What changed for v0.6.0 (themes)

- **Themes** (`docs/specs/themes.md`): a folder per theme in the site's `themes/` (`config('hata.themes.path')`),
  listed, activated, previewed and configured in Admin → Themes. With no theme chosen the public site renders as
  before (a site's overrides in `resources/views/vendor/hata/site/…` keep working), apart from the colour change
  below. New commands: `php artisan hata:theme <key> [--name=]` (a working starter theme) and
  `php artisan hata:themes-link [--remove]` (optional: lets the web server serve a theme's `assets/`; re-run after every
  deploy and asset build). See "Making a theme" below.
- **The public pages no longer take the admin's colour scheme.** The colour scheme of Site settings → Appearance now
  applies to the admin and sign-in pages only: the built-in public pages keep one neutral palette whatever the scheme,
  and themes bring their own colours. A site that relied on the scheme tinting its public pages sees the neutral
  palette.
- **A new migration**, `add_template_to_entries_table` (`entries.template`, a record's per-record template): run
  `php artisan migrate` (or Admin → Maintenance → Run migrations).
- **A new permission**, `themes.manage` (group `themes`): run `php artisan hata:permissions-sync`; the `admin` role gets it
  on the next `php artisan db:seed --force` (it is an ordinary permission, so the role's `*` includes it). A super
  admin has it at once.
- **`themes` is a reserved first segment** of a page's address (the asset route `/themes/<key>/…` and the web
  server's `public/themes`): the form refuses a new slug `themes`. A page stored at `themes` (or under it) before the
  update may stop answering (the asset route and `public/themes` take those addresses first); give it another slug.
- **Hata's strips have stable classes** for a theme to style: `hata-strip`, `hata-strip__inner` and the modifiers
  `hata-strip--draft`, `hata-strip--home-hint`, `hata-strip--theme-preview` (a site that overrode a strip's view keeps
  its own markup). The amber strips come from the new component `<x-hata::site.strip>`.
- **`<x-hata::confirm-modal>` takes `variant`** for its confirm button: `danger` (the default, as before) or `primary`
  for a confirmation that destroys nothing.
- New: a `Color` content field (`#rrggbb`, usable by content types) and the field option `translatable()` (theme
  settings only; a content type with a translatable field is refused on registration).
- The record form's "Attributes" card shows a "Template" select when the theme in use offers templates for the type.
- Web server: `stubs/htaccess` and the nginx section of `docs/installing.md` have a block for `/themes/` (a week of caching and
  `nosniff`); a site that keeps its own `.htaccess` copies it if it uses `hata:themes-link`.
- **Two new global helpers**, `theme()` and `theme_asset()` (`src/Themes/helpers.php`, autoloaded by Composer, each
  declared only when no function of that name exists). A site that declares its own `theme()` or `theme_asset()`
  without a `function_exists()` guard fails with a fatal "cannot redeclare" on upgrade: rename it or guard it. A
  guarded function of that name from another package that loads first wins over Hata's, and Hata's themes then call
  that one.
- **A theme's `errors/500`** is drawn for a server error on a public address while `app.debug` is off (reporting is
  unchanged); a theme's own `home` is indexed and listed in the sitemap while no page is chosen.

### What changed for v0.5.0 (admin extension points, release 2)

- New targeted registries (`docs/specs/admin-extensions.md`): `Hata::columns()`, `filters()`, `rowActions` (now `recordActions()`), `bulkActions()` and `formCards()`, aimed at `users`, `profile`, `register`, `content.*`, `content.@records`, `content.@taxonomies` or `content.<type key>`. The `HataProvider` stub has a commented example of each (the file is the site's and is not rewritten: copy the examples from `vendor/sliusardev/hata/stubs/hata-provider.stub`).
- The lists' columns are registry entries now (`users`: email, roles, locale, created_at; `content.*`: taxonomies, records, status, author, date, removal). A site that overrode nothing is unaffected; a site that overrode a list's Blade view in `resources/views/vendor/hata/` stops receiving its fixes (as before) and must look at the new `partials/admin/lists/` markup. The users list gained a "Clear filters" button in its no-results state.
- `ContentType::supports()` now also answers `excerpt` and `seo`, and `without()` is the way to switch parts of the form off (`body`, `image`, `publication`, `author`, `excerpt`, `seo`); a switched-off part keeps its stored value and is not printed on the public pages (a type without `image` or `body` shows neither, nor a share image of its own). A type subclass that overrides `supports()` should move to `without()`.
- `Registry::allows()` and `entriesFor()` take an optional context (the list's or form's), passed to a permission closure as its last argument; a class of a site or module that extends `Registry` and overrides `allows()` adds the parameter `?object $context = null`.
- Markup: `data-test="term-records-<id>"` moved from the cell to an inner span of the terms list's records column.
- `php artisan hata:admin` prints one table per target that received a call.

### What changed for v0.4.0 (admin extension points)

- The admin extension points share one base (`docs/specs/admin-extensions.md`): `Hata::menu()`, `topbar()`,
  `dashboard()`, `settings()` (removed in v0.17.0, see above) and `assets()`, each with `add`, `remove`, `modify`, `has` and `find`. The old
  `app(AdminMenu::class)` call keeps working.
- The dashboard is a grid of lazy widgets (`Hata\Widgets\Widget`). Hata ships "Content" and "Recent changes"; a
  site adds its own (`php artisan hata:widget` since v0.27.0; `hata:dashboard-widget` then) or hides Hata's with `Hata::dashboard()->remove('recent-changes')`.
- "View site" moved from the bottom of the sidebar to a desktop top bar (`Hata::topbar()`); on a phone it stays in the
  sidebar. The content and administration menu groups can be folded (the state is kept per browser).
- A new file in the site, `app/Providers/HataProvider.php`. A site installed before v0.4.0 runs
  `php artisan hata:install` again (it skips what is done, never overwrites the file) or copies
  `vendor/sliusardev/hata/stubs/hata-provider.stub` and lists the provider in `bootstrap/providers.php`.
- Settings section, menu item and top bar keys are checked on registration: a bad key throws in `local` and `testing`.
- **`remove()` hides a key for good**, even if the same key is added later. To replace an entry, `add()` one with the
  same key (before v0.4.0, `remove()` followed by `add()` replaced it).
- Menu item keys are now validated: segments of lowercase letters, digits, hyphens and underscores joined by dots
  (`^[a-z0-9_-]+(\.[a-z0-9_-]+)*$`). In production an existing item with another key is left out and a warning is
  logged; in `local` and `testing` it throws.

### What changed for v0.3.0 (head tags, sitemap, home page)

- **Breaking:** `hata::welcome` (`resources/views/welcome.blade.php`) is removed; `/` is `HomeController`, which shows the
  page chosen in Site settings, the plain `hata::site.home-plain` where that page is not public in the language, or
  the Hata introduction `hata::site.home` while no page is chosen. A site that overrode
  `resources/views/vendor/hata/welcome.blade.php` loses that file's effect (override `hata::site.home` instead).
- **Breaking for a site that overrode `layouts/site`:** the Hata introduction fills a `page` section, not `content`,
  so an overridden layout that prints only `@yield('content')` shows an empty page at `/` while no home page is chosen;
  such a layout must also print `@yield('page')` (or start again from the new `layouts/site`). The record, list, term
  and plain home pages still fill `content` and still pass `$pageTitle` and `$noindex` for the whole 0.3 line, so an
  old layout keeps working there, but it prints none of the new tags.
- Public pages print their head through `@hataHead` (`Hata\Support\Seo\PageMeta`): title, description, robots,
  canonical, Open Graph and Twitter tags and the hreflang links. An overridden `layouts/site` prints only what it
  printed before (the title, robots and `partials.hreflang`) until it replaces those lines with `@hataHead`.
- `/sitemap.xml` and `/robots.txt` are served by Hata. The web server answers a file in `public/` first, so a site
  installed before v0.3.0 deletes a stock `public/robots.txt` (`User-agent: *` / `Disallow:`) by hand;
  `hata:install` does it for new installs and never touches a changed file.
- New settings in Site settings: home page, site description per language, image for sharing.

### What changed for v0.2.0 (the settings sections)

Breaking for code that reached into the old settings page; a site that only installs Hata needs nothing:

- `SiteSettings::CASTS`, `::ENCRYPTED` and `::CONFIG_PATHS` are removed. The keys are a registry: `SiteSettings::define()` (see below), read back with `definition()` and `isDefined()`.
- `Hata\Livewire\Forms\SiteSettingsForm` is removed, and `form.*` no longer exists on the page. Each section is its own component over `values.*` (`SettingsSectionPage`; replaced by settings pages in v0.17.0).
- The tabs are merged into seven sections: General is **Site**, Logo and Colors are **Appearance**. Old links kept working through aliases until v0.17.0 (`?tab=general` opens `site`, `?tab=logo` and `?tab=colors` open `appearance`).
- Save stores only the fields the admin changed, so an untouched value that comes from `.env` is no longer frozen into the database. A typed secret always counts as changed.
- Appearance saves the logos together with the colors, all or nothing; choosing a logo no longer stores it at once.
- Access is per section, and the menu item and the page need at least one section the user may open (they no longer need `settings.edit` itself).

## Deploying

`hata:install` writes `deploy.sh` into the site (decision 145). The file is the site's own: it is written once and no
update of Hata changes it. A server with git, PHP, Composer, Node with npm and a filled `.env` runs `./deploy.sh`:

1. `git fetch`, so a server that cannot reach git stays as it is.
2. When `vendor/` is there: `down --retry=60`, and the cached config, routes and events are cleared.
3. `git merge --ff-only` of the branch's upstream, `composer install --no-dev --optimize-autoloader`, `npm ci` (or
   `npm install` without a lock file) with the dev dependencies, `npm run build`.
4. `migrate --force`, `hata:permissions-sync`, `hata:themes-link` when `public/themes` is there, `optimize`,
   `queue:restart`, `up`.

A step that fails stops the script and leaves the site in maintenance mode. `PHP=…` runs artisan and Composer with
another PHP, `COMPOSER_BIN=…` names another Composer. The script sets up no new server: seeding, `storage:link`, the
first administrator, cron and the queue worker are done once, by hand. A site that deploys otherwise deletes the file
(a later `hata:install` writes it again).

- `HataVite` reads the manifest from the package's own `dist/`, so the tags always name the installed version's
  hashed files; they must also be in `public/vendor/hata`. A deploy that installs from the lock file
  (`git pull && composer install --no-dev`) never runs `post-update-cmd`, so the publish lives in
  `post-autoload-dump`, which Composer runs on both `install` and `update` (and `dump-autoload`): a cheap copy of
  `dist/` each time.
- What runs automatically: the assets publish (every install, update and dump-autoload) and, on `composer update`,
  every package's `laravel-assets` and `view:clear`. The deploy script also runs `php artisan migrate --force` and
  `php artisan optimize` (and `db:seed --force` when an update adds permissions, `queue:restart` with a worker).
- Web server: `stubs/htaccess` caches `/storage/media/` images for a week, `/vendor/hata/assets/` (hashed names) for
  a year with `immutable`, and a theme's files under `/themes/` for a week; `docs/installing.md` has the same three nginx
  `location` blocks.
- Themes: a deploy that ships the site's `themes/` folder and uses links runs `php artisan hata:themes-link` after the code
  and any asset build are in place (a link is absolute and is checked only when it is made); a theme built with the
  site's Vite needs the site's `npm run build` (or an uploaded `public/build`).

## Admin path

`hata.panel.path` (env `HATA_PANEL_PATH`, default `admin`). `Hata\Panels\PanelPath::resolve($path, 'admin')` validates it
while the routes register: one segment of `[a-z0-9]` and inner hyphens, not a catalogue language code, not a language
prefix variant (`LanguageCatalog::variants()`: the shipped ones such as `ua`, and the site's own from
`hata.content.prefixes`), not a segment
Hata, Fortify, Livewire or Laravel use (`login`, `settings`, `livewire`, …), not the first segment of another route.
A bad value throws an `InvalidArgumentException` naming the reason. Route names stay `admin.*`; code links with
`route('admin.…')`, never `/admin`. With cached routes, `php artisan optimize` after a change.

## Config

One published file, `config/hata.php` (tag `hata-config`), sections `panel` (the admin panel: its path, interface
languages, registration, default role, timezone, colors, logo, first super admin, the content width
`max_content_width` and alignment `content_alignment`, and `card_width`, the width of a fixed-width card grid's card,
default `'22rem'`, a page's or a resource's `cardWidth()` overriding it; named `admin` before 0.9), `content` (with
`content.transliterators`, the slug transliterator class per content language, [content](content.md)), `media`, `seo`, `users`
(`users.resource`, the users resource class: `Hata\Resources\UserResource` or a site's subclass, [users](users.md)), `account`
(`account.profile_page`, the Profile page class: `Hata\Livewire\Account\ProfilePage` or a site's subclass, [account](account.md)), `resources`
(the site's resource classes, [resources](resources.md)), `pages` (the site's Hata page classes,
[hata-pages](hata-pages.md)), `panels` (the panel provider classes, the admin's first, [panels](panels.md)),
`notifications` (`notifications.prune_read_after_days`, default 30, null keeps read notifications,
[notifications](notifications.md)), `forms` (the public forms: `path`, `max_per_minute`, `queue`, `allow_private_webhooks`,
`prune`, `retention_months`, `channels`, [inbox](inbox.md)), `security` (the limits of the sign-in pages, the days of an unconfirmed account, [security](security.md)) and `themes` (`themes.path`, the themes folder, default `base_path('themes')`).
`Hata\Support\Config\HataConfig::merge()` puts the site's file over the package's defaults: nested maps merge key by
key (a site's file from an older Hata still gets newer keys), lists (`content.types`, `content.reserved_slugs`, `resources`, `pages`, `panels`)
replace the default list whole, and `panel.interface_locales` replaces whole (a site can drop `uk`). Data that is not
configuration stays internal under `config/internal/` (`hata.languages`, the catalogue; `hata.permissions`, groups,
role defaults and reserved permissions) and is never published. Site settings still write over these keys at
runtime (`docs/specs/site-settings.md`). Laravel's own configs (`auth`, `filesystems`, `queue`, `cache`, `mail`) stay
the site's; Hata supplies spatie's `permission` defaults and sets Fortify's options at runtime, so the site needs
neither `config/permission.php` nor `config/fortify.php`.

### Environment variables

Every variable Hata reads is named `HATA_*` (decision 91); each is the default of a `config/hata.php` key, and Site
settings write over most of them at runtime ([site-settings](site-settings.md)).

| Variable | Key | Default |
|---|---|---|
| `HATA_PANEL_PATH` | `hata.panel.path` | `admin` |
| `HATA_REGISTRATION_ENABLED` | `hata.panel.registration_enabled` | false |
| `HATA_DEFAULT_ROLE` | `hata.panel.default_role` | none |
| `HATA_TIMEZONE` | `hata.panel.timezone` | `UTC` |
| `HATA_COLOR_SCHEME` | `hata.panel.colors.scheme` | `neutral` |
| `HATA_NAME`, `HATA_EMAIL`, `HATA_PASSWORD` | `hata.panel.initial_admin.*` (the first super admin, read by the installer and the seeder) | `Administrator`, none, none |
| `HATA_SITEMAP`, `HATA_ROBOTS` | `hata.seo.sitemap`, `hata.seo.robots` | true |
| `HATA_MEDIA_DISK` | `hata.media.disk` (`public`, `s3`, or `local` for the private mode) | `public` |

## Commands

Every command Hata ships is `hata:<thing>` (decision 91; no aliases).

| Command | What it does |
|---|---|
| `hata:install` | installs Hata into a site (above); safe to run again |
| `hata:admin-create [--name=] [--email=] [--password=]` | creates a super admin |
| `hata:admin` | lists what the admin registries hold ([admin-extensions](admin-extensions.md)) |
| `hata:permissions-sync [--prune]` | stores the registered permissions; `--prune` deletes those no longer registered |
| `hata:content-type {name} [--key=] [--base=] [--tree] [--block] [--icon=]` | writes a content or block type ([content](content.md)) |
| `hata:home` | writes the site's home page type, `app/Hata/HomeType.php` (a `HomeType` subclass with example sectioned fields), and names it in `config/hata.php` → `content.home` ([content](content.md), "The home page type") |
| `hata:resource {name} [--model=] [--migration]` | writes a resource ([resources](resources.md)) |
| `hata:relation-manager {resource} {relationship} [--attach] [--form] [--force]` | writes a relation manager into `app/Hata/Resources/<Resource>/RelationManagers/<Relationship>RelationManager.php` and adds it to the resource's `getRelations()` (a new method when there is none; a method that is not a plain `return [...]` list is left alone and the line to add printed); `--attach` adds a `pivotForm()`, `--form` an own `form()` and `table()`; refuses an existing class without `--force` and a resource not in `app/Hata/Resources` (one in a subfolder of it is not supported), and, when the resource's class loads through the site's autoloader, a relation the model lacks, one of a kind no manager takes, or `--attach` on one that is not many-to-many ([resources](resources.md), "Relation managers") |
| `hata:page {name} [--cluster=]` | writes a Hata page, with `--cluster` a tab of that cluster ([hata-pages](hata-pages.md)) |
| `hata:action {name} [--bulk]` | writes an action class into `app/Hata/Actions` (`<Name>Action`, with `--bulk` `<Name>BulkAction`), named by `getDefaultName()` (the name in camel case) and configured in `setUp()`, and prints where to list it; refuses a name that is no class name and an existing file ([resources](resources.md)) |
| `hata:cluster {name}` | writes a cluster of Hata pages (and resources) into `app/Hata/Clusters`; refuses the keys `pages`, `clusters` and `blocks` ([hata-pages](hata-pages.md)) |
| `hata:widget {name} [--stats\|--chart\|--table\|--notice] [--resource=]` | writes a widget into `app/Hata/Widgets` (a plain one with its view in `resources/views/hata/widgets`, or a ready kind) and prints the line that lists it on the dashboard or, with `--resource`, over that resource's list ([widgets](widgets.md)) |
| `hata:theme {key} [--name=]` | writes a starter theme ([themes](themes.md)) |
| `hata:themes-link [--remove]` | links the themes' `assets/` into `public/themes` |
| `hata:content-check` | lists records whose address a type's base, a reserved slug or a language prefix hides, and addresses at the root held by more than one root owner |
| `hata:content-reindex-search` | rebuilds the content records' search index |
| `hata:resources-reindex-search {resource?}` | rebuilds the resources' search index |
| `hata:resources-paths {resource?}` | builds the slugs and paths of the records of resources with public pages (content types included) written around the model (an `insert()`, an import, a table that just got `sluggable()`), roots first, without redirects; like a save it normalises existing slugs and suffixes them on a clash, skips (and names) a row whose path would pass 255 characters, and counts the rows no root leads to; safe to run again ([resources](resources.md), "Public pages: slugs, paths and redirects") |
| `hata:resources-prune-trash` | deletes for good the resources' records, content and block types' included, in the trash for longer than `content.trash_days` (scheduled daily) |
| `hata:media-optimize [--restart]` | optimizes the existing images ([media](media.md)) |
| `hata:media-move-disk {public\|s3} [--restart]` | moves the media files to another disk |
| `hata:media-prune-deleted` | deletes the replaced and deleted media objects when due (scheduled daily) |
| `hata:notifications-prune` | deletes the bell's notifications (`type = hata`) read more than `notifications.prune_read_after_days` days ago; unread ones stay ([notifications](notifications.md); scheduled daily) |
| `hata:channel {name}` | writes a channel, a way for messages to leave the site, into `app/Hata/Channels` and lists it in `channels.classes`; refuses a type that exists ([inbox](inbox.md)) |
| `hata:payment-provider {name}` | writes a payment service into `app/Hata/Payments` and lists it in `payments.providers`; refuses a type that exists ([payments](payments.md)) |
| `hata:exports-prune` | deletes the files of queued exports older than `exports.keep_days` days ([exports](exports.md)) |
| `hata:forms-prune` | deletes the messages of the public forms older than `forms.retention_months`, with their deliveries, 1,000 at a time; nothing while `forms.prune` is off ([inbox](inbox.md); scheduled daily) |
| `hata:security-prune` | deletes the security events older than 30 days, the held letters older than 14 and the blocks that have ended, and empties the address of older sign-ups ([security](security.md); scheduled daily) |
| `hata:users-prune-unconfirmed` | deletes the accounts that signed up themselves and never confirmed an email in `security.unconfirmed_days` days; nothing while the confirmation is off ([security](security.md); scheduled daily) |
| `hata:mail-pause`, `hata:mail-resume {--drop=*}` | hold every letter of the site, and let them go, but for the kinds named, which are deleted ([security](security.md)) |
| `hata:unblock {address}` | removes every block that covers the address or the network ([security](security.md)) |
| `hata:mail-release` | sends the letters a pause held, `security.mails_per_minute` at a time ([security](security.md); scheduled every minute, on one server) |
| `hata:deliver` | sends what the channels have due: failed ones whose next attempt has come, and what no queue job took ([channels](channels.md); scheduled every minute) |
| `hata:payments-check` | asks the payment services about payments whose notice may be lost, at most 50 a run, and warns of holds that end within a day (scheduled every five minutes) |

## Languages

- Interface languages (admin, account, sign-in): `hata.panel.interface_locales`; Hata ships `en` and `uk`. A site adds
  one in its config plus `lang/vendor/hata/<code>/*.php` (every file of `resources/lang/en`), and overrides a single
  line in `lang/vendor/hata/<locale>/<group>.php`.
- Content languages (the public site) are chosen in Site settings → Languages; `HataSeeder` stores the interface
  default as the first one at install (`docs/specs/languages.md`).
- Laravel's global groups (`validation`, `passwords`, `pagination`, `auth.failed|password|throttle`) are read in the
  order Laravel → Hata (`resources/lang-framework`) → the site's `lang/`, so a site's line wins.

## What a site accepts by installing Hata

These are Hata features, not defaults a site can opt out of:

- Routes: `/` (`home`), the content fallback route (`->fallback()`, so any route of the site wins), Fortify's
  sign-in routes, `/settings/*`, the admin group, `/dashboard`, the media routes (`/media/…`, `/storage/media/…`), the
  theme asset route (`/themes/<key>/…`).
- `UseThemeForLivewire` appended to the `web` group (a theme's own Livewire components, `docs/specs/themes.md`).
- `SetLocale` appended to the `web` group (and a Livewire persistent middleware); `LookUpContent` before
  `StartSession` in the middleware priority.
- Site settings written over `app.name`, `app.locale`, `mail.*`, `filesystems.disks.s3.*` and `hata.*` at boot and
  before every queued job.
- `Lang::handleMissingKeysUsing()` for vendor literals (decision 7). Laravel keeps one handler: a site that needs its
  own calls `Hata\Support\Translation\VendorTranslations::translate($key, $replace, $locale)` from it first.
- Hata's `validation.attributes` (global, in `resources/lang-framework`) also name fields in the site's forms.
- `Relation::morphMap()` entries `entry`, `entry_group`, `setting`, `inbox_form`, `inbox_message`, `channel_connection`, `channel_delivery` (never `enforceMorphMap()`).
- `Gate::before`: a `super-admin` passes every ability, the site's too.
- `permission.models.role` is `Hata\Models\Role`; spatie's tables (with Hata's `label`/`is_system` columns on
  `roles`).
- Fortify is configured by Hata, in `HataServiceProvider::register()` (`configurePackages()`), over whatever the site's
  `config/fortify.php` says: the whole `fortify.features` list (registration, which `EnsureRegistrationIsEnabled`
  hides while the site setting is off, password reset, two-factor with confirmation, passkeys), `fortify.views`
  (`true`), `fortify.home` (`/dashboard`), `fortify.middleware` (`web` plus `EnsureRegistrationIsEnabled`),
  `fortify.limiters` (`login`, `two-factor`, `passkeys`, with Hata's rate limiters of those names) and
  `fortify.lowercase_usernames` (`true`); Fortify's actions (`createUsersUsing`, `resetUserPasswordsUsing`) and views
  are Hata's (`Hata\Providers\FortifyServiceProvider`).
- `images.default` is `imagick` when the extension is loaded, else `gd`, and Livewire's
  `livewire.temporary_file_upload.rules` are `required|file|max:<the larger media limit>` (`configureMedia()`, at
  boot), so a site's own values for both are replaced.
- The configured user model (`auth.providers.users.model`) gets an exact `Gate::policy($model,
  Hata\Policies\UserPolicy::class)` (`configureAuthorization()`, at boot). It beats a policy Laravel would guess for
  it (`App\Policies\UserPolicy`) and the model's `#[UsePolicy]`. A site that needs its own user policy extends
  `Hata\Policies\UserPolicy` (Hata's admin calls its abilities) and registers it with `Gate::policy()` in its own
  `AppServiceProvider::boot()`, which runs after Hata's.
- The schedule entries `hata:media-prune-deleted`, `hata:resources-prune-trash`, `hata:notifications-prune`
  `hata:exports-prune`, `hata:forms-prune`, `hata:security-prune` and `hata:users-prune-unconfirmed` (daily), and `hata:mail-release` and `hata:deliver` (every minute), and `hata:payments-check` (every five minutes).
- Laravel's `notifications` table, created by Hata's migration `2026_12_18_000001_create_notifications_table` only
  when the site has none (its `down()` leaves it); the bell lists, counts and prunes only its rows of type `hata`, so
  the site's own database notifications are left alone ([notifications](notifications.md)).
- A renderer on the exception handler (`Hata\Themes\ThemeErrorPages`): on a public address, while the theme in use
  has an `errors/<status>` view, that view draws the error page, ahead of a site's own `resources/views/errors/…`; on
  every other address, and without such a view, Laravel's page is drawn as before.
- An autoloader per theme in use (`Themes\<StudlyKey>\` → `themes/<key>/src/`), registered only when that theme is put
  in use, and the global helpers `theme()` and `theme_asset()` (each guarded by `function_exists`).

A site that must change one of these config values sets it in its own `AppServiceProvider` (`register()` for the
Fortify keys, `boot()` for the others): application providers register and boot after package providers. Hata
expects the values above, so a changed one is the site's to support.

Hata never sets `Date::use()`, `Password::defaults()` or `DB::prohibitDestructiveCommands()`: those are the site's,
written by the installer into its `AppServiceProvider`.

## Extension API (for a site's `app/` and for modules)

A module (such as a future `hata-shop` package) uses exactly the same API as code in the site; Hata's own sections
register through it.

- **User model:** the site's `App\Models\User` (or whatever `auth.providers.users.model` names) implements
  `Hata\Contracts\HataUser` and uses `Hata\Models\Concerns\IsHataUser`; Hata resolves it with `Hata::userModel()`.
  The trait only adds to the host's fillable, hidden and casts; an unguarded model (`$guarded = []`) stays unguarded
  (`docs/specs/users.md`).
- **Content types:** `ContentType` classes listed in `config/hata.php` → `content.types`.
  `php artisan hata:content-type Recipes [--tree] [--key=] [--base=] [--icon=]` writes the class to
  `app/Hata/ContentTypes` (`App\Hata\ContentTypes`), adds it to the site's `config/hata.php` (publishing it first if missing)
  and adds lines to the site's `lang/<locale>/hata_content.php` and `hata_permissions.php` for every interface
  language. A type's labels come from `translationPrefix()`: `''` (the site's `hata_content.php`) by default, `hata::`
  for the kit types, `shop::` for a module's. The classes a type is made of are `Hata\Content\ContentType`,
  `Hata\Content\BlockType` and the fields `Hata\Forms\Components\*`. Details: `docs/specs/content.md`.
- **Resources:** a site's own models in the admin, `Hata\Resources\Resource` classes listed in `config/hata.php` →
  `resources`; `php artisan hata:resource Equipment [--model=] [--migration]` writes one to `app/Hata/Resources`
  (`App\Hata\Resources`) with its lines in `hata_resources.php` and `hata_permissions.php`. A module registers its own
  with `Hata::resources()->register(new GearResource)` in its provider's `boot()`. A resource gets public pages in code
  with `publicAddress()` (`Hata\Resources\PublicAddress::base()`, `under()`, `nestedIn()`); its model uses
  `Hata\Resources\Concerns\HasPublicAddress`, its migration adds `$table->sluggable()` (`slug` and `path`, after
  `translatable()`), and `php artisan hata:resources-paths` builds the paths of rows written around the model; a theme
  draws them in `resources/<key>/show` and `list` and reads records with `resource_records()`. Details:
  `docs/specs/resources.md`.
- **Public pages (modules):** `Hata::publicSources()->add(...)` adds a source of public addresses of a module's own
  (a `Hata\Support\PublicSite\PublicSource` with its bases, lookup, pages and sitemap lines);
  `Hata::publicViewData()` and `Hata::publicMeta()` add variables and head changes to any public page (targets
  `content.*`, `content.<type>`, `resources.*`, `resources.<key>`, a source's own); the events
  `Hata\Events\PublicPageResolved` and `ResourcePathsMoved` are for listeners (`docs/specs/admin-extensions.md`,
  "Public pages").
- **Hata pages:** admin pages that are not a model's form, `Hata\Pages\Page` classes listed in `config/hata.php` →
  `pages`; `php artisan hata:page Reports` writes one to `app/Hata/Pages` (`App\Hata\Pages`) with its lines in
  `hata_pages.php` and `hata_permissions.php`. A module adds its own with `Hata::pages()->add(ReportsPage::class)` in
  `boot()`. A page may declare a form: `form()` with the same fields as a resource, `mount()` calling
  `$this->form->fill(…)`, and a public `save()` that stores `$this->form->getState()` where the page likes.
  Details: `docs/specs/hata-pages.md`, "A page with a form".
- **Permissions:** `app(PermissionRegistry::class)->register('shop', ['view', 'edit'], 'shop::permissions')` in a
  provider's `register()` or `boot()`; labels `shop::permissions.groups.shop` and `shop::permissions.items.shop.view`,
  falling back to the site's `hata_permissions.*`. The prefix defaults to `hata_permissions` (the site's own
  `lang/<locale>/hata_permissions.php`). Then `php artisan hata:permissions-sync`. Never through config
  (`docs/specs/roles.md`).
- **Settings pages:** see "Adding a settings section" below.
- **Public head (themes and modules):** write `@hataHead` once in the layout's `<head>` and fill
  `app(\Hata\Support\Seo\PageMeta::class)` from the controller (`setTitle()`, `setDescription()`, `setCanonical()`,
  `setImage()`, `setType('website'|'article')`, `setNoindex()`, `withoutTrackers()`); anything left empty falls back to the site's. **Scoped
  services (`PageMeta`, `HomePage`) are resolved per call**, as a method argument or `app()`, never held in a
  controller's constructor: the router caches controller instances, which would keep the first request's state
  (`docs/specs/content.md`).
- **Admin extension points:** `Hata\Hata` is the one entry point, used in a provider's `boot()` (the installer writes the
  site's `app/Providers/HataProvider.php`, class `App\Providers\HataProvider`, with a commented example of each):
  `Hata::menu()` (`->group()`, `->add(new AdminMenuItem(...))`; `docs/specs/admin-menu.md`), `Hata::topbar()`,
  `Hata::dashboard()` (widgets extending `Hata\Widgets\Widget` or a ready kind, `StatsOverviewWidget`,
  `ChartWidget`, `TableWidget`, `NoticeWidget`; `php artisan hata:widget` writes one to `app/Hata/Widgets`, a plain one
  with its view in `resources/views/hata/widgets`; `docs/specs/widgets.md`), `Hata::widgets($targets)` (header and
  footer widgets of any admin screen), `Hata::pages()` (a settings page is one too),
  `Hata::resources()`, `Hata::channels()` (the ways a public form's messages go on, a class implementing
  `Hata\Channels\Channel`; [inbox](inbox.md)), `Hata::features()` (parts of the site switched on and off; [features](features.md)), `Hata::trackers()` (counters loaded once a visitor agrees; [analytics](analytics.md)), `Hata::globalFields()` (fields of the whole site; [global-fields](global-fields.md))
  and `Hata::assets()`. Every registry has `add`, `remove`, `modify`, `has` and `find`, and
  `php artisan hata:admin` lists what they hold (`docs/specs/admin-extensions.md`). Aimed at a target
  (`content.*`, `content.posts`, `profile`, `register`, `resources.*`, `resources.<key>`, `resources.users`): `Hata::columns()`,
  `filters()`, `rowActions` (now `recordActions()`), `bulkActions()` and `formCards()` (with `FormCard::info()` for a card that only shows a
  view, in the area `top`, `main` or `side`); a content type switches parts of its form off with `without()`.
- **The site's folders and files under "hata".** What Hata writes into a site, or a site writes for Hata, is named
  under "hata" (decision 91): the classes in `app/Hata/{ContentTypes,Resources,Pages,Widgets}`, the provider
  `app/Providers/HataProvider.php`, the views `resources/views/hata/…`, and the lang files
  `lang/<locale>/hata_content.php`, `hata_resources.php`, `hata_pages.php` and `hata_permissions.php`. The lang files
  carry the prefix because Laravel reads a key without a dot as a whole group file: a site file `pages.php` would make
  a plain `__('Pages')` return an array. Hata prints its labels through `VendorTranslations::label()`, which falls back
  to the text in that case.
- **Admin routes:** middleware `web, auth, verified, can:admin.access`, prefix `config('hata.panel.path')`, names
  `admin.`; each page authorizes its own permission. Full Livewire pages use `#[Layout('hata::layouts.app')]`, Blade
  pages `<x-hata::layouts.app :title="…">`.
- **Admin assets:** `Hata::assets()->add('vendor/shop', ['resources/css/admin.css'])` (build directory
  under `public`, Vite entries; the manifest is looked for at `.vite/manifest.json`, then `manifest.json`; optional
  hot file and manifest name). The admin `<head>` prints them after Hata's own tags; an entry not built yet is left
  out (logged), never an error. The site's own admin classes go in `resources/css/admin.css`, registered as
  `Hata::assets()->add('build', ['resources/css/admin.css'])` by the provider `hata:install` writes
  (`docs/specs/widgets.md`, "Your own classes in the admin").
- **Blade components and layouts:** `<x-hata::admin.page-header>`, `<x-hata::admin.table>`, `<x-hata::confirm-modal>`, `<x-hata::admin.row-actions>`,
  `<x-hata::admin.empty-state>`, `<x-hata::admin.rich-text>`, `<x-hata::site-logo>`,
  `<x-hata::app-logo>`, …; layouts `<x-hata::layouts.app>`, `…app.sidebar`,
  `…app.header`, `…auth` (`.simple`, `.card`, `.split`), `…focus`; views `hata::layouts.app`, `hata::layouts.focus`,
  `hata::layouts.site`.
- **Livewire:** pages `hata::admin.{users,roles,content,blocks,media,settings,themes,resources}.*`, and Hata's own Hata pages `Hata\Livewire\Admin\ThemesPage`, the Maintenance cluster and pages `Hata\Livewire\Admin\Maintenance\*`, and the Account cluster `Hata\Pages\AccountCluster` with its pages (`Hata\Pages\AccountPage`, `Hata\Livewire\Account\*`);
  components `hata::media-picker`, `hata::translation-picker`, `hata::settings.{delete-user-form,delete-user-modal,two-factor-setup-modal,two-factor.recovery-codes}`.
- **Themes:** the look of the public pages is a theme in `themes/<key>/` (see "Making a theme" below and
  `docs/specs/themes.md`); a theme never edits or overrides a Hata file.
- **Overriding views:** a Blade view, component or layout is overridden at `resources/views/vendor/hata/<same path>`
  (e.g. `site/entry.blade.php` for the public record page). An overridden view stops receiving Hata's fixes, so the
  supported way is an extension point above, and a theme for the public look; override a public `site/*` view only for
  a small change on a site without a theme (a theme's view outranks it), admin views only with a reason. Livewire SFC
  pages (`resources/views/livewire/…`) cannot be overridden this way.
- **Translations:** a site's line in `lang/vendor/hata/<locale>/<group>.php` wins over Hata's.
- **Seeders:** the site's `DatabaseSeeder` calls `Hata\Database\Seeders\HataSeeder` (no `WithoutModelEvents` around
  it); the site's own seeders follow. The maintenance page lists the site's seeders (`docs/specs/maintenance.md`).
- **Migrations:** Hata's load from the package. Laravel's users, cache and jobs tables are the site's;
  `add_hata_columns_to_users_table` skips columns the site already has. Spatie's tables and the passkeys table are
  skipped when they exist. A site must not publish Fortify's two-factor migration or laravel/passkeys' migration after
  Hata's ran: Hata already ships those columns and that table, so the published one fails on a second create.
  From the first release on, a shipped migration is never edited.

## Making a theme

A theme is a folder in the site, `themes/<key>/`; the reference is `docs/specs/themes.md`. This guide makes one for a
small studio site with pages, posts, categories and tags.

**1. Write the starter.**

```bash
php artisan hata:theme studio --name="Studio"
```

It writes `themes/studio/` (the key is the folder name: lowercase letters, digits and hyphens, starting with a letter):
the manifest `theme.php`, `src/Theme.php`, a layout, a view for every kind of page (`home`, `entry`, `list`, `term`,
`errors/404`), a per-record template `templates/wide`, partials, `assets/css/theme.css` and `lang/<code>/trans.php`
for every content language. Open Admin → Themes: the theme is listed; "Preview" shows the site drawn by it, for you
only, and "Activate" makes it the site's. Everything below is an edit of these files; nothing in `vendor/` changes.

**2. Add settings.** In `theme.php` → `settings`, with the content field classes, in tabs (the starter has `look`
and `footer`; a plain list of fields instead of tabs gives one form):

```php
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\TextInput;

'settings' => [
    'contacts' => [
        'label' => 'theme::trans.tabs.contacts',
        'icon' => 'phone',  // optional, a Flux icon name
        'fields' => [
            TextInput::make('phone')->label('theme::trans.settings.phone'),
        ],
    ],
    'home' => [
        'label' => 'theme::trans.tabs.home',
        'fields' => [
            TextInput::make('tagline')->label('theme::trans.settings.tagline')->translatable(),
            MediaFile::make('hero_image')->label('theme::trans.settings.hero_image'),
        ],
    ],
    // ... the starter's look (scheme, accent) and footer (footer_text) tabs
],
```

Add the labels to `lang/en/trans.php` (and the other languages): `'tabs' => ['contacts' => 'Contacts', ...]` and
`'settings' => ['phone' => 'Phone', ...]`. Field names are unique across the tabs. Admin → Themes → Studio → Settings
now shows a tab each (`tagline` once per content language); Save stores the open tab and keeps the others. A view reads
them with `theme('phone')` or `$theme->setting('phone')`, at no query cost:

```blade
{{-- partials/header.blade.php --}}
@if (filled(theme('phone')))
    <a class="site-phone" href="tel:{{ preg_replace('/[^\d+]/', '', theme('phone')) }}">{{ theme('phone') }}</a>
@endif
<p class="site-tagline">{{ theme('tagline') }}</p>
```

A media setting holds a file id: `Hata\Models\Media::find(theme('hero_image'))?->url()` (one query, in the view that
needs it).

**3. Draw one type differently.** `types/posts/entry.blade.php` draws a post (pages keep `entry.blade.php`), with the
posts type's own `gallery` field in `$galleries['gallery']` and the terms it is filed under in `$terms`:

```blade
@extends('theme::layouts.main')

@section('strip')
    @include('hata::partials.site.preview-strip')
@endsection

@section('content')
    <article class="post">
        <h1>{{ $entry->title }}</h1>
        <div class="prose">{{ $body }}</div>

        @foreach ($galleries['gallery'] ?? [] as $image)
            <img src="{{ $image->thumbUrl() ?? $image->url() }}" alt="{{ $image->altFor(app()->getLocale()) }}" loading="lazy">
        @endforeach

        @foreach ($terms['categories'] ?? [] as $category)
            <a class="tag" href="{{ $category->url() }}">{{ $category->title }}</a>
        @endforeach
    </article>
@endsection
```

A type's own field of a site type (say `subtitle`) is `$entry->fieldValue('subtitle')`; the starter's
`partials/fields` lists every field. `types/posts/list.blade.php` draws the list at `/posts`, `terms/tags.blade.php` a
tag's page.

**4. Offer a template for one page.** In `theme.php` → `templates`:

```php
'landing' => ['label' => 'Landing page', 'types' => ['pages']],
```

and write `templates/landing.blade.php` (it receives the record's variables, as `entry` does). An editor now picks
"Landing page" in a page's form ("Attributes" → "Template"); the other pages keep the chain.

**5. Give a view data of its own.** In `src/Theme.php` (`namespace Themes\Studio;`), register a view composer in
`boot()`; it runs only when that view is drawn:

```php
use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Support\Facades\View;

public function boot(): void
{
    View::composer('theme::home', function ($view): void {
        $view->with('latest', Entry::query()
            ->ofType('posts')
            ->inLocale(app(ContentLocales::class)->current()->code)
            ->public()
            ->orderByDesc('published_at')
            ->limit(3)
            ->get(['id', 'type', 'locale', 'title', 'path', 'published_at']));
    });
}
```

`home.blade.php` then lists `$latest ?? []` with `$post->url()`. That is one query on the home page only. Plain
helpers go in `functions.php`, inside `namespace Themes\Studio;`.

**6. Style it.** Edit `assets/css/theme.css` (plain CSS, no build step); the layout links it with
`theme_asset('css/theme.css')`, whose `?v=` changes with the file. Hata's strips are styled by their stable classes
(`.hata-strip`, `.hata-strip__inner`, `.hata-strip--draft`, `.hata-strip--home-hint`). A theme that wants Tailwind or
bundled JavaScript uses the site's own Vite, with its inputs guarded so that removing the theme never breaks the
build (`docs/specs/themes.md`, "Building with Vite").

**7. Ship it.** The theme is site code: commit `themes/studio/` with the site. On a server that allows symlinks,
`php artisan hata:themes-link` lets the web server serve `assets/` (run it after every deploy and asset build); without it
Hata's route serves them, cached for a week.

**Rules a theme keeps.** It refers only to its own files (`theme::`, `theme_asset()`, `Themes\Studio\…`) and to
Hata's (`hata::`, Hata's classes), never to another theme's, so deleting any theme never breaks another one or the
site. It prints `@hataHead` in its layout's `<head>` and `@include('hata::partials.site.theme-preview-strip')` first
in `<body>`. Two strips, two places: `hata::partials.site.theme-preview-strip` (first in `<body>`) marks the preview of
a whole theme, while `hata::partials.site.preview-strip` (inside `@section('strip')`) marks one record's draft or
scheduled preview. Public pages stay plain Blade: no Livewire, Flux or admin JavaScript. Its `theme.php` declares no
functions or classes. A theme that throws while it boots or renders is logged once a day and the page is drawn by
Hata's built-in view, so a mistake never takes the site down; Admin → Themes shows why.

## Making a block type

A block type is a content type that is drawn inside the pages and never at an address of its own
(`docs/specs/blocks.md`). A site or module makes its own the way it makes a content type:

```bash
php artisan hata:content-type Notices --block   # app/Hata/ContentTypes/NoticesType.php, key notices
php artisan hata:permissions-sync
```

The command writes the class extending `Hata\Content\BlockType`, adds it to the site's `config/hata.php` →
`content.types` (publishing the file first if needed) and English lines to `lang/<locale>/hata_content.php` and
`hata_permissions.php`; `--key=` and `--icon=` apply, `--base` and `--tree` are refused (a block has neither). A module
registers its class with `app(ContentTypes::class)->register(new NoticesType)` from its provider instead. Then fill
`fields()` and, if the block needs no body, drop it with `without()`:

```php
use Hata\Forms\Components\{Link, TextInput};

protected function without(): array
{
    return [...parent::without(), 'body'];   // parent: seo and image
}

public function fields(): array
{
    return [
        TextInput::make('message')->required(),
        Link::make('link'),                    // a record, the home page, a type's list or a URL
    ];
}
```

Any field kind works, `Repeater` (rows of sub-fields) and `MenuItems` included; `shared()` keeps one value for every
language (never on a repeater or menu items, which belong to each translation). Labels go into
`lang/<locale>/hata_content.php` → `fields`, or a field's own `label('…')`.

**Its public view.** A block is drawn by the first view that exists of `theme::blocks.<key>` and `hata::blocks.<key>`,
so a site's own type needs one of:

- `themes/<theme>/blocks/notices.blade.php`: the theme in use draws it (each theme its own markup);
- `resources/views/vendor/hata/blocks/notices.blade.php`: the site draws it for every theme (Laravel's override
  folder of the `hata` view namespace; it must exist before the application boots, as for any override). A module
  adds its own folder to the namespace, `View::addNamespace('hata', __DIR__.'/../resources/views/hata')`, and ships
  `blocks/notices.blade.php` there. A module's folder is searched after Hata's own and the site's override folder, so
  it adds views for its own types and can never replace one Hata ships (`blocks/text`, `blocks/menu`, …): a site
  overrides those in `resources/views/vendor/hata/blocks/`, a theme in its `blocks/` folder.

The view receives `$block` (the record), `$fields` (each field's value ready to print: a `Link` is
`['url' => …, 'label' => …, 'current' => …]` or null, files are `Media` records, a repeater a list of rows), `$body`
and `$position`, and runs no query:

```blade
@if (filled($fields['message'] ?? null))
    <div class="hata-block hata-block-notices notice">
        {{ $fields['message'] }}
        @if ($fields['link'])<a href="{{ $fields['link']['url'] }}">{{ $fields['link']['label'] }}</a>@endif
    </div>
@endif
```

A block of a type with no view in either place prints nothing and is logged once a day. Editors then find the type on
Admin → Blocks (All blocks: its records among the other blocks, narrowed with the Type filter, `/admin/blocks/all?filter[type]=notices`,
and "New block" → Notices to write one; the type gets no menu item or list page of its own), choose its position and
where it shows in the Placement card, and order it on the Positions tab (a drag or up and down). Columns, filters and actions for All
blocks are registered on `content.@blocks` (a `visibleIn` or a check on the row's `type` keeps one to the notices); what is
registered on `content.notices` reaches the notices' form only.

## Adding a settings section

A few texts, contacts or files need no page of their own: declare them as [global fields](global-fields.md). A page of its own is for
settings with their own permission, their own actions or a value written over config.

A site or a module adds a tab to Site settings as an ordinary page of the cluster (`docs/specs/site-settings.md`, decision 105). Three parts: the setting keys, a `Hata\Pages\SettingsPage`, and its registration.

**1. Define the keys.** `app(SiteSettings::class)->define($key, ?$configPath, ?$cast, $encrypted)` in a provider's `register()` or `boot()`: the key, the config path its stored value is written over (null for a stored-only value the code reads itself with `SiteSettings::value()`, which decrypts and decodes it by its definition), a cast for the value that reaches config (`int`, `bool` or `array`) and `encrypted: true` for a secret (encrypted with `APP_KEY`). A key defined after the settings were applied is applied at once, so the order of providers does not matter. A key that is not defined is never stored (`put()` reports it).

**2. Write the page.** Extend `Hata\Pages\SettingsPage` and declare the form with Hata's fields; a field's name is the setting key.

- `title()`, and usually `navigationIcon()` and `navigationSort()` (Hata's tabs use 10 to 70; pick another number to place yours). The slug is the key without `-settings` (`ShopSettingsPage` is key `shop-settings`, served at `/admin/settings/shop`, named `admin.pages.shop-settings`).
- `permission()` is `settings.edit`; return another ability (the page's own permission, registered with `PermissionRegistry`) to give the tab to users who have only that. Every request of the page re-checks it.
- `form(): array` holds the fields. A secret is `TextInput::password()` (never filled, stored only when typed); an encrypted key on any other field is refused. A field named by an undefined key is a `LogicException` in `local` and `testing`. Fields show and hide with `visibleJs()`/`hiddenJs()`.
- Hooks, all optional: `mutateFormDataBeforeFill()`, `mutateFormDataBeforeSave()`, `changedData()`, `beforeSave()` (return false to stop, for a confirmation), `persist()` (store the changed keys; by default `SiteSettings::put()`; override it to call an action, to store several things together or to throw a `ValidationException` keyed `data.<field>`). Save runs the validated values through them and stores only the changed keys inside one transaction ([hata-pages](hata-pages.md#site-settings-settingscluster-and-settingspage)).
- Labels: a field without `label()` uses `hata_pages.<key>.fields.<name>` of the site's `lang/<locale>/hata_pages.php`, as every page does; plain strings and translation keys also work. Run `php artisan hata:permissions-sync` after registering a permission.

**3. Register it.** List the class in `config/hata.php` under `pages`, or in a provider's `boot()` with `Hata::pages()->add(ShopSettingsPage::class)`. Remove or change one of Hata's tabs the same way as any page: `Hata::pages()->remove('mail-settings')`, `Hata::pages()->modify('media-settings', fn ($entry) => $entry->with(order: 5))`. Hata's own pages keep their permission and their cluster for good (a `modify()` that changes either throws), so `remove()` and the menu order are what a site can change ([admin-extensions](admin-extensions.md), [hata-pages](hata-pages.md)).

```php
class ShopSettingsPage extends SettingsPage
{
    public static function register(): void   // called from a provider's boot()
    {
        app(SiteSettings::class)
            ->define('shop_currency', 'shop.currency')
            ->define('shop_api_token', 'shop.token', encrypted: true);

        app(PermissionRegistry::class)->register('shop', ['settings']);   // labels in the site's hata_permissions.php

        Hata::pages()->add(self::class);
    }

    public function title(): string { return 'Shop'; }

    public function navigationIcon(): string { return 'shopping-cart'; }

    public function navigationSort(): int { return 80; }

    public function permission(): ?string { return 'shop.settings'; }

    public function form(): array
    {
        return [
            Section::make('Prices')->schema([
                TextInput::make('shop_currency')->label('Currency')->required()->rules(['size:3']),
            ]),
            Section::make('Payment provider')->schema([
                TextInput::make('shop_api_token')->label('API token')->password()->revealable(),
            ]),
        ];
    }
}
```

A complete worked example, with its tests, is `tests/fixtures/ShopSettingsPage.php` and `tests/Feature/Admin/Settings/SettingsPageTest.php`. The menu item "Site settings" shows to a user who may open at least one tab, decided from permissions alone, so a user with only `shop.settings` sees the item with the one tab. For a tab that is not a form of settings (a page with a view of its own), write any `Page` whose `cluster()` returns `SettingsCluster::class`.

## Developing Hata

- The package is at `/Users/vitalii/Herd/hata`; the demo `/Users/vitalii/Herd/hata-demo` requires this checkout
  through a Composer path repository (`symlink: true`, `*@dev`) and is served by Herd at https://hata.test, so a change
  shows there at once. A site gets it with a release: push `main`, an annotated tag `vX.Y.Z` pushed to GitHub (Packagist updates through the
  GitHub hook). `npm run build` rewrites `dist/`; commit it with the
  source change.
- Shipped files: plain ASCII names only (no Livewire `⚡` prefix: macOS's `unzip` cannot extract UTF-8 names from the
  release zip and Composer's fallback needs `php-zip`; create components with `make:livewire --emoji=false`),
  guarded by `tests/Feature/Package/PackageFilesTest.php`; nothing runtime code reads may sit in an export-ignored
  path (`.gitattributes`).
- `php artisan migrate:fresh --seed` in the demo rebuilds it with the `HATA_*` super admin (the user runs database
  writes there).
- Tests: `composer test` (Pint, PHPStan level 7, Pest on Testbench). Suites `Unit`, `Feature`, `AdminPath`, `Panels`, `SeoRoutesOff`, `Install`;
  `Browser` is outside the default run (`defaultTestSuite` in `phpunit.xml`): `vendor/bin/pest --testsuite=Browser`.
- The browser suite (`tests/Browser`, `Tests\Fixtures\BrowserTestCase`) drives Chromium through Pest's browser plugin
  (`pestphp/pest-plugin-browser`, Playwright from npm) against the application served in the test's own process, so
  the test's transaction and in-memory SQLite are the page's. It covers what a Livewire test cannot: the drag and the
  keyboard moves of the menu editor (indent, outdent, the depth, Escape, right to left), a `Builder`'s blocks and a
  list inside a block, relationship rows (values follow their row) and Positions (drag, keyboard, undo). It runs the
  committed `dist/`, linked into the process's public folder, so `npm run build` first after a change to
  `resources/js` or `resources/css`. Once: `npm ci && npx playwright install chromium`. Playwright is held at `~1.63`:
  from 1.66 `playwright run-server` exits when its stdin closes, and the plugin starts it through Symfony Process
  with an empty stdin that is closed at once, so the server is gone before the first test connects. Lift the hold
  once the plugin keeps that stdin open (pestphp/pest-plugin-browser pull requests 348 and 350, open on 2026-12-16).
  Helpers on the case: `waitUntil($page, $js)`, `dragTo($page, $from, $to, $x, $y)` (a real pointer drag in steps; a
  negative `$y` counts from the target's bottom), `listed()`. A fixture content type the browser opens is listed in
  the case's `defineEnvironment()`, since the admin's content routes take only the keys known at boot. Screenshots of
  failed tests go to `tests/Browser/Screenshots` (ignored). Never `usleep()` or `sleep()` in a browser test: the
  application is served in the test's own process, so a sleep blocks the server too; wait on the page instead
  (`waitUntil()`, Playwright's `waitForFunction`). `pestphp/pest-plugin-browser` is held at `~5.3.0` because
  `BrowserTestCase::pageOf()` reads the plugin's private `$page`; check it when updating the plugin. It runs locally before a release, not in CI
  (decision 116).
  MySQL: `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=hata_testing DB_USERNAME=root vendor/bin/pest`;
  PostgreSQL: `DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=hata_testing DB_USERNAME=root vendor/bin/pest`.
  The suite migrates once per process, not once per test: SQLite stays `:memory:`, and `Tests\TestCase` turns off
  Testbench's reset of the in-memory database after each test (`setUpInteractsWithMigrations()`,
  `tearDownInteractsWithMigrations()`), so `RefreshDatabase` keeps the migrated connection and wraps every test in a
  transaction that is rolled back, as it already did on MySQL and PostgreSQL. Every test case shares one schema; a test
  that needs a different one changes it inside its test (DDL is transactional on SQLite and PostgreSQL; on MySQL it
  commits, so such a test drops its own tables after). Each `pest` process has its own storage and public folders
  (`<system temp>/hata-tests-<pid>`, set before the config loads and removed when the process ends), so the three
  databases' suites may run at the same time; a test's own temp folders go under `storage_path()` or carry a random
  part, and its cleanup never globs a folder another process may own. `pest --parallel` is broken in this setup.
  `seedRolesAndPermissions()` writes the permissions and system roles over empty tables in five batched queries (the
  command and `RoleSeeder` take ~120, ~60 ms a test); over tables that already hold rows it runs
  `hata:permissions-sync` and `RoleSeeder` themselves (`seedRolesAndPermissionsThroughSeeder()`), and
  `tests/Feature/Database/SeedRolesAndPermissionsTest.php` holds the two paths equal.
- CI (`.github/workflows/tests.yml`, push to `main` and pull requests, not for changes to `website/` alone; a newer
  push cancels the run still going): Pint and PHPStan; on PHP 8.5 a job that runs `npm ci && npm run build` and fails
  when `dist/` changes; the suite on PHP 8.5 and SQLite. Composer's downloads are cached (keyed on `composer.lock`).
  No database container and no browser download (decision 116): the MySQL and PostgreSQL suites, run in parallel with
  SQLite, and the browser suite run on the maintainer's machine, on PHP 8.4, before every release.
- The documentation site: `website/` (Astro Starlight, its own `package.json`; export-ignored), published to
  https://sliusardev.github.io/hata/ by `.github/workflows/docs.yml` on a push to `main` that touches `website/`
  or `docs/`. `website/scripts/sync.mjs` runs before every build and copies `docs/installing.md` (Installing and
  updating), `docs/theme-guide.md`, `docs/decisions.md` and every `docs/specs/*.md` (Reference) into pages, rewriting
  their relative links; those copies are git-ignored, so the documents are edited in `docs/` only. The hand-written
  pages are `website/src/content/docs/index.mdx`, `start/introduction.md`, `themes/overview.md` and
  `data/resources-and-pages.md`. Locally:
  `npm install && npm run dev` in `website/`.
- AI agents on client sites: `resources/boost/guidelines/core.blade.php`, which Laravel Boost adds to a site's
  guidelines when Boost is installed there.
