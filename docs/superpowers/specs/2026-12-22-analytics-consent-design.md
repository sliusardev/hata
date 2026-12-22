# Analytics and cookie consent

Date: 2026-12-22. Target: v0.37.0. Status: **released in v0.37.0**, the scope approved by the owner; "Call" marks the author's
decision, open to correction. Roadmap item 4.

## Intent

Nearly every site needs Google Analytics or the Facebook (Meta) Pixel, and must ask before it loads them. Today each theme
pastes the code by hand, usually without asking.

**Goals**
- Paste a counter's number in Site settings, save, done: no code and no change in the theme.
- Nothing is loaded from another company, and none of its cookies set, before the visitor agrees.
- Refusing is as easy as agreeing, and the choice can be changed later.
- Pages stay the same for every visitor, so they can be cached. No counters: not a byte on the page.

**Non-goals of v1:** a field for any code (Call: whoever may edit settings could then run a script on every visitor; a counter
Hata does not know is added in code); consent by categories; a register of consents; showing statistics in the admin; server-side
events.

**Anti-goals:** a banner that nudges with a bright "Accept" and a hidden "Refuse"; loading first and asking after.

This is a tool and not legal advice: what a site must ask, and its privacy text, are its owner's to settle.

## Approaches

1. **The browser decides: chosen.** The server prints the same small script for all; the script reads the stored choice and
   loads the counters or shows the banner.
2. The server reads a cookie and prints the counters. Pages then differ by visitor and cannot be cached.
3. A service such as Cookiebot. Another company, another bill, and one more script before consent.

## Settings

A page "Analytics" in Site settings, one field a row:

| Field | Key | Rule |
|---|---|---|
| Google Analytics | `analytics_google` | `G-` and letters, digits |
| Google Tag Manager | `analytics_gtm` | `GTM-` and letters, digits |
| Facebook (Meta) Pixel | `analytics_meta` | digits |
| Ask for consent | `analytics_consent` | on by default; its help text says what switching it off means |
| Banner text, per language | `analytics_consent_text` | optional; Hata's own by default |
| Privacy page | `analytics_privacy_link` | a page of the site or an address, optional |

The numbers are checked strictly because they are printed into a script. The exact formats are checked against the
services' documentation when this is built.

**From code:** `Hata::trackers()->add('clarity', …)`: a registry on Hata's usual base. A tracker (`Hata\Analytics\Tracker`) has a key, a
label, the script to load and its start code. The three above are trackers too.

## On the page

- Printed through `@hataHead`, which every theme has, so themes change nothing.
- What is printed: the trackers' data as JSON, the banner in a `<template>`, one small script (its own file from `dist/`, no
  library, `defer`).
- **The first visit:** the banner at the bottom, "Accept" and "Refuse" of the same size and weight. It covers no content that
  cannot be scrolled to, moves no focus, works from a keyboard and is announced to screen readers.
- **The choice** is kept in `localStorage` with the list of trackers it was given for: when a new one is added, the visitor is asked
  again. Storage closed (a private window): asked on each visit and nothing loaded.
- **Changing it:** any element with `data-hata-consent` opens the banner again; themes put such a link in the footer. Hata's
  built-in layout has one while a counter is on. After a refusal nothing loads from the next page on; cookies already set by
  a counter are removed where the script can reach them.
- **Not loaded** on previews of drafts and themes, nor on 404 and maintenance pages (Call).
- The banner takes its colours from CSS variables a theme may set; a theme may replace its view.

**For the shop later:** `window.hataTrack(name, data)` passes "added to cart" and "bought" to the counters that were agreed to. It is not in
v1, but the script is written so that it fits.

## Cost per request

No counters: one config check. With them: no query (the settings are read already), about 2 KB on the page, one cached file.

## Tasks

1. Settings page, the registry, the three trackers.
2. The script and the banner, in the browser suite: nothing leaves the page before consent, refusal holds, a new tracker asks again.
3. A look in the browser on a phone and a computer, light and dark; spec `docs/specs/analytics.md`, the guide, the theme guide, the decision.

## Done when

- With consent on, a fresh visit makes **no request to another host**, proven in the browser suite.
- After "Accept" the counters load on that page and the next ones without a question; after "Refuse" they never do.

## Open questions

- Is the Hata admin's own visit to be counted? Call: yes, as any visit; the server does not look at who is signed in, so that pages stay cacheable.

## Changes

- 2026-12-22: written.
- 2026-12-22: built. What turned out differently:
  - **The privacy page is an address, not a chosen record**, one per language. A `Link` works only in a content type's form,
    and following one would cost a query on every page. A renamed page's old address redirects anyway.
  - **"Not counted" is its own mark** (`PageMeta::withoutTrackers()`), not `noindex`: a form's thank-you page is `noindex` and is
    the very page an advertiser counts.
  - **`@hataConsent`** prints the button that opens the banner, and nothing while the site does not ask, so a theme needs no condition. A theme
    made before has to add it: "themes change nothing" holds for the counters, not for changing one's mind. A link to
    `#hata-consent` works too, for a menu.
  - **The formats** are not published by Google or Meta, so the lengths are generous and only the characters are strict.
  - Google's newest snippet has no `config` command. Hata keeps it: it is supported, and does not depend on how the tag is
    set up in Google's own interface. Google's consent mode v2 is sent as its "basic" mode asks.
  - After a refusal the cookies are removed again on the next page, since a counter may set them once more.
  - **A refusal after an agreement reloads the page** (found in the final review): a counter that runs cannot be stopped, and under
    `wire:navigate` there may be no next page at all.
  - A theme may use `wire:navigate`, which replaces the body: the script looks again after it.
- 2026-12-23: the banner also in Polish, Spanish, Italian and Russian (owner): it was Ukrainian on a Polish page.
