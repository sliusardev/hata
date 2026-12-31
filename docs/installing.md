# Installing and updating Hata

Hata (`sliusardev/hata`) is a content management framework (CMF) for Laravel, installed as a Composer package. It
gives a fresh Laravel app an admin panel, sign-in (with 2FA and passkeys), users, roles and permissions, site
settings, a media library, a maintenance page, content types (pages, posts, categories, tags, and your own) with their
public pages, themes, blocks and menus, an admin over your own models (resources) and your own admin pages, and an
English and Ukrainian interface. Hata's fixes reach a site with
`composer update`.

**Documentation: https://sliusardev.github.io/hata/** (getting started, the theme guide and the reference).

The contract behind this guide (every name and rule) is [docs/specs/package.md](specs/package.md); the design
decisions are in [docs/decisions.md](decisions.md).

## Requirements

- PHP 8.4+ with `intl`, and GD or Imagick (with WebP) for image optimization
- Laravel 13
- MySQL/MariaDB or SQLite
- No Node.js on the site: Hata's admin and site assets come prebuilt. No queue worker or cron is required either, so a
  site runs on shared hosting as well as on a VPS. Cron (`* * * * * php artisan schedule:run`) is worth having: it empties
  the trash, and it is what tries again to pass on a public form's message that could not be sent.
- Behind Cloudflare, a load balancer or another proxy: Laravel's trusted proxies set in `bootstrap/app.php`, or every visitor
  has the proxy's address and shares one limit of messages on a public form.

Hata brings Livewire 4, Flux (free; pinned to `~2.22.0` because its CSS is built into Hata's assets), Laravel Fortify
and spatie/laravel-permission as dependencies.

## Installing

### 1. Require Hata and run the installer

Hata is open source (MIT) in the public GitHub repository `sliusardev/hata`. On a fresh Laravel 13 app
(`laravel new site`, no starter kit), with the database configured in `.env`:

```bash
composer require sliusardev/hata
php artisan hata:install
```

Hata is listed on [Packagist](https://packagist.org/packages/sliusardev/hata), so no `repositories` entry, token or
SSH key is needed.

Hata follows semantic versioning; while it is `0.x`, a breaking change raises the minor version. Composer writes the
newest release into `composer.json` as `^0.x`, which takes that minor's fixes and never a breaking release. To move to
the next minor, run `composer require sliusardev/hata` again and read what changed under "Updating".

To create the first super admin without prompts, set `HATA_NAME`, `HATA_EMAIL` and `HATA_PASSWORD` in `.env`
(remove the password after the install), or pass `--name`, `--email` and `--password`. `--no-migrate` skips the
migrations. The installer refuses to run while the config is cached (`php artisan config:clear` first).

What it does, each step safe to repeat:

- Adds `implements HataUser` and `use IsHataUser` to `app/Models/User.php`.
- Removes Laravel's `welcome` route and view (Hata's home page takes `/`) and Laravel's stock `public/robots.txt`
  (Hata serves `/robots.txt` and `/sitemap.xml`).
- Adds `configureDefaults()` to `app/Providers/AppServiceProvider.php`: immutable dates, strict password rules in
  production and `DB::prohibitDestructiveCommands()` in production. These are your site's defaults; Hata does not
  depend on them.
- Writes `app/Providers/HataProvider.php`, your own provider for extending the admin (`Hata::menu()`,
  `Hata::columns()`, `Hata::widgets()`, `Hata::formCards()`, …; every example in it commented out but the admin CSS line below), and lists it in
  `bootstrap/providers.php`.
- Writes `resources/css/admin.css` (the Tailwind classes of your own admin code that Hata's built CSS lacks), adds it
  to the `input` list in `vite.config.js`, and the provider it writes registers it
  (`Hata::assets()->add('build', ['resources/css/admin.css'])`). Run `npm install && npm run build` (or `npm run
  dev`) for your classes to appear; until then the admin works without them. Details: `docs/specs/widgets.md`, "Your
  own classes in the admin".
- Makes `database/seeders/DatabaseSeeder.php` call `Hata\Database\Seeders\HataSeeder` (and drops the skeleton's Test
  User and `WithoutModelEvents`).
- Ensures `composer.json` → `post-autoload-dump` runs `vendor:publish --tag=hata-assets --force` right after
  `package:discover` (so `composer install` publishes the assets too), and `post-update-cmd` runs
  `vendor:publish --tag=laravel-assets --force` and `view:clear`.
- Publishes `config/hata.php` and the assets (`public/vendor/hata`), runs the migrations, syncs the permissions and
  roles, creates the super admin, stores the site's first content language, and creates the storage link.

It ends with a report: every step is `done`, `already done`, `skipped`, `failed` or `do by hand`. A file it cannot
follow (because you changed it) is left untouched, and the report prints the lines to add yourself. The command
exits with 1 when a step failed, and with 0 otherwise.

### 2. Web server

Uploaded images are static files under `/storage/media/` (after `php artisan storage:link`, which the installer runs;
on hosting without symlinks, use Admin → Site settings → Media → "Create the storage link", and until then images go
through the app, only slower). Hata's assets are static files under `/vendor/hata/`.

**Apache:** copy `vendor/sliusardev/hata/stubs/htaccess` to `public/.htaccess`. It is Laravel's file plus a week of
caching and `X-Content-Type-Options: nosniff` for images under `storage/media/`, and a year of
`Cache-Control: public, max-age=31536000, immutable` for Hata's assets under `vendor/hata/assets/`, whose names carry
a content hash, and a week of caching for a theme's files under `themes/` (all rules assume the site is at the domain
root). A site that keeps its own `.htaccess` copies the three `mod_headers` blocks from the end of the stub.

**nginx:** add to the site's `server` block, before the generic `location /` (an `add_header` inside a `location`
replaces the ones inherited from the `server` block, so keep both lines):

