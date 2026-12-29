# Features

Parts of the site that its owner switches on and off in the admin, without a deploy: the forms, a cart, "Buy now". Code
declares a feature and asks whether it is on; off means that what it does on the server stops too. For the whole site: who
may see something is the permissions' matter, and a feature never opens what a permission closes.

Code: `src/Features` (`Hata\Features\Feature`, `Features`, `helpers.php`), `Hata\Http\Middleware\EnsureFeatureIsActive`.

## Declaring

In a provider's `boot()`:

```php
Hata::features()
    ->category('shop', 'hata-shop::features.category', order: 20)
    ->add(
        Feature::make('quick-order')
            ->label('hata-shop::features.quick_order.label')
            ->description('hata-shop::features.quick_order.description')
            ->category('shop')
            ->default(true)
            ->order(10),
    );
```

- The label and the description are translation keys or plain strings. Without a label the key is headline-cased. The
  description says what a visitor will notice.
- A feature starts on; `default(false)` starts it off.
- Hata declares the category `site` ("Site"), where a feature that names none goes. A category that was never declared is a
  registration mistake; one with no features is left out of `categories()`.
- `Features` stands on the shared registry ([admin-extensions](admin-extensions.md)), whatever the order of the calls:
  `modify('quick-order', fn (Feature $feature) => $feature->default(false))` changes a package's feature, or moves it to
  another category.
- **`remove()` takes away the switch, not the feature:** it stays at its default, whatever is stored, and the code that
  asks for it goes on working. Unlike in the other registries `modify()` works on a removed feature too, so
  `modify(… ->default(false))` with `remove()` fixes it as off.

## Asking

| Where | Check |
|---|---|
| Code | `Hata::features()->active('cart')`, `->inactive('cart')`, `->when('cart', fn () => …, fn () => …)` |
| A view | `@hataFeature('cart') … @else … @endhataFeature`, or `hata_feature('cart')` |
| A route | the middleware `hata.feature:cart`: a 404 while it is off; `hata.feature:cart,quick-order` needs both on |

A resource, a page, a menu item, an action or a widget asks inside its own `isAvailable()`, `visible()` and the like.

- The middleware is one of Livewire's persistent ones: a component on such a page stops answering its update requests
  too.
- **A key nobody declared** is an exception in `local` and `testing`; elsewhere it is off, with one warning in the log.
- **Ask while a request, a command or a job is handled, never while the application starts** (a provider's `boot()`, a route
  file): a worker starts once and cached routes are not built again, so the answer would outlive the switch. Such a check
  throws in `local` and `testing` and logs one warning elsewhere. Register the route always and give it the middleware.

## The Features page

`<admin>/features` (`admin.pages.features`), Hata's own page `Hata\Livewire\Admin\FeaturesPage`, view `hata::admin.features`; menu
group Administration, order 32, no item while no feature is declared.

- **Permissions** `features.view` and `features.edit`, in `config/internal/permissions.php`; not `settings.edit`, so a role may be
  given the switches alone. With `features.view` only, the switches are shown disabled.
- A card per category, a row per feature: name, description, "Off" beside one that is off, the switch (`x-hata::admin.switch`, shared
  with the Content types tab).
- **A switch applies at once**, without Save. Switching off asks first. The change is `Hata\Actions\Settings\SwitchFeature` (checks
  `features.edit`, refuses a feature with no switch); then the page reloads, because the menu may follow a feature.
- A click sends the state it asks for, so a page that is out of date never does the opposite.
- With more than one category there are tabs, "All" first: a row above that scrolls sideways when there are many, or, with
  `Hata::features()->subNavigationPosition(SubNavigationPosition::Start)` in a provider, a list at the side (on a phone the row
  again), as clusters have it; the open one is in the address (`?category=shop`) and survives the
  reload. With more than ten features there is a search by name and description, inside the open tab. Both work in the browser.
- No query of its own.

`php artisan hata:admin` lists the features with their state, default and category.

## Hata's own feature: `forms`

In the category `site`, on by default. While it is off:

- `hata_form_url()` gives an empty string, with no query and no warning; `POST /f/{code}` answers as for a form switched off (410
  `inactive`); nothing is stored. Deliveries of messages taken before go on.
- A theme shows its form inside `@hataFeature('forms')`, or only when the address is not empty:
  `@if ($action = hata_form_url('contact'))`.
- The admin hides nothing. Over the lists of forms, messages and channels and over a form's page stands a notice
  (`Hata\Inbox\Widgets\FormsOffWidget`), with a link to the Features page for who has `features.view`.

## Hata's own feature: `payments`

On by default. Off, `Cashier::start()` refuses, so nobody can begin to pay; what was begun is finished: notices of the payment
services, captures, releases, refunds and "Ask the service" work as before ([payments](payments.md)). The payments and the gateways in the admin show a notice
(`Hata\Payments\PaymentsOffWidget`). Both notices stand on `Hata\Features\FeatureOffWidget`: a module's own needs a heading, a message and the key.

## Storage

One site setting, `features`: a map of key to state, only for the features whose state differs from the default. No row
means that everything is at its default. It reaches `config('hata.features')` as the other settings do
([site-settings](site-settings.md)), so it stays out of the config cache, works with cached config and routes, and a queue
worker reads it again before each job. A state, not a mark "not the default": when a release changes a default, a feature
somebody switched off stays off. The choice for a feature whose package is gone is kept for its return.

`Hata::features()->switch(['cart' => false])` stores and applies at once, leaves the features it does not name as they are, and
refuses a key without a switch. It reads the row fresh and locks it, so two people who switch at once keep both changes. It checks no permission. The setting is one of `Sitemap::SETTINGS`, since a feature may hide pages.

**Cost:** a check reads an array in memory, with no query; a page that asks nothing pays nothing.

## Tests

`tests/Feature/Features`: `FeaturesTest` (the registry, the checks, storage), `FeaturesPageTest` (the page, the action),
`FormsFeatureTest` (Hata's own feature).
