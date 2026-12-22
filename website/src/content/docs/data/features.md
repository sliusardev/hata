---
title: "Features to switch on and off"
description: Give the owner of a site a switch for a part of it, such as a cart or a sale banner, and check it in views, routes and code.
---

Some parts of a site have to go away for a while: a cart during stocktaking, a banner after the sale, the contact form
over a holiday. Declare such a part as a **feature**, and Admin → Features gets a switch for it. A change shows on the site
at once, with no deploy.

A feature is for the whole site. Who may see something is a matter of permissions. The full reference is
[Features](/hata/reference/features/).

## 1. Declare it

In a provider's `boot()`, for example `app/Providers/HataProvider.php`:

```php
use Hata\Features\Feature;
use Hata\Hata;

Hata::features()
    ->category('shop', 'Shop', order: 20)
    ->add(
        Feature::make('cart')
            ->label('Shopping cart')
            ->description('Without it the site is a catalogue with phone numbers.')
            ->category('shop'),
    );
```

A label may be a translation key. Without `category()` the feature goes under "Site". It starts on; `->default(false)`
starts it off.

## 2. Check it

In a view:

```blade
@hataFeature('cart')
    <a href="{{ route('cart') }}">Cart</a>
@else
    <a href="tel:+380441234567">Call us</a>
@endhataFeature
```

On its routes, so that its addresses answer 404 as well:

```php
Route::get('cart', CartController::class)->middleware('hata.feature:cart');
```

In code:

```php
if (hata_feature('cart')) {
    // …
}
```

Hiding a button is not enough: whatever the feature does on the server needs the check too.

Ask while a request is handled, not in a provider or around a route's registration. Hata refuses that on your machine,
because cached routes and queue workers would keep the old answer. It also refuses a key nobody declared; on a live site
such a feature counts as off, with a warning in the log.

## 3. Let people switch it

```bash
php artisan hata:permissions-sync
```

In Admin → Roles tick "Features": seeing the page and switching are two permissions.

## The site's forms

Hata has one feature of its own, "Contact forms". Off, no [contact form](/hata/data/public-forms/) of the site takes messages, and
`hata_form_url()` gives an empty string. The messages you have stay in the admin.

## Many categories

The categories are tabs above the list. When a site has many of them, put them at the side:

```php
use Hata\Pages\SubNavigationPosition;

Hata::features()->subNavigationPosition(SubNavigationPosition::Start);
```

A package's features and categories, such as the shop's, appear here by themselves once it is installed.

## Change a package's feature

```php
Hata::features()->modify('cart', fn (Feature $feature) => $feature->default(false));
Hata::features()->remove('cart'); // no switch: it stays at its default
```