```nginx
location ^~ /storage/media/ {
    add_header Cache-Control "public, max-age=604800";
    add_header X-Content-Type-Options nosniff;
    try_files $uri /index.php?$query_string;
}

location ^~ /vendor/hata/assets/ {
    add_header Cache-Control "public, max-age=31536000, immutable";
    try_files $uri =404;
}

location ^~ /themes/ {
    add_header Cache-Control "public, max-age=604800";
    add_header X-Content-Type-Options nosniff;
    try_files $uri /index.php?$query_string;
}
```

The media fallback sends a request for a missing file to Laravel, so an address handed out before the link broke still
answers; the themes block does the same, so a theme's files are served by Hata's route until `php artisan hata:themes-link`
links them (re-run it after every deploy and asset build: it checks the folder only when it links it, and refuses one
holding dot files or files a server could run). The `^~` prefix keeps nginx's PHP location away from `/themes/`.
Without these rules browsers still cache the files, because the file names change with every edit.

### Deploying

A deploy that pulls the code and installs from the lock file (`git pull && composer install --no-dev`) needs no
step for Hata's assets: Composer runs `post-autoload-dump` on every install and update, and its
`vendor:publish --tag=hata-assets --force` line (added by the installer) copies the built assets of the installed Hata
to `public/vendor/hata`. `composer update` also runs `post-update-cmd` (every package's assets again, and
`view:clear`). Without the publish the views print tags for hashed files that are not there, and the admin and the
site load without CSS and JavaScript.

What runs automatically is the publish (and `view:clear` on update). The rest is `deploy.sh`, which the installer
writes into the site: on the server, `./deploy.sh`.

It closes the site (maintenance mode), takes the branch's newest code, installs without dev packages, builds with
npm, migrates, stores new permissions, caches, restarts the queue worker and opens the site. A step that fails leaves
the site closed. The server needs git, PHP, Composer, Node with npm and a filled `.env`; another PHP is named as
`PHP=/usr/bin/php8.4 ./deploy.sh`. The file is the site's own: change it freely, no update touches it.

On a new server, run it once and then, by hand: `php artisan db:seed --force`, `php artisan storage:link`,
`php artisan hata:admin-create`, cron (`schedule:run` every minute) and a queue worker.

### Shared hosting without SSH

