# Analytics and consent

Counters of visits and advertising pixels on the public site, loaded by the visitor's browser once they agree. An editor
pastes a number in Site settings; no theme changes, no code. Nothing here is legal advice: what a site must ask, and its
privacy text, are its owner's to settle.

Code: `src/Analytics` (`Tracker`, `Trackers`, `BuiltInTrackers`, `SiteAnalytics`), `resources/js/consent.js`,
`Hata\Livewire\Admin\Settings\AnalyticsSettingsPage`. Decision 130.

## Settings

Site settings → Analytics (`/admin/settings/analytics`, `admin.pages.analytics-settings`, order 57, permission
`settings.edit`):

| Field | Setting | Config (`hata.analytics.*`) | Rule |
|---|---|---|---|
| Google Analytics | `analytics_google` | `google` | `G-` and 4 to 20 letters and digits |
| Google Tag Manager | `analytics_gtm` | `gtm` | `GTM-` and 4 to 12 letters and digits |
| Facebook (Meta) Pixel | `analytics_meta` | `meta` | 5 to 20 digits |
| Ask visitors first | `analytics_consent` | `consent` | on by default |
| Text of the banner, per language | `analytics_consent_text` | `consent_text` | optional, up to 500 characters; else `hata::analytics.text` |
| Privacy page, per language | `analytics_privacy_link` | `privacy_link` | optional, `MenuLink::isAllowedUrl()`: a path of the site or a full address; a language without one takes the default language's |

A number is trimmed and stored in capitals. The services do not publish the exact shape of their numbers, so the lengths
are generous; what matters is that only letters and digits reach a script. The shape is checked again when the page is
printed, so a wrong number in `config/hata.php` counts as none. The texts of a language that is off are kept.

## From code

```php
use Hata\Analytics\Tracker;

Hata::trackers()->add(
    Tracker::make('clarity')
        ->label('Microsoft Clarity')
        ->script('https://www.clarity.ms/tag/abc123')
        ->start('window.clarity=window.clarity||function(){(clarity.q=clarity.q||[]).push(arguments)};')
        ->cookies(['_clck', '_clsk']),
);
```

In a provider's `boot()`. `start` is JavaScript run first, `script` an `https://` address loaded after it; either may be a
closure, read on every public page, so it must cost no query, and a tracker with neither is off. `cookies` are removed when
a visitor refuses (`*` at the end is any ending). The registry is on Hata's usual base: `remove('meta-pixel')`,
`modify()`, listed by `hata:admin`. Hata's own keys: `google-analytics`, `google-tag-manager`, `meta-pixel`. The settings page
names the trackers added in code.

## Events

`window.hataTrack(name, data)` sends an event of the page to the trackers the visitor agreed to; a caller writes
`window.hataTrack?.(…)`, since a page without trackers has none. The names are Google Analytics' own (`view_item`,
`add_to_cart`, `begin_checkout`, `purchase`), the data `{currency, value, items: [{item_id, item_name, item_variant,
price, quantity}], transaction_id?}`. Never anything of the visitor.

- The events of a page are kept until it is left: a yes given later on it sends them, a no sends none.
- A stub before the script takes what is sent before it has run.
- Google Analytics gets `gtag('event', …)`, Tag Manager a `dataLayer` entry with `ecommerce`, Meta `ViewContent`,
  `AddToCart`, `InitiateCheckout` or `Purchase` with `content_ids` (another name is not sent to Meta).
- A site's tracker takes events with `->event('function(name,data){…}')`. One that throws stops no other.

## On a public page

`@hataHead` prints, at its end and only while a tracker is on (`partials/site/analytics`): the trackers as JSON, the banner in
a `<template>` when the site asks, and the script `consent.js` from `dist/`. **The same for every visitor**: the server never
looks at who is asking, so a page may be cached. An editor's own visits are counted as any.

**Not on** previews of drafts and of themes (whoever draws the page), error pages (404 and the rest a theme draws) and a refused form's page:
`PageMeta::withoutTrackers()`, which a site may call for a page of its own. The maintenance page does not use `@hataHead`. A form's
thank-you page is counted, though it is `noindex`.

### The answer

- Kept in `localStorage` as `hata.consent`: `{accepted, trackers: [keys]}`. A tracker that is not in the list asks again; until
  then the ones agreed to go on loading. A changed number of the same service does not ask again.
- No storage (a private window): asked on each visit, and an answer holds for its page.
- **Before the answer** no request goes to another host and no tracker's cookie is set (the browser suite proves it).
- **After a no** nothing loads. The trackers' cookies are removed on the page's host and the domains above it, at once and
  again on the next page, since a tracker may have set them once more. If trackers were running (a visitor who agreed changes
  their mind), the page reloads, for a running script cannot be stopped otherwise. Cookies on another company's domain are out
  of reach.
- A theme with `wire:navigate` is supported: the script looks again after each navigation.
- With the switch off the trackers load at once for everyone, whatever was answered before.

### The banner

`hata::site.consent`, or the theme's `consent.blade.php` (a theme's view that throws is logged and Hata's is shown). It receives `$text` and `$privacyUrl` (or
null) and needs two buttons with `data-hata-consent-accept` and `data-hata-consent-refuse`. The script puts it into
`<div class="hata-consent">`, first in `<body>`; `role="status"` has it read out.

- Both answers have one size, weight and colour. Keep that in a theme's own.
- The page gets room under it as high as the banner, so nothing stays behind it.
- The first visit moves no focus. Opened by the visitor it takes the focus and gives it back.
- Its look: `--hata-consent-paper`, `-ink`, `-line`, `-button`, `-button-ink`, `-radius`, `-font` on `:root`. Without them it
  follows the page's `color-scheme`.

The banner and the button are in English, Ukrainian, Polish, Spanish, Italian and Russian (`resources/lang/*/analytics.php`), more than
Hata's other lines, since a visitor has to understand what they agree to. Another language is the site's
`lang/vendor/hata/<locale>/analytics.php`; without one the banner is in the default interface language.

**Changing one's mind:** `@hataConsent('classes')` prints the button "Cookie settings" (class `hata-consent-link`) while the
page asks, else nothing. The starter theme and the built-in layout have it in the footer; **a theme made earlier has to add it**. Any
element with `data-hata-consent`, or a link to `#hata-consent` (a menu item), opens the banner too.

### Google

What Google asks for in "basic consent mode": nothing before the yes, then `consent default` (denied) and `consent update`
(granted) for the four v2 types, before anything else and once for both of Google's trackers. When the site does not
ask, nothing is said about consent. The tag is `gtag/js` with a `config` command: Google's newest snippet leaves `config` to its own
interface, and supports the older form.

## Cost per request

No tracker: three config reads. With some: no query, about 2 KB in the page (half of it the banner's style) and one
file of about 1 KB gzipped, cached by its hashed name.

## Tests

`tests/Feature/Analytics/PublicPagesTest.php`, `tests/Feature/Admin/Settings/AnalyticsSettingsPageTest.php`,
`tests/Browser/ConsentTest.php` (no test calls Google or Meta).
