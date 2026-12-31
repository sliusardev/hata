<h1 align="center">Hata</h1>

<p align="center">
  <strong>A content management framework for Laravel, installed as a Composer package.</strong><br>
  An admin panel, multilingual content, themes, a media library and an admin for your own models: in one
  <code>composer require</code>.
</p>

<p align="center">
  <a href="https://github.com/sliusardev/hata/actions/workflows/tests.yml"><img src="https://github.com/sliusardev/hata/actions/workflows/tests.yml/badge.svg?branch=main" alt="Tests"></a>
  <a href="https://packagist.org/packages/sliusardev/hata"><img src="https://img.shields.io/packagist/v/sliusardev/hata" alt="Packagist version"></a>
  <a href="https://packagist.org/packages/sliusardev/hata"><img src="https://img.shields.io/packagist/php-v/sliusardev/hata" alt="PHP version"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue" alt="MIT license"></a>
</p>

<p align="center">
  <a href="https://sliusardev.github.io/hata/"><strong>Documentation</strong></a> ·
  <a href="docs/installing.md">Installing</a> ·
  <a href="docs/theme-guide.md">Theme guide</a> ·
  <a href="docs/specs">Reference</a>
</p>

<p align="center">
  <img src="docs/images/resource-list.webp" alt="A catalogue of products in the Hata admin, with publishing tabs, language chips and filters" width="100%">
</p>

## Why Hata

Hata turns a fresh Laravel app into a site with an admin panel. It is not a starter kit that you copy and then
maintain: the admin, the content, the themes and the media library live in the package, so its fixes reach your site
with `composer update`. Your own code stays in your app: your models, content types, admin pages and theme.

- **Your site stays Laravel.** Routes, models, migrations, Blade and Livewire work as they always do. Hata adds to
  them and never asks you to leave them.
- **Multilingual from the start.** Every record is written per language and linked to its translations. Each
  language can have its own address prefix (`/ua/…`), and pages get `hreflang` tags and a language switcher.
- **Runs on simple hosting.** The admin's assets come prebuilt, so the site needs no Node.js, no queue worker and no
  cron. It runs on shared hosting as well as on a VPS.
- **Built to be fast.** Public pages are plain Blade with their own small stylesheet, and each list in the admin
  loads with a fixed number of queries.

## Features

<table>
  <tr>
    <td width="50%"><img src="docs/images/content-edit.webp" alt="Editing a page: the rich text editor, publication and the language card"></td>
    <td width="50%"><img src="docs/images/resource-form.webp" alt="A product form with its translations"></td>
  </tr>
  <tr>
    <td><sub>A page in the editor, with its translations</sub></td>
    <td><sub>Your own model in the admin, with its translations</sub></td>
  </tr>
  <tr>
    <td><img src="docs/images/media.webp" alt="The media library with folders"></td>
    <td><img src="docs/images/dark.webp" alt="The posts list in dark mode"></td>
  </tr>
  <tr>
    <td><sub>The media library</sub></td>
    <td><sub>Dark mode</sub></td>
  </tr>
</table>

**Content**
- Pages, posts, categories and tags, plus content types of your own (`php artisan hata:content-type`), with extra
  fields and no migration.
- A rich text editor (Tiptap) whose output is cleaned on the server. You choose the buttons for each field.
- Drafts, scheduled publishing, a trash kept for 30 days, redirects when an address changes, and SEO fields.
- A new translation can start from an empty form or from a copy of another language.

**Your own data**
- **Resources** put your Eloquent models into the admin: a form, a table with filters, search and bulk actions,
  permissions and a menu item. They can also have translations, publishing and a trash.
- **Hata pages** are admin pages of your own: a report, a table or a settings form.
- Field kinds: text, select (searchable), toggle, date, color, rich text, media, gallery, link, repeater, and
  relationships.

**Site**
- **Themes** are folders in your site with their own settings, and each one can be previewed before you switch to it.
  A theme draws only the pages it wants to; Hata's built-in views draw the rest.
- **Blocks and menus**, placed in the positions a theme declares.
- A sitemap, `robots.txt`, `hreflang` tags and meta tags, printed for you.

**Forms and messages**
- **Public forms:** a form is an address, so any HTML form of your site can post to it. Messages are stored in the admin
  and passed on by email, Telegram, Slack or a webhook.
