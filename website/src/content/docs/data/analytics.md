---
title: Analytics and cookie consent
description: Connect Google Analytics, Tag Manager or the Meta Pixel by its number, and ask visitors first.
---

**Site settings → Analytics** connects a counter by its number. Paste it, save, done: no code and no change in the theme.

- **Google Analytics**: the measurement ID, `G-…`
- **Google Tag Manager**: the container ID, `GTM-…`
- **Facebook (Meta) Pixel**: the pixel ID, digits only

If Google Analytics is set up inside your Tag Manager container, fill in the container only, or visits are counted twice.

## Asking first

A visitor sees a banner with "Accept" and "Refuse". Until they accept, the page loads nothing from other companies and sets none of
their cookies. The answer is kept in the browser. When you add another counter, visitors are asked again.

The banner speaks English, Ukrainian, Polish, Spanish, Italian and Russian. For another language add
`lang/vendor/hata/<locale>/analytics.php` with the keys `text`, `privacy`, `accept`, `refuse` and `link`.

You may write the banner's text and link your privacy page, each per language. Whether you may switch asking off depends on
the law where your visitors live. This tool is not legal advice.

## Events of a shop

`window.hataTrack?.('add_to_cart', {currency: 'UAH', value: 120, items: [{item_id: 'A1', item_name: 'Porridge', quantity: 1}]})`
sends an event to the counters the visitor agreed to. Hata Shop sends `view_item`, `add_to_cart`, `begin_checkout` and `purchase`
by itself. Events of a page wait for the answer to the banner; nothing is sent after a refusal.

## In a theme

`@hataHead` prints everything needed. Add one thing to the footer, so that visitors can change their mind:

```blade
@hataConsent('underline')
```

It prints a "Cookie settings" button, and nothing while the site has no counters. In a menu, a link to `#hata-consent` does the
same.

Colours are CSS variables:

```css
:root {
    --hata-consent-paper: #0f172a;
    --hata-consent-ink: #f8fafc;
    --hata-consent-button: #38bdf8;
    --hata-consent-button-ink: #0f172a;
}
```

To draw the whole banner yourself, add `consent.blade.php` to the theme. It receives `$text` and `$privacyUrl` and needs two buttons
of equal weight, with the attributes `data-hata-consent-accept` and `data-hata-consent-refuse`.

## Another counter

In a service provider's `boot()`:

```php
use Hata\Analytics\Tracker;
use Hata\Hata;

Hata::trackers()->add(
    Tracker::make('plausible')
        ->script('https://plausible.io/js/script.js')
        ->cookies([]),
);
```

`start('…')` adds JavaScript to run before the script loads, and `event('function(name,data){…}')` takes the events. The banner covers this counter as well.