Install locally (or in CI) with `composer install --no-dev`, upload the code with `vendor/` and `public/vendor/hata`,
set `HATA_*` in `.env`, run `php artisan migrate --force && php artisan db:seed --force` from the hosting panel, then
remove `HATA_PASSWORD`. Later migrations can run from Admin → Maintenance. With `QUEUE_CONNECTION=sync`, long media
tasks run in the open admin page, or with `php artisan hata:media-optimize` / `hata:media-move-disk`. With a real queue, run a
worker (public forms' messages are passed on through it too; without one cron does it) and use one shared cache store (database, redis or file, not `array`): media jobs use cache locks.

## Testing your site

Hata's home page and settings live in the database, so a test that opens a public page migrates it first. Laravel's
stock `tests/Feature/ExampleTest.php` does not, and fails after the install with `no such table: entries`: add
`use RefreshDatabase;` to it (or delete it).

Stored site settings are applied when the application boots, which in a test is before the database is migrated and
seeded. A test that relies on what the seeder stores applies them again:

```php
use Hata\Support\Settings\SiteSettings;

protected bool $seed = true;

protected function setUp(): void
{
    parent::setUp();

    app(SiteSettings::class)->apply();
}
```

## Updating

```bash
composer update sliusardev/hata   # post-update-cmd republishes public/vendor/hata and clears compiled views
php artisan migrate               # or Admin → Maintenance → Run migrations
php artisan db:seed --force       # only when an update adds permissions; safe to repeat (or hata:permissions-sync)
```

Keep the `post-autoload-dump` publish and both `post-update-cmd` lines: without the publish the admin runs old CSS/JS
against new views (or none at all after `composer install`), and without `view:clear` compiled views can keep stale
component names. After changing `.env` or `config/hata.php` on a site that
caches its config and routes, run `php artisan optimize` (or Admin → Maintenance → Rebuild caches).

### What changed in v0.44.0

Run `php artisan migrate`, then `php artisan hata:permissions-sync`. Channels and the delivery log are no longer the
forms' own, so these are renamed:

| Before | Now |
|---|---|
| permissions `form-channels.*` | `channels.*` (the migration moves roles' grants) |
| `hata:forms-deliver` | `hata:deliver` (Hata schedules it itself; change a cron line of your own) |
| tables `inbox_channels`, `inbox_deliveries` | `channel_connections`, `channel_deliveries` |
| `Hata\Models\InboxChannel`, `InboxDelivery` | `ChannelConnection`, `ChannelDelivery` |
| `FormChannelResource`, `/admin/form-channels` | `ChannelResource`, `/admin/channels`, in the menu group "Messages and channels" |

Deliveries waiting in the queue during the update are picked up by cron. New permissions `outgoing-messages.view|edit`
are for [message templates](specs/outbox.md).

### What changed in v0.29.0

- Run `php artisan migrate` (or Admin → Maintenance → Run migrations, which opens before the table exists): Hata
  creates Laravel's `notifications` table for the bell (skipped when the site already has one). The user model needs
  `Illuminate\Notifications\Notifiable` (the installer's stub has it).
- Toasts are Hata's own: `Hata\Support\Toast`, `<x-hata::flash-toast>` and Flux's `Flux::toast()` / `$flux.toast()`
  are gone. Send `Hata\Notifications\Notification::make()->title('Saved')->success()->send()` in PHP and
  `window.Hata.notify({title: 'Saved', status: 'success'})` in JS; the same object goes to the bell with
  `->sendToDatabase($user)`. A view that overrides a Hata layout replaces `<flux:toast.group>` and
  `<x-hata::flash-toast />` with `<x-hata::notifications.toasts />` and `<x-hata::notifications.flash />`.
- A site's own `Flux::toast()` and `$flux.toast()` calls now show nothing: Hata's layouts no longer draw Flux's toast
  group. Move them to `Notification::make()…->send()` / `window.Hata.notify()`.
- The bell is on in the admin panel (`->databaseNotifications()`), with no polling: the count is read when a page
  loads (`->databaseNotificationsPolling('30s')` turns polling on); read notifications are pruned after 30 days
  (`hata.notifications.prune_read_after_days`).

## Configuration

`config/hata.php` (published by the installer, or `php artisan vendor:publish --tag=hata-config`) has these sections:

- `panel`: the admin panel's path, interface languages, registration, the default role of registered users, the
  display timezone, colors, logos, the initial admin (`HATA_*`), and the width and alignment of its pages (below).
  Before 0.9 this section was `admin` and the path's variable `HATA_ADMIN_PATH`: rename both in a site's files.
- `content`: the content types, the trash period, reserved slugs, the transliterators of slugs (below).
- `media`: the disk (`HATA_MEDIA_DISK`), optimization, upload limits, thumbnails.
- `seo`: the sitemap and robots switches (`HATA_SITEMAP`, `HATA_ROBOTS`).
- `resources` and `pages`: your resources and Hata pages (below).
- `themes`: the themes folder.

Keys missing from your file keep Hata's defaults, so a file published by an older Hata keeps working. Lists
(`content.types`, `content.reserved_slugs`, `resources`, `pages`) and `panel.interface_locales` replace Hata's value as a whole. Values saved
in Admin → Site settings override the file and `.env`.

### Admin path

The admin answers at `/admin` unless the site picks another path, so bots probing `/admin` find nothing. Set
`HATA_PANEL_PATH=cp-7f3k` in `.env` (one segment of lowercase letters, digits and hyphens; not a language code, a language
prefix such as `ua`, or an address another route uses, otherwise Hata refuses to register its routes and names the reason), then rebuild the
route cache with `php artisan optimize`. The `/admin` slug is then free for content. It is config only, never a site
setting, so a wrong value can't lock you out.

### Page width

Every admin page's central area (its header, table or form) keeps its own width, aligned left, until you choose
otherwise: `panel.max_content_width` (`'full'` or `'3xl'`, `'4xl'`, `'5xl'`, `'6xl'`, `'7xl'`, `'screen-2xl'`) and
`panel.content_alignment` (`'left'` or `'center'`) for the whole admin, or `maxContentWidth()` and
`contentAlignment()` on a resource, a content type or a Hata page for its own pages. A button in each page header
switches between left, centered and full width; the browser remembers the choice per section. Details:
`docs/specs/admin-extensions.md` → "Content width and alignment".

### Languages

The **interface** (admin, account settings, sign-in) is in English and Ukrainian; each user picks one under Settings →
Language. To add one, list it in `config/hata.php` → `panel.interface_locales` (for example `'pl' => 'Polski'`) and
translate every file of `vendor/sliusardev/hata/resources/lang/en` into `lang/vendor/hata/pl/`. To change a single line,
put just that key in `lang/vendor/hata/<locale>/<file>.php`. Laravel's validation, password and pagination lines are
read Laravel first, then Hata, then your `lang/`, so your own line wins.

The **content** languages of the public site are a separate list, chosen in Admin → Site settings → Languages from a
built-in catalogue. The installer stores the interface default as the first one. Details:
`docs/specs/languages.md`.

A new record's **slug** is made from its title in the record's language. Ukrainian follows Ukraine's passport standard
(KMU resolution No. 55 of 2010): "Віталій Слюсар" → `vitalii-sliusar`, "Київ" → `kyiv`. Every other language gets
Laravel's `Str::slug()` rules for it. To use another standard for a language, or to add one, point
`content.transliterators` at a class that implements `Hata\Contracts\Transliterator`:

```php
'transliterators' => [
    'uk' => \App\Support\Dstu9112Transliterator::class, // or null for Laravel's rules
    'ru' => \App\Support\RussianTransliterator::class,
    // '*' => …, for every language without its own
],
```

Saved slugs never change; only new ones follow the rule.

## Using the admin

- **Roles and permissions:** the system roles `super-admin`, `admin`, `editor` and `author` are created by the seeder.
  Code checks permissions (`can('users.edit')`), never role names; a super admin passes every check. Protection rules
  stop removing the last super admin, changing your own roles, deleting yourself and granting what you don't have.
- **Registration** is off by default. Turn it on in Admin → Site settings (or `HATA_REGISTRATION_ENABLED=true`);
  registered users get the role chosen there, none by default.
- **Site settings** hold the site name, languages, content types (on and off), timezone, email (SMTP), the light and
  dark logo (picked from the media library), the color scheme and media storage.
- **Media library:** rasters are optimized to WebP and served as static files; SVG, documents and kept originals stay
  private and go through the app. Upload limits default to 30 MB per image and 20 MB per document; set PHP's
  `upload_max_filesize` and `post_max_size` to at least `32M`. AVIF and HEIC need an Imagick that decodes them.
  Optional S3-compatible storage (S3, R2, B2, Spaces, MinIO) is set up under Site settings → Media, and existing
  files move between disks with Admin → Media → Move or `php artisan hata:media-move-disk s3|public`. Details:
  `docs/specs/media.md`.
- **Themes:** Admin → Themes lists the themes in the site's `themes/` folder, activates one (or Hata's built-in
  look), previews an inactive one for you only, and edits each theme's settings (permission `themes.manage`). See
  "Themes" below.
- **Blocks:** Admin → Blocks holds pieces of content drawn inside the public pages rather than at an address of their
  own (texts, contacts, sliders, menus, and your own kinds), written and translated like pages. Each block's form
  places it in a position of the theme in use (a header, a footer) and says where it shows: every page, only some,
  all but some, or the pages of chosen content types. The Positions tab shows what is placed where; drag a block by its handle (or use up and down) to reorder it.
  See "Blocks" below.
- **Data:** your own models (resources) and your own admin pages (Hata pages), in the Data group of the menu. See
  "Your own data: resources and Hata pages" below.
- **Maintenance** (super admin only; the permission `maintenance.run` is reserved): run pending migrations, one of
  the site's seeders, clear or rebuild the caches, read and delete log files; every run is journaled. If "Rebuild
  caches" ever leaves the site unable to open, delete the files in `bootstrap/cache/` (keep `.gitignore`).

Commands, all named `hata:<thing>`: `hata:install`, `hata:admin-create`, `hata:admin`, `hata:permissions-sync [--prune]`,
`hata:content-type`, `hata:resource`, `hata:page`, `hata:widget`, `hata:theme`, `hata:themes-link`,
`hata:content-check`, `hata:content-reindex-search`, `hata:resources-reindex-search`, `hata:resources-prune-trash`,
`hata:media-optimize`, `hata:media-move-disk`, `hata:media-prune-deleted` (the list with what each does:
`docs/specs/package.md`, "Commands"). Upgrading from 0.8? Many names changed in 0.9.0: see "Renamed in 0.9.0" in
`docs/specs/package.md`.

## Extending Hata

Extend through these points instead of editing `vendor/` or copying Hata's files; everything here keeps receiving
Hata's fixes. A module package (such as a shop) uses the same API from its service provider.

### Content types

Pages, posts and their taxonomies (categories, tags) are content types. Add your own:

```bash
php artisan hata:content-type Recipes          # flat, at /recipes
php artisan hata:content-type Docs --tree      # a tree, like pages
php artisan hata:permissions-sync
php artisan hata:content-check                      # no existing page is hidden by the new base
```

The command writes `app/Hata/ContentTypes/RecipesType.php`, adds it to your `config/hata.php` → `content.types` (publishing
the file first if needed) and adds English lines to `lang/<locale>/hata_content.php` and
`lang/<locale>/hata_permissions.php` for every interface language, for you to translate. Then give the new permissions to roles on the Roles page.

A type's extra fields are its `fields()` method; no migration is needed (values are stored as JSON on the record):

```php
use Hata\Forms\Components\{Gallery, Select, TextInput};

public function fields(): array
{
    return [
        TextInput::make('subtitle'),
        TextInput::make('price')->numeric()->required()->shared(),   // shared: one value for every translation
        Select::make('size')->options(['s' => 'Small', 'l' => 'Large']),
        Gallery::make('gallery'),
    ];
}
```

Add each field's label to `lang/<locale>/hata_content.php` → `fields`. A taxonomy is a type whose `taxonomyOf()` returns
the types it files (`['posts']`); that one method adds a card to their form, a column and filter to their list, a
menu item and a public page per term. A type's labels are read from your `lang/<locale>/hata_content.php`; a module's type returns its
own namespace from `translationPrefix()` (`'shop::'`). Types are switched off without being removed in Site settings
→ Content types. Details: `docs/specs/content.md`; every field kind: [docs/specs/forms.md](specs/forms.md).

### Your own data: resources and Hata pages

A **resource** puts one of your own Eloquent models into the admin: a list with search, sorting and filters, a create
and edit form, a menu item and four permissions. The table, the migration and the relations are yours; Hata draws what
the class describes and needs no column of its own (only an auto-incrementing integer key). It is the place for data
with real columns and relations, such as a catalogue, the requests a form sends, or orders.

```bash
php artisan hata:resource Equipment     # reads the model's table and fills the form and the list from it
php artisan hata:permissions-sync
```

```php
namespace App\Hata\Resources;

use App\Models\Equipment;
use Hata\Forms\Components\{Select, TextInput, Toggle};
use Hata\Resources\Resource;
use Hata\Tables\Columns\{IconColumn, TextColumn};
use Hata\Tables\Filters\{SelectFilter, TernaryFilter};

class EquipmentResource extends Resource
{
    public static string $model = Equipment::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required()->searchable(),
            Select::make('category_id')->relationship('category', 'name'),   // a select of the categories, a search dialog above 200
            Toggle::make('featured')->aside(),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable()->searchable(),
            TextColumn::make('category.name'),                  // eager-loaded once, no query per row
            IconColumn::make('featured')->boolean(),
        ];
    }

    public function filters(): array
    {
        return [SelectFilter::make('category')->relationship('category', 'name'), TernaryFilter::make('featured')];
    }
}
```

The class is listed in `config/hata.php` → `resources`, and its labels live in `lang/<locale>/hata_resources.php`. The
list lives at `/admin/resources/equipment`. Rows of a `hasMany` relation are edited inside the form
(`Repeater::make('specs')->relationship()->schema([...])`) or listed under the record by a relation manager
(`getRelations()`), and a resource may be read-only,
for data that is not in your database at all.

A **Hata page** is an admin page that is not a model's form: a report, a tool, a screen of numbers. It is declared like
a resource, gets a route, a menu item and a permission, and shares the resource list's header and table:

```bash
php artisan hata:page QuotesReport      # app/Hata/Pages/QuotesReportPage.php, at /admin/quotes-report
```

```php
namespace App\Hata\Pages;

use App\Models\QuoteRequest;
use Hata\Pages\Page;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\DateFilter;

class QuotesReportPage extends Page
{
    public static string $model = QuoteRequest::class;

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable(),
            TextColumn::make('status')->badge(['new' => 'sky', 'done' => 'green']),
            TextColumn::make('created_at')->date()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [DateFilter::make('created_at')];
    }
}
```

A page with more than a table overrides `render()` and uses `<x-hata::admin.page-header>` and `<x-hata::admin.table>`.
A page may also declare a `form()` with the same fields as a resource (a company profile, an integration's keys):
`mount()` calls `$this->form->fill($model)`, and the page's own `save()` stores `$this->form->getState()` where it
likes.
Both are extended like the rest of the admin (columns, actions, form cards on `resources.<key>`). Details:
[docs/specs/resources.md](specs/resources.md) and [docs/specs/hata-pages.md](specs/hata-pages.md).

### Widgets

The dashboard and every other admin screen show widgets: stats with a sparkline, Chart.js charts, tables of records,
notices, or a card with a view of your own. `php artisan hata:widget Orders --stats` (or `--chart`, `--table`,
`--notice`, none for a plain one) writes `app/Hata/Widgets/OrdersWidget.php` and prints the line that lists it:
`Hata::dashboard()->add(OrdersWidget::class)` for the dashboard, or with `--resource=equipment` the resource's
`getHeaderWidgets()` and `Hata::widgets('resources.equipment')`. A dashboard of your own, with a filters form, is a
subclass of `Hata\Pages\Dashboard`. Details: [docs/specs/widgets.md](specs/widgets.md).

### Notifications

`Notification::make()->title(…)->body(…)->success()->actions([Action::make('view')->url($url)])` is shown as a toast
with `->send()` and kept under the bell in the admin's top bar with `->sendToDatabase($users)`
(`Hata\Notifications\Notification`, `Hata\Actions\Action`, Filament's names). The bell does not poll: its
count is read when a page loads (`->databaseNotificationsPolling('30s')` on a panel turns polling on). A Laravel
notification of your own reaches the bell through the `ShowsInHataBell` trait. Details:
[docs/specs/notifications.md](specs/notifications.md).

### Permissions

```php
use Hata\Support\Permissions\PermissionRegistry;

// in a service provider's register() or boot()
$this->app->make(PermissionRegistry::class)->register('reports', ['view', 'export']);                  // site: lang/*/hata_permissions.php
$this->app->make(PermissionRegistry::class)->register('shop', ['view', 'edit'], 'shop::permissions');  // module
```

Labels are `groups.<group>` and `items.<group>.<action>` in that translation file (the site's `hata_permissions.php`
by default). Run `php artisan hata:permissions-sync` (`--prune` removes permissions no longer registered).

### Your own admin routes, menu and assets

A report or a tool is a Hata page (above), with its route, menu item and permission made for you. For anything else:

```php
// routes: the admin middleware, path and names
Route::middleware(['web', 'auth', 'verified', 'can:admin.access'])
    ->prefix(config('hata.panel.path'))
    ->name('admin.')
    ->group(function () {
        Route::livewire('reports', 'reports.index')->middleware('can:reports.view')->name('reports.index');
    });
```

```php
use Hata\Hata;
use Hata\Support\Admin\AdminMenuItem;

// in app/Providers/HataProvider.php → boot() (or a module's provider)
Hata::menu()->add(new AdminMenuItem(
    key: 'reports',
    label: 'reports.menu',                 // a translation key or plain text
    icon: 'chart-bar',                     // a Flux icon
    route: 'admin.reports.index',
    permission: fn ($user) => $user->can('admin.access') && $user->can('reports.view'),
    group: 'administration',               // platform, content, administration, account, or your own group()
    order: 50,
));

// a module's own prebuilt CSS/JS (published under public/vendor/shop), printed after Hata's in the admin <head>
Hata::assets()->add('vendor/shop', ['resources/css/admin.css']);
```

A full-page Livewire component uses `#[Layout('hata::layouts.app')]`; a Blade page wraps itself in
`<x-hata::layouts.app :title="__('reports.title')">`. Hata's components are yours to use:
`<x-hata::admin.page-header>`, `<x-hata::admin.table>`, `<x-hata::confirm-modal>`, `<x-hata::admin.row-actions>`, `<x-hata::admin.empty-state>`, `<x-hata::admin.rich-text>`,
`<x-hata::site-logo>`, the layouts `<x-hata::layouts.app>`, `<x-hata::layouts.auth>` and
`<x-hata::layouts.focus>`, and the Livewire media picker `hata::media-picker`. Menu details:
`docs/specs/admin-menu.md`.

### Themes

A theme gives the public site its own look, as in WordPress or Joomla, without editing or overriding a Hata file. It
is a folder in the site, `themes/<key>/`, with a `theme.php` manifest, Blade views (`layouts/`, `entry`, `list`,
`term`, `home`, `types/<type>/…`, `terms/<taxonomy>`, `templates/<key>` for one record, `errors/404`), its own strings
in `lang/<locale>/<group>.php`, plain CSS and images in `assets/`, and optionally its own classes (`src/`) and settings
fields. Every kind of page a theme does not draw keeps Hata's built-in view, and deleting a theme never breaks another
one or the site.

```bash
php artisan hata:theme studio --name="Studio"   # a working starter theme in themes/studio
php artisan hata:themes-link                         # optional: let the web server serve the themes' assets/
```

Then Admin → Themes: preview it, edit its settings, activate it. The guide with a worked example is in
`docs/specs/package.md` ("Making a theme"); the reference is `docs/specs/themes.md`.

### Blocks

A theme declares its positions in `theme.php` (`'positions' => ['header' => 'Header', 'footer' => 'Footer']`) and
prints each in its layout with `@hataBlocks('footer')`; the theme made by `hata:theme` already does. Hata draws the
blocks placed there with its own plain views (`hata::blocks.<type>`), unless the theme has `blocks/<type>.blade.php`.
Add your own kind of block:

```bash
php artisan hata:content-type Notices --block   # app/Hata/ContentTypes/NoticesType.php
php artisan hata:permissions-sync
```

Its fields are `fields()`, as for a content type (`Repeater` and `MenuItems` hold lists), and its public view is
`blocks/notices.blade.php` in the theme or `resources/views/vendor/hata/blocks/notices.blade.php` in the site. The
guide is in `docs/specs/package.md` ("Making a block type"); the reference is `docs/specs/blocks.md`.

### View overrides

The public pages are Blade views: `hata::layouts.site`, `hata::site.entry` (a record), `hata::site.list` (a type's
list), `hata::site.term` (a term) and `hata::site.home` (the home page when none is chosen). Laravel lets a site
override any of Hata's Blade views, components and layouts by putting a file at the same path under
`resources/views/vendor/hata/`, for example `resources/views/vendor/hata/site/entry.blade.php`. A layout of your own
prints the head with `@hataHead`, and a controller of your own fills `Hata\Support\Seo\PageMeta` (see
`docs/specs/package.md`).

**An overridden view stops receiving Hata's fixes:** your copy is used from then on, whatever Hata changes in its own.
Prefer the extension points above, and a theme for the look of the public pages; override a public view only for a
small change on a site without a theme (a theme's view outranks it), and admin views only with a good reason.
Livewire pages (the admin's screens under `resources/views/livewire`) cannot be overridden this way.

### Seeders and migrations

Your `DatabaseSeeder` calls `HataSeeder` (the installer writes it) and then your own seeders; don't wrap it in
`WithoutModelEvents`. Hata's migrations load from the package; add your own as usual. Don't publish Fortify's
two-factor migration or laravel/passkeys' migration: Hata already creates those columns and that table, and the
published copies would fail.

### What a site accepts by installing Hata

Hata is a framework for whole sites, not a library, so a few site-wide mechanisms come with it: its routes (`/`, the
content fallback, which any route of yours beats, sign-in, `/settings`, the admin, media), `SetLocale` on the `web`
group, the content lookup before the session starts, site settings written over `app.name`, `app.locale`, `mail.*` and
the S3 disk, a handler for missing translation keys (a site that needs its own calls
`Hata\Support\Translation\VendorTranslations::translate()` from it), global validation attribute names, a morph map
for its models, and a super admin who passes every permission check. It also sets these config values over the site's
own files: Fortify's `features`, `views`, `home`, `middleware`, `limiters` and `lowercase_usernames` (a site's
`config/fortify.php` values for them are ignored), `images.default` (imagick or gd) and Livewire's
`temporary_file_upload.rules`. The site's user model gets `Hata\Policies\UserPolicy` as its exact policy, which beats
an `App\Policies\UserPolicy` Laravel would guess and a `#[UsePolicy]`: a site that needs its own extends
`Hata\Policies\UserPolicy` and registers it with `Gate::policy()` in its `AppServiceProvider::boot()` (it runs after
Hata's). The full list: [docs/specs/package.md](specs/package.md#what-a-site-accepts-by-installing-hata).

## Developing Hata

This repository is the package; `/Users/vitalii/Herd/hata-demo` is the app to look at it in a browser, served by Herd
at https://hata.test. The demo requires this checkout through a Composer path repository (symlink), so a change shows
there at once:

```json
"repositories": [{"name": "hata", "type": "path", "url": "../hata", "options": {"symlink": true}}],
"require": {"sliusardev/hata": "*@dev"}
```

A site gets a change with a release: push `main`, then tag it (`git tag -a vX.Y.Z -m "…" && git push origin vX.Y.Z`;
while `0.x`, a fix raises the last number, a breaking change the middle one).

`php artisan migrate:fresh --seed` in the demo rebuilds it with the `HATA_*` super admin from its `.env`.

### Rules for the files Hata ships

A site receives Hata as a zip archive from GitHub, so every file must survive any unzip:

- **Plain ASCII file names only.** No Livewire `⚡` prefix on component files (Livewire finds `name.blade.php` and
  `⚡name.blade.php` alike), no Cyrillic or other non-ASCII names. macOS's `unzip` cannot extract UTF-8 names, and
  Composer's fallback needs `php-zip`, which some hosts lack. Create components with
  `php vendor/bin/testbench make:livewire … --emoji=false`, or rename the file. `PackageFilesTest` fails on any
  non-ASCII name under `src`, `config`, `database`, `resources`, `routes`, `stubs` or `dist`.
- **Nothing a site needs may sit in an export-ignored path** (`.gitattributes`: `tests`, `workbench`, `docs`,
  `resources/css`, `resources/js`, the build and tool configs). Runtime code reads only `src`, `config`, `database`,
  `resources/{views,lang,lang-framework,static,boost}`, `routes`, `stubs` and `dist`.

```bash
composer test           # Pint (check), PHPStan level 7, Pest on Orchestra Testbench (SQLite in memory)
composer lint           # format with Pint
npm ci && npm run build # rebuild dist/ after changing resources/css or resources/js; commit dist/ with the change
```

The drag and keyboard moves are tested in a real browser, a suite of its own outside `composer test`. Install
Playwright's Chromium once, build the assets, then run it:

```bash
npm ci && npx playwright install chromium
npm run build
vendor/bin/pest --testsuite=Browser
```

After a build, run `php artisan vendor:publish --tag=hata-assets --force` in the demo. To run the suite against MySQL,
create an empty database and override the connection (it may run at the same time as the SQLite run; don't use
`pest --parallel`):

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=hata_testing DB_USERNAME=root DB_PASSWORD= vendor/bin/pest
```

GitHub Actions runs Pint and PHPStan, checks that `npm run build` leaves `dist/` unchanged, and runs the suite on
PHP 8.5 against SQLite, on pushes to `main` and on pull requests. The MySQL, PostgreSQL and browser suites run locally
before a release.

## License

Hata is open-source software licensed under the [MIT license](../LICENSE).