- **Messages the site writes** to its team and customers: declared in code, their words and channels edited in the admin.

**Online payments**
- A record of your site, or a sum you type in, is paid on the payment service's own page: monobank, WayForPay, LiqPay,
  Stripe, PayPal or Paddle, and any other service as one class of your own. Holds, part refunds and a history of every
  payment.

**Around the site**
- Redirects from old addresses, analytics counters with a cookie consent banner, structured data for search engines.
- Lists exported to XLSX and CSV.
- Parts of the site switched on and off, and fields of the whole site declared in code.
- Limits on the sign-in pages, a check for robots, a pause of all outgoing mail and blocked addresses.

**Admin**
- Users, roles and permissions (with a permission matrix), and sign-in with two-factor authentication and passkeys.
- A media library with folders, cropping, image optimization (WebP), and storage on the server or on S3-compatible
  storage.
- Site settings, a maintenance page (migrations, caches, the log viewer).
- A dashboard with filters, and widgets on every admin screen: stats with sparklines, Chart.js charts, tables and
  notices, or a card of your own.
- Light and dark mode, and phone layouts. The interface is in English and Ukrainian.
- Extension points for the menu, the dashboard, the widgets over and under any screen, the lists (columns, filters,
  actions) and the forms (cards).
- Several panels beside the admin, and packages that join a panel as plugins, such as
  [Hata Shop](https://github.com/sliusardev/hata-shop): a catalogue, a cart and orders.

<p align="center">
  <img src="docs/images/dashboard.webp" alt="The dashboard" width="72%">
  <img src="docs/images/phone.webp" alt="The catalogue on a phone" width="24%">
</p>

## Quick start

On a fresh Laravel 13 app with its database configured in `.env`:

```bash
composer require sliusardev/hata
php artisan hata:install
```

The installer publishes the config and assets, runs the migrations, creates the roles and your super admin, and ends
with a report of each step. Open `/admin` and sign in.

The [installing guide](docs/installing.md) covers the web server (Apache and nginx), deploying, shared hosting
without SSH, updating and configuration.

## Extending

**Your own model in the admin.** `php artisan hata:resource Equipment` writes the class into `app/Hata/Resources`:

```php
class EquipmentResource extends Resource
{
    public static string $model = Equipment::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required()->searchable(),
            Select::make('category_id')->relationship('category', 'name')->required(),
            RichEditor::make('body'),
            MediaFile::make('photo_id')->accept('image')->aside(),
            Toggle::make('featured')->aside(),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('category.name'),
            IconColumn::make('featured')->boolean(),
        ];
    }
}
```

For translations, publishing and a trash, add `$table->translatable()`, `$table->publishable()` and
`$table->softDeletes()` to the model's migration, and the matching traits to the model.

**A content type of your own.** `php artisan hata:content-type Recipes` adds a type at `/recipes`. Its extra fields
are stored on the record, so they need no migration:

```php
public function fields(): array
{
    return [
        TextInput::make('subtitle'),
        TextInput::make('price')->numeric()->required()->shared(),   // one value for every translation
        Gallery::make('gallery'),
    ];
}
```

There are generators for the rest too: `hata:page` (an admin page), `hata:theme` (a theme from the starter) and
`hata:widget` (stats, a chart, a table, a notice or a plain card). The API borrows Filament's names wherever they mean the same thing.

## Documentation

- **[sliusardev.github.io/hata](https://sliusardev.github.io/hata/)**: getting started, the theme guide and the
  reference.
- [Installing and updating](docs/installing.md), [a theme step by step](docs/theme-guide.md).
- The reference for each section is in [docs/specs](docs/specs), and the design decisions, each with its reason, are in
  [docs/decisions.md](docs/decisions.md).

## Requirements

- PHP 8.4+ with `intl`, and GD or Imagick (with WebP)
- Laravel 13
- MySQL/MariaDB or SQLite (the test suite also runs on PostgreSQL)

Hata brings Livewire 4, Flux (the free edition), Laravel Fortify and spatie/laravel-permission with it.

## Status

Hata follows semantic versioning. While it is `0.x`, a breaking change raises the minor version, so the `^0.x`
constraint Composer writes takes that minor's fixes and never a breaking release. Each release's changes are in the
[package reference](docs/specs/package.md).

## License

Hata is open source under the [MIT license](LICENSE).
