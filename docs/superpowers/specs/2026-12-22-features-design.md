# Features: parts of the site switched on and off

Date: 2026-12-22. Target: v0.35.0. Status: **in progress** (all tasks done, before the release), the idea and the outline approved by the owner; "Call" marks the
author's decision, open to correction. Roadmap item 2.

## Intent

A site has parts its owner wants to switch off for a while, or to show something else instead: the forms, "Buy now", the
cart, a sale banner. Today that means a change in code and a deploy.

**Goals**
- Code declares a feature: a key, a name, whether it starts on. The admin gets a switch for it.
- One check in a theme or in code: on, show this; off, hide it or show that.
- **Off means off, not only hidden:** what the feature does on the server stops too.
- Packages declare their own features; the shop is the first.
- No query and no cost where nothing asks.

**Non-goals:** features per user or per role (permissions do that); a share of visitors, A/B tests, dates to switch by; features
created in the admin (a switch no code reads does nothing); values other than on and off (those are settings).

**Anti-goals:** a second system beside what is there: content types keep their switches in Site settings, a form its own "on",
a plugin its line in the panel. A feature never opens what a permission closes.

## Approaches

1. **A registry over Hata's site settings: chosen.** The settings are read once a request already, so a check costs nothing.
2. Laravel Pennant. Made for features by user and by share, with a table and a query of its own. A site that needs that may install
   it beside this one.
3. Keys in the config or `.env`. The owner of the site cannot change them.

## API

```php
Hata::features()->add(
    Feature::make('quick-order')
        ->label('hata-shop::features.quick_order.label')
        ->description('hata-shop::features.quick_order.description')
        ->category('shop')
        ->default(true),
);
```

**Categories** are declared in code too: `Hata::features()->category('shop', 'hata-shop::features.category', order: 20)`. Hata has `site` ("Site"),
where a feature without a category goes. A package adds its own, or puts a feature into one that is there; a site may move a
feature to another category with `modify()`. A category with no features is not shown.

`Hata\Features\Features` stands on Hata's registry base, so `modify()` and `remove()` work: a site may change a package's default,
or remove the switch, and the feature then stays at its default.

| Where | Check |
|---|---|
| Code | `Hata::features()->active('quick-order')`, `->inactive(…)`, `->when('quick-order', fn () => …, fn () => …)` |
| Blade | `@hataFeature('quick-order') … @else … @endhataFeature`; the helper `hata_feature('quick-order')` |
| A route | the middleware `hata.feature:quick-order`: off, a 404 |
| A resource, a page, a menu item, an action, a widget | `isAvailable()`, `visible()` and the like, with the check inside: no new method on each (Call) |

- The Blade directive is not `@feature`, which is Pennant's.
- **A key nobody declared** is a mistake: an exception in `local` and `testing`, elsewhere off, with a warning in the log.
- **Asked while a request is answered, never while the application starts.** Routes are always registered and the middleware decides,
  or cached routes and a long-lived worker would keep the old state.

## Storage and the admin

- One setting, `features`: a JSON of the keys whose state differs from the default. A key whose package is gone is kept, so
  the choice is there when the package returns.
- **A page of its own, "Features"** (`<admin>/features`, menu group Administration), not a tab of Site settings (owner, 2026-12-22).
  Permissions of its own, `features.view` and `features.edit`, so a role can be given the switches without the other settings.
  The menu item is not shown while no feature is declared.
- **Split into categories** (owner, 2026-12-22): each category is a card with its name and its switches, in the order the code gives. With
  more than one category there are tabs above, "All" first, and a search by name once there are more than ten features (Call).
- A row is one feature: its name, one sentence saying **what a visitor will notice**, the switch.
- Saving changes the site at once. The change is one of the sitemap's settings, since a feature may hide pages.

## Hata's own feature

`forms`, on by default. Off:
- `hata_form_url()` gives an empty string (as for an unknown key, but with no warning) and `POST /f/{code}` answers as for a form switched off; nothing is stored or sent.
- A theme shows its form inside `@hataFeature('forms')`; the guide and the example HTML say so.
- **In the admin nothing is hidden:** old messages stay readable, and the Forms pages say that forms are off for the whole site,
  with a link to the switch.

One is enough to start with (Call): each further switch has to be asked for by a real need. The shop is to declare `cart` (off:
a catalogue with phone numbers) and `quick-order` ("Buy now").

## Cost per request

A check: one look into an array read already. No feature asked: nothing. Asserted by a test.

## Tasks

1. `Feature`, `Features`, storage, the check, Blade, the helper, the middleware; unknown keys; cached config and routes; a worker that lives long.
2. The Features page with its categories and permissions; `hata:admin` lists the features; a look in the browser.
3. `forms` as the first feature, with the notice in the admin.
4. Spec `docs/specs/features.md`, the guide and the theme guide, the decision. Suites, v0.35.0.

## Done when

- Switched off in the admin, a part disappears from the site on the next request, and its address refuses.
- A package adds a feature without a line in the site.
- With config and routes cached, a switch still works at once.

## Open questions

- What a switched-off form answers a visitor who has the page open: today's answer of a switched-off form is taken as it is (Call).

## Changes

- 2026-12-22: written.
- 2026-12-22, Task 1:
  - The setting is a map of key to state, not a list of keys: with a list, a release that changes a default would turn the
    owner's choice around.
  - It reaches `config('hata.features')` like the other settings, which gives cached config and workers for free.
  - `remove()` leaves the feature known, at its default, and `modify()` still works on it: a site can fix a package's feature as off.
  - A check while the application starts throws in `local` and `testing`, not only advice in the guide.
  - The middleware takes several features and holds on Livewire's update requests too.
- 2026-12-22, Task 2: a switch applies at once, as on the Content types tab, with a confirmation before switching off; no Save. One switch is
  one decision, and a form with tabs and a search would hide unsaved changes.
- 2026-12-22, Task 3: a theme needs no `@hataFeature('forms')` when it already checks the address (`@if ($action = hata_form_url('contact'))`),
  which is empty while forms are off. The example HTML in the admin stays plain: it is for other sites too.
- 2026-12-22 (owner): there may be many categories, so a site chooses tabs above (the default) or a list at the side, by the clusters' own
  `subNavigationPosition()`.
- 2026-12-22, the final review: a switch locks the stored row and merges into what is there; a click sends the wanted state; an unknown
  `?category=` opens "All".
- 2026-12-22: a page of its own instead of a tab of Site settings, and categories (owner).
