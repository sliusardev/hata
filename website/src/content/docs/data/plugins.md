---
title: "Packages and plugins"
description: Switch a package on in the admin with one line, and write a package of your own that adds its screens to a panel.
---

A Composer package can bring its own resources, pages and widgets to Hata's admin. The site decides where they appear:
it lists the package's **plugin** in a panel. The names and the behaviour are [Filament](https://filamentphp.com)'s.

## Switch a package on

Install the package and its tables. `acme/reviews` stands for any package here:

```bash
composer require acme/reviews
php artisan migrate
```

Then list its plugin in the admin's provider. If the site has none of its own yet, make one:

```php
// app/Hata/Panels/SitePanelProvider.php
namespace App\Hata\Panels;

use Acme\Reviews\ReviewsPlugin;
use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panel;

class SitePanelProvider extends AdminPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)->plugins([
            ReviewsPlugin::make(),
        ]);
    }
}
```

and put it in the place of Hata's in `config/hata.php`:

```php
'panels' => [
    App\Hata\Panels\SitePanelProvider::class,
],
```

Last, create the package's permissions, and tick them for the roles that need them in Admin → Roles:

```bash
php artisan hata:permissions-sync
```

`php artisan hata:admin` lists the plugins of each panel. Remove the line and the package's screens are gone; its tables and
data stay. If the site caches its config and routes, rebuild both caches after either change.

### Change what a package added

The panel provider's `boot()` runs after the plugins', so the site has the last word:

```php
public function boot(Panel $panel): void
{
    $panel->menu()->modifyGroup('reviews', fn (array $group) => [...$group, 'order' => 90]);
}
```

A single text is changed in the site's `lang/vendor/<package>/<locale>/`, with just the lines you want different.

## Write a package

A package has two classes that matter here.

**Its service provider** loads what the whole site has, whichever panel shows it: migrations, translations, config, public
routes, setting keys.

```php
class ReviewsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'acme-reviews');
    }
}
```

**Its plugin** says what a panel shows:

```php
use Hata\Panels\Panel;
use Hata\Panels\Plugin;

final class ReviewsPlugin implements Plugin
{
    public static function make(): static
    {
        return app(self::class);
    }

    public function getId(): string
    {
        return 'reviews';
    }

    public function register(Panel $panel): void
    {
        $panel->resources([ReviewResource::class])
            ->pages([ReviewsReportPage::class])
            ->widgets([ReviewsCountWidget::class]);
    }

    public function boot(Panel $panel): void
    {
        $panel->menu()->group('reviews', 'acme-reviews::panel.menu', order: 20);
    }
}
```

- `register()` runs while the panel is configured, before the routes exist. Only list classes there: no query, no address.
- `boot()` runs once, when a request first uses the panel: menu groups and items, top bar items, assets.
- Settings of the plugin are methods of your own (`ReviewsPlugin::make()->withoutWidgets()`), and each panel has its own object.
  Code reads them with `Hata::panel('admin')->getPlugin('reviews')`.

The resources, pages and widgets themselves are written as a site writes them ([Your own data](/hata/data/resources-and-pages/),
[Widgets](/hata/data/widgets/)).

### The package's texts

Return the package's translation namespace from each resource and page:

```php
class ReviewResource extends Resource
{
    public function translationPrefix(): string
    {
        return 'acme-reviews::';
    }
}
```

Every label is then read from the package's own files: `resources/lang/en/resources.php` for resources, `pages.php` for
pages and `permissions.php` for the names of their permissions, in the same shape as a site's `hata_resources.php`,
`hata_pages.php` and `hata_permissions.php`.

### A view a theme may replace

For a public route of the package, offer the theme's view first:

```php
return view(theme_view('reviews.index', 'acme-reviews::index'), $data);
```

A theme with `reviews/index.blade.php` in its folder draws the page its own way; without it the package's view is drawn.

The public pages of a resource have this built in: the resource names the package's view, and a theme's
`resources/<key>/show.blade.php` still wins.

```php
public function publicView(Model $record): ?string
{
    return 'acme-reviews::review';   // publicListView() for the list
}
```

The view may extend `hata::layouts.site` and add its stylesheet with `@push('head')`.

The full reference is [Panels](/hata/reference/panels/), "Plugins".
