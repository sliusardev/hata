# Content languages

The languages of the site's content and how a language shows in an address. Pages are the first content type built on
it (`docs/specs/content.md`); posts and themes come later. Design:
`docs/superpowers/specs/2026-11-14-content-languages-design.md`. Decision 56 in `docs/decisions.md`. Address prefixes
(a prefix other than the code, the default language's prefix in its addresses):
`docs/superpowers/specs/2026-12-07-language-address-prefixes-design.md`, decision 88.

Words used below: a language's **code** is its catalogue key (`uk`), used for `hreflang`, `<html lang>`, the records'
`locale` and everywhere else; its **prefix** is the first segment of its addresses (`ua`), the code unless another is
chosen; a **variant** is a prefix a language may use besides its code.

## Two sets of languages

| | Interface languages | Content languages |
|---|---|---|
| What | the admin, account settings, sign-in pages | the public site's content |
| Where from | `config('hata.panel.interface_locales')`, each with Hata's `resources/lang/<code>/` or the site's `lang/vendor/hata/<code>/` | the catalogue `config/internal/languages.php`, chosen in Site settings → Languages |
| Who chooses | each user, in their account settings; the site has a default | an administrator with `settings.edit` |

They are independent: a site may have twelve content languages and two interface languages. Adding a content
language needs no deploy and no translation of the admin. The one link: a content language whose code is also
an interface language shows the service pages in that language (below). For that link, an interface
language's folder and key must equal the catalogue code (`lang/vendor/hata/pt-br`, not Laravel's `pt_BR`).

## Catalogue

`config/internal/languages.php`: code → `name` (English), `native`, optional `rtl`, optional `prefixes` (the
language's variants). About 130 languages (ISO 639-1 plus `pt-br`, `zh-hans`, `zh-hant`, `en-gb`, `sr-latn`). Codes are lowercase
with hyphens and are a language's address prefix unless a variant is chosen. Editing the file changes the route
pattern, so the route cache must be rebuilt after it.

Shipped variants, the well-known country-code spellings only (each is a reserved slug): `be` → `by`, `cs` → `cz`,
`da` → `dk`, `el` → `gr`, `et` → `ee`, `he` → `il`, `ja` → `jp`, `ka` → `ge`, `kk` → `kz`, `ko` → `kr`, `sr` → `rs`,
`uk` → `ua`, `vi` → `vn`, `zh` → `cn`, `zh-hant` → `tw`.

A site's `config/hata.php` → `content.prefixes` (`['uk' => ['ua']]`, empty by default) **replaces** the catalogue's
variants of each language it lists (`'uk' => []` leaves Ukrainian none, which frees the slug `ua`); a language it
does not list keeps the catalogue's. A variant is valid when it is 2 to 10 of `a-z`, `0-9` and `-`, is not a catalogue
code, and is not already another language's. A repeated variant is kept by the first language that claims it: the
languages of `content.prefixes` in that list's order, then the catalogue in its order. An invalid variant is left out
while the config is read (never an exception on a request) and listed by `php artisan hata:content-check`.

- `Hata\Support\Localization\LanguageCatalog` (singleton): `all()`, `find()`, `has()`, `codes()`, `pattern()` (the
  route pattern: an alternation of every code and every valid variant), `variants()` (code → its valid variants, only
  for the languages that have any), `variantsOf($code)`, `invalidVariants()` (each dropped variant with its language
  and the reason: `format`, `code` or `repeated`). The variants are computed once and computed again only when
  `hata.languages` or `hata.content.prefixes` changes (a test may set them after the singleton was made).
- `Hata\Support\Localization\Language` (value object): `code`, `name`, `native`, `rtl`, `hreflang()`
  (`pt-br` → `pt-BR`, `zh-hans` → `zh-Hans`), `direction()`, `hasInterface()`.

## The site's languages

Three site settings, applied over config like the others (`docs/specs/site-settings.md`):

| Setting | Config | Meaning |
|---|---|---|
| `content_locales` | `hata.content.locales` | list of `['code' => string, 'active' => bool]`, in the order added; an entry carries `'prefix' => string` only when its prefix differs from its code |
| `content_default_locale` | `hata.content.default_locale` | the default language |
| `content_prefix_default` | `hata.content.prefix_default` (bool, default false) | the default language's addresses carry its prefix too |

`Hata\Support\Localization\ContentLocales` (singleton) reads config only:

- `entries()`: the list made valid, the default first, each entry `['code', 'active', 'prefix']` (built once and kept
  with the config it was built from: `hata.content`, `hata.languages` and `app.locale`; built again when any of them
  changes, so it follows the site settings and a test's config): codes outside the
  catalogue and repeats are dropped; a default that is not in the list is replaced (the default interface language
  if listed, else the first entry); an empty list is the default alone; the default is always on; a stored prefix is
  kept only when it is the code or one of that language's valid variants, else the prefix is the code (a variant
  removed from the config later falls back without breaking anything). A broken stored value therefore never
  breaks the site.
- With nothing stored the site has one language, the default interface language, and no prefix anywhere.
- `all()`, `active()`, `default()`, `defaultCode()`, `has()`, `isActive()`, `language($code)`.
- `prefix($code)`: a language's prefix (the code itself for a language not on the site). `prefixesDefault()`: the
  `content_prefix_default` switch.
- `codeForPrefix($prefix)`: the language of a public address from its `{locale}` parameter: the site language whose
  prefix, code **or** other valid variant the segment is (so `/uk/…` still names Ukrainian whose prefix is `ua`, and
  `/ua/…` names it while its prefix is `uk`, and both can be redirected), the default language without a segment,
  else the segment itself (which then fails `isActive()`: 404).
- `canonicalPrefix($prefix)`: the first segment an address in the language `codeForPrefix()` names should have: null
  for the default language while `prefixesDefault()` is off, else that language's prefix; a segment that names no
  site language is returned as it is (nothing to redirect to). `RedirectToLanguagePrefix` redirects whenever it
  differs from what the address has.
- `interfaceDefault()`: the site's default interface language, from `hata.content.interface_default`.
  `SiteSettings::apply()` writes that key (the stored `default_locale`, else `app.locale` as the config files
  give it, read when the singleton is built). **Never read `app.locale` for the site default**:
  `Application::setLocale()` writes the current request's language into it.
- `current()`: the content language of this request (the default outside public pages).
- `route($name, $parameters, $locale = null)`: the address of a localized route in a language: the plain route for
  the default language while its prefix is off, else the `localized.` copy with `{locale}` set to the language's
  prefix (`canonicalPrefix()`). The public addresses Hata prints go through it (`Entry::url()` for records, lists and
  terms, the home page, menus, the switcher, canonical, `hreflang`, `/sitemap.xml`, `home_url()`, the Themes page's
  "Open site", the admin's "View site" (sidebar and top bar, a `TopbarItem` with `localized: true`), the logo of the
  sign-in pages, the record form's address line (`ResourceFormPage::addressCard()`, through `canonicalPrefix()`) and
  the theme preview's redirect).
- `alternates()`: the current public page in every active language (code → address); empty elsewhere.
- `useAlternates($alternates)`: a page whose address differs per language (a content record) hands over its own
  alternates (code → address); `alternates()` then returns exactly these. `setCurrent()` clears them, so they never
  reach the next request (the singleton lives as long as the container).

## Addresses

- Every language other than the default: `/<prefix>/about`. The default language: `/about` while the switch
  `content_prefix_default` is off, `/<prefix>/about` while it is on. The home page is `/` or `/<prefix>`.
- An address answers by the first segment it carries (Ukrainian `uk` with the prefix `ua`, the default language in
  the rows that say so):

  | Address has | Switch off | Switch on |
  |---|---|---|
  | no prefix (`/about`, `/`) | the default language's page | 301 to `/<default prefix>/about`, `/<default prefix>` |
  | the default language's prefix (`/ua/about`) | 301 to `/about` (`/ua` to `/`) | the page |
  | another language's prefix (`/en/about`) | the page | the page |
  | a language's code while its prefix is a variant (`/uk/about`) | 301 to the address with its prefix, or without one for the default language | 301 to the address with its prefix |
  | a variant the language has not chosen (`/ua/about` while Ukrainian's prefix is `uk`) | 301 to the address with its prefix (`/uk/about`), or without one for the default language | 301 to the address with its prefix (`/uk/about`) |
  | a code or variant of a language not on the site | 404 | 404 |

- Only **GET and HEAD** requests are redirected. Any other method (a form's POST) is served at the address it was
  sent to, in the language that address names (a code, a prefix, an unchosen variant or no prefix, as above), so its
  body is never lost on a redirect.
- Every redirect is a **301** with the query string kept and `Cache-Control: no-cache`: after the language settings
  change, the old address may be a real one again, so a browser must not keep the redirect for good. Empty path
  segments are dropped (`/ua///evil.com` → `/evil.com`, never `//evil.com`, another host), and the target starts
  with `/`, so a first remaining segment such as `mailto:x` or `file:/x` is a path on the site, never a scheme.
- Addresses carry no trailing slash: `/ua`, not `/ua/`. A request for `/ua/` is answered as `/ua` by the framework; on
  Apache the `public/.htaccess` from `stubs/htaccess` first answers it with a 308 (a permanent redirect) to `/ua`, so an old site's `/ua/`
  still arrives, by one redirect.
- With the switch on, every slug-shaped address without a prefix is redirected before anything is looked up
  (`/wp-admin` → `/ua/wp-admin`, then the sessionless 404); an address that is not slug-shaped (`/favicon.ico`,
  `/wp-login.php`) matches no localized route and stays the router's 404.
- A language that is off, or not added to the site: **404** (an editor may preview a content record in a language
  that is off). A language that is off is first redirected like any other (its code or unchosen variant to its
  prefix), so it answers the same whichever spelling the address uses. Switching a language on works at once.
- Not localized: `admin/*`, `settings/*`, `dashboard`, Fortify's routes, `media/*`, `storage/*`, `themes/*`, Livewire's
  routes.

### Routing

`Route::localized(function () { … })` (a macro registered in `HataServiceProvider::register()`) registers its
routes twice: under `{locale}` with names prefixed `localized.` and the catalogue pattern, and then as they
are. The prefixed copy comes first on purpose: a wildcard route of the default language (`{slug}/{child}`)
would otherwise take `/de/about` for itself.
Both copies carry `Hata\Http\Middleware\RedirectToLanguagePrefix` and then `Hata\Http\Middleware\SetContentLocale`.
The pattern comes from the catalogue file and `content.prefixes` (codes and valid variants), not from settings, so the
routes can be cached and never change when a language is switched or its prefix chosen. Catalogue codes and variants
are reserved slugs, so a first segment equal to one is always a language.

`RedirectToLanguagePrefix` answers every redirect of the table above, for GET and HEAD only: it compares the
`{locale}` parameter (none on the plain copy) with `ContentLocales::canonicalPrefix()` and, when they differ, puts the
right first segment in front of the rest of the path. `HataServiceProvider::configureMiddleware()` puts it in the middleware priority list before
`StartSession` and `LookUpContent` (`addToMiddlewarePriorityBefore()`), so the router sorts it ahead of the session
although the routes sit in the `web` group: a redirect starts no session, sets no cookie and runs one query at most, for an old
address with a redirect of its own ([redirects](redirects.md), `RedirectOldAddresses`; asserted for every redirect of the table). It is not a Livewire persistent middleware, so Livewire's update requests never
run it.

`SetContentLocale`, per request: decides the language (above; through `ContentLocales::codeForPrefix()`, which
`LookUpContent` uses too, so the content route's sessionless lookup reads an address the same way) and no longer
redirects: an address with the wrong first segment never reaches it on a GET or HEAD (another method arrives as it
was sent, and is read the same way). Whatever the prefix, the language's **code** is
what it sets. It removes `{locale}` from the route's parameters
(pages never receive it), sets `ContentLocales::current()` and `app()->setLocale()`, points the translator's
fallback at the site's default interface language (a string the content language lacks shows in that
language, not in `APP_FALLBACK_LOCALE`), and remembers the language in the session (`site_locale`) when it
differs from the stored one.

It is a Livewire **persistent middleware**: Livewire's update requests go to an unprefixed address and restore
only `app()->getLocale()`, so Livewire re-runs it against the page's own address. On such a request (told by
the real request's route being Livewire's update route, not by a header a visitor could send) it does not write the
session; a language switched off meanwhile still answers 404. A component on a page under the default language's
prefix keeps that page's language and builds its addresses with the prefix (asserted).

An error page answered where no route matched (`ThemeErrorPages::setContentLanguage()`) reads the first segment of
the path through `codeForPrefix()` too, so `/ua/wp-login.php` is a 404 in Ukrainian; a segment that names no active
site language gives the default language.

Public pages today:

- The home page (`home` / `localized.home`). It prints `<html lang dir>`, the `hreflang` alternates
  (`partials/hreflang.blade.php`: one per active language plus `x-default`, nothing with a single language) and a
  minimal language switcher; its text is still Laravel's demo page (decision 10).
- Content records (`content` / `localized.content`, `{path}` matching lowercase slugs joined by `/`, registered as fallbacks inside
  `Route::localized()` so every explicit route wins; `docs/specs/content.md`, Public side). `LookUpContent` runs on
  these two routes before the session starts: a language that is not added answers its 404 there, without a
  session, and so does one that is off unless the request carries a session or "remember me" cookie (an editor may
  preview a content record in it; `SetContentLocale` decides after the session, see the content spec), and for a request without a session cookie an address with no record or with hidden content too; an address with the wrong first segment never reaches
  it (`RedirectToLanguagePrefix` runs first). They hand their public
  translations to `useAlternates()`, so `hreflang` lists only those, with `x-default` only when the default language has
  one, and the switcher (`partials/site/language-switcher.blade.php`) links a language without a translation to that
  language's home page. `@hataLanguages` prints that switcher in any layout, a theme's included: one switcher for every
  theme. Its markup carries no look of its own, only its stable classes: `hata-languages` (the `<details>`),
  `hata-languages-current` (the `<summary>`, with `hata-languages-label` for screen readers, the native name in
  `hata-languages-name` and the arrow `hata-languages-icon`), `hata-languages-list` and `hata-languages-link`
  (`aria-current` on the page's language); the summary and each link carry the language's code in `data-code` for a
  theme that prints it (`content: attr(data-code)`). A theme styles those classes in its stylesheet, or gives each
  part its own classes in the call, by the part's name (`class`, `current`, `label`, `name`, `icon`, `list`, `link`):
  `@hataLanguages(['current' => 'flex items-center gap-1', 'label' => 'sr-only', 'list' => 'absolute'])`, so a
  Tailwind theme writes no CSS for it and one layout prints it twice with two looks. The built-in pages' look is in
  `resources/css/site.css`. A theme writes its own markup only
  when that is not enough, from `ContentLocales::switcher()`: a list of `array{code, name, hreflang, url, current}`
  for every active language. `content_language()` is the page's `Language` for a layout's `<html lang dir>`.

## Service pages

`SetLocale` (web group) picks the interface language:

1. a signed-in user: their `locale` if it is an interface language, else `ContentLocales::interfaceDefault()`; the
   session's last site language is ignored;
2. a guest: the session's `site_locale` (the language of the site the visitor last saw), if it is an interface
   language and still an active content language, else `ContentLocales::interfaceDefault()`.

**The sign-in pages speak the site's languages too** (decision 143): `Hata\Support\Auth\SignInLanguages`. On Fortify's routes of
sign-in, sign-up, passwords, two-factor and the notice page, and on what they send, an active content language counts as well when it has
`hata::auth` lines: Hata's own (`en`, `uk`, `ru`), or the site's in `lang/vendor/hata/<code>/auth.php` (with the lines of `common`, `settings`
and `security` that `resources/lang/ru` has, and Laravel's own groups in `lang/<code>/`). Who signs up in such a language has it as
`users.locale`, so the letters are in it; every other admin page ignores it, and an admin who saves the user keeps it. The admin's list of languages does not grow.

On public pages `SetContentLocale` runs after it, so the site is in the language of its address for guests
and signed-in users alike.

## Languages page

Site settings → Languages (the page `languages-settings`, `/admin/settings/languages`, `admin.pages.languages-settings`,
`settings.edit`; class `Hata\Livewire\Admin\Settings\LanguagesSettingsPage`, view `hata::admin.settings.languages`, see
[site settings](site-settings.md)). The language list, its dialogs and its actions are in the page's view and class;
each change applies at once and reloads the page. The default interface language is the page's one form field, saved
with its Save.

- **Show the default language's code in addresses**: a switch row above the list (`data-test="prefix-default"`),
  with the two address patterns it switches between under it (`/about` ↔ `/<default prefix>/about`, the one in use
  stressed). It is a plain `role="switch"` button, not `flux:switch`: it shows the stored state and changes only once
  the confirmation is accepted. Either way it asks first ("Show the code of :language in addresses?" / "Remove the
  code of …"), naming an address before and after and that the old addresses redirect; the direction is fixed when
  the dialog opens (a locked property), so the dialog's text and the stored result agree. When the default
  language's prefix is a variant, an amber note under the switch says so ("This language's own code is «uk»; its
  addresses use «ua» instead", `prefix_replaced`), so the patterns are not read as a mistake.
- **List**: native name, English name, the address pattern (`/` for the default language while the switch is off,
  else `/<prefix>/…`, with "instead of <code>" under it when the prefix is a variant), badges "Default" and "Interface" (the admin is translated into it), a switch, and the "⋮"
  menu with **In addresses** (languages that have variants only), **Make default** (active languages only) and
  **Remove**. The default language has no switch, and its menu holds only **In addresses**, so a default language
  without variants has no menu.
- **In addresses**: a dialog "Addresses in :language" with a select of the language's code and its variants
  (`/uk/…`, `/ua/…`) and a line that the language itself stays its code (page language, `hreflang`, search
  engines). Not opened for a language without variants or not on the site. Saving it unchanged closes it without
  storing, a toast or a reload.
- **Add language**: a dialog listing the catalogue languages not on the site, filtered in the browser by
  native name, English name or code. A language is added **off**.
- **Switch**: on at once; off after a confirmation (its pages will answer 404).
- **Make default**: a confirmation that states that every public address changes. When the admin is
  translated into the language, it carries a checkbox "Use it for the admin and sign-in pages too" (ticked):
  the stored `default_locale` follows only when it is ticked.
- **Remove**: after a confirmation. A language that has content records (those in the trash count too) is
  refused with a danger toast that says how many (`site_settings.languages.errors.has_content`): delete them
  for good first, or switch the language off to hide it.
  Records of a translatable resource (a registered resource whose model is `Translatable`) count the same way: the
  toast names the resource and how many (`site_settings.languages.errors.resource_has_records`).
- Every change is stored at once and reloads the section with a toast; a refusal is a danger toast. An unsaved
  choice in the field below is dropped by that reload (so the leave-page warning does not fire).
- **Language of the admin and sign-in pages**: the field `default_locale` (moved here from the former General tab),
  one of the interface languages, saved with the section's Save button, which stores the field only when it changed.

Actions (`Hata\Actions\Settings`, each `handle(HataUser $actor, …)`, authorizing `settings.edit`; refusals throw
`Hata\Exceptions\ContentLocaleException`): `AddContentLocale` (unknown, already added),
`SetContentLocaleActive` (not added, the default), `SetDefaultContentLocale` (not added, off;
`$alsoInterface`), `RemoveContentLocale` (not added, the default, has records: `Entry::withTrashed()` counted by `locale`,
`ContentLocaleException::hasContent($count)`; then, for each registered `Translatable` resource, its rows in the
language counted with the trashed ones, one `count` query per such resource (only when a language is removed), `ContentLocaleException::resourceHasRecords($label,
$count)`), `SetDefaultLocalePrefixed($actor, bool $on)` (stores
`content_prefix_default`; no refusal), `SetContentLocalePrefix($actor, string $code, string $prefix)` (not added, not
the code nor one of the language's variants: `ContentLocaleException::notAVariant()`; choosing the code again
removes the stored prefix). They always store the whole list with its default, so the first change also stores what
was derived until then; `ContentLocaleAction::store()` writes an entry's `prefix` only when it differs from the code,
and the other actions keep a language's stored prefix. The toasts name the new prefix ("The addresses in :language
now start with /:prefix/.", "The prefix of :language is now /:prefix/.").

## Reserved slugs

`Hata\Support\Localization\ReservedSlugs::contains($slug)` (case-insensitive), for the content types to check
when a slug is saved: every catalogue code (not only the added ones), every valid variant
(`LanguageCatalog::variants()`; a language's prefix may be changed to one tomorrow), the first segment of every route that
is not a localized public one (computed from the router; a first segment that is a parameter, as in the content
route, is skipped), and `hata.content.reserved_slugs` (what the web server
answers itself: `storage`, `build`, `themes`, `robots.txt`, …). Nothing calls it on a public request.

A record stored before a variant existed (a page `ua` saved before `content.prefixes` or an update gave Ukrainian
that variant) is hidden behind the prefix route: `/ua` is then Ukrainian's address, or a 404. `php artisan
hata:content-check` lists such records (only those of a type without a base in the record's language, whose path is the
top of the address: a tag at `/tags/ua` is reached and not listed; trashed ones included; one query over the variants)
with the
language whose variant they sit at, and lists every variant `LanguageCatalog` dropped as invalid with the reason; it
exits with failure when it finds either.

## Performance

A public request adds config reads and one comparison with the session value; the session value changes only
when the visitor changes language and rides on the session write Laravel already makes. No query and no
cookie of its own. Each public route exists twice in the route table. A prefix redirect is answered from the
`{locale}` parameter and config alone, before the session: no session started, no cookie set, one query for a redirect on a content address (so with the
switch on a bot's `/wp-admin` costs a 301 and then the content route's sessionless 404, never a session row). The
variants are computed once per `LanguageCatalog` (a singleton) from config, and the entries once per `ContentLocales`
(a singleton): each later call reads three config values (`hata.content`, `hata.languages`, `app.locale`) and
compares them with the ones the memo was built from, by pointer while they are unchanged, so building an address
(`route()`) costs those reads and a pass over the site's few languages, never a rebuild. A change of any of them
(the site settings applied, `setLocale()` on a public page) builds the entries once more.

## Not included

Content models and their translations; theme strings and their admin-editable overrides; translated slugs; a
language per domain; choosing a language from `Accept-Language`; reordering languages; previewing a language
that is off; a free-text prefix typed in the admin (a new variant is a line of `content.prefixes`); prefixes on the
service pages (`/login`, `/settings`, the admin path), which stay unprefixed.

## Tests

`tests/Feature/Localization/ContentLanguagesTest.php`: the catalogue; derived and broken stored values; the
four actions and their permission; addresses (prefix, 404s, the 301 and its cache header, switching on, a
changed default, parameters and address helpers, `hreflang`, independence from settings); a real Livewire
component on a localized route through Livewire's update endpoint; service pages; reserved slugs; the section.

Address prefixes, in `tests/Feature/Localization`:

- `LanguagePrefixVariantsTest.php`: the shipped `ua`, only valid shipped variants, a site's list replacing the
  catalogue's, invalid variants dropped and named (a trailing line break too), a repeated variant given to the
  language the site lists first, recomputing on a config change, the variants in the route pattern and the reserved
  slugs, and `hata:content-check` listing invalid variants and records at a variant (only of a type without a base: a
  record of a based type at a variant is not listed).
- `LanguagePrefixesTest.php`: `entries()` keeping only a valid stored prefix and built again after each config value
  it reads changes, `codeForPrefix()` by prefix, code or unchosen variant, `prefixesDefault()`, `canonicalPrefix()` for
  each case, `route()` with the switch off and on and for another language, and the switch stored as a site setting
  that moves the sitemap marker.
- `LanguagePrefixAddressesTest.php`: every row of the address table (status and `Location`, the cache header, no
  cookie), an unchosen variant redirected to the chosen prefix, every redirect without a session and with one query at most, a
  page under the default language's prefix in that language, the sitemap's prefixed addresses, a 404 in the prefix's
  language (a theme's error page, also with no route matched), a change of the default language and of a prefix
  without a redirect loop, empty path segments and a first segment with a scheme (`mailto:x`) kept inside the site,
  another method than GET and HEAD served where it was sent in the language it names, a HEAD redirected, a Livewire
  update under the default language's prefix, the record form's address line, the admin's and sign-in pages' links
  to the home page, a switched-off language by its prefix and its other spelling (404, a preview for an editor), and
  a based type's list under the default language's prefix.
- `LanguagePrefixActionsTest.php`: the two actions, their refusals and `settings.edit`, a stored prefix kept through
  the other language actions.

`tests/Feature/Admin/Settings/LanguagesSectionTest.php`: the switch row and its two patterns, the confirmation in
both directions with its toast, "In addresses" only for a language with variants (the default one included, no menu
for a default without variants), a chosen prefix stored and printed in the row, the default language's prefix in its
row only while the switch is on, the dialog saved unchanged closing with nothing stored, a refused prefix as a danger
toast with nothing stored, no dialog for a language
without variants or not on the site, and `settings.edit` on every action.

## Known limitations

- Building the route cache with these routes is checked by serializing them, not by running `route:cache`.
- The section's add dialog (search in the browser) is covered only by a browser check.
- Changing the default language with the switch off changes every public address; old addresses of the old
  default are not redirected. With the switch on every language keeps its prefixed addresses, and only the
  unprefixed ones redirect to the new default's.
- Turning the switch either way, or choosing another prefix for a language, changes every address of that language;
  the old ones (the code, an unchosen variant, the default language with or without its prefix) redirect (301) for
  as long as the settings stay so. Search engines and links follow the redirect.
- A variant is chosen from a list: a prefix nobody listed (in the catalogue or `content.prefixes`) needs a config
  line from the site's developer, then a route cache rebuild on a site that caches. The admin cannot type one.
- Every variant in the pattern is a reserved slug whether or not a language uses it. An unchosen variant of a site
  language redirects to its chosen prefix; a variant of a language not on the site is a 404.
- A record saved before a variant existed can be hidden behind it; `hata:content-check` reports it, and its slug must be
  changed by hand (or the variant dropped with `content.prefixes`).
- Signing out starts a new session, so the remembered site language is forgotten until the visitor opens a
  public page again.
- Two administrators changing the list at the same moment: the later write wins, the earlier change can be
  lost.
- A prefix redirect is answered before the session, so it never changes the remembered language.

## Stored at install

`HataSeeder` (so `hata:install` and `db:seed`) stores the content-language list once, while none is stored: the interface default of the moment as the only language, active and default (`content_locales`, `content_default_locale`, through `SiteSettings::put()`). It never overwrites a stored list. Without it the default content language would follow the interface default, so changing "Default language" in Site settings would move the site's content language. The fallback in `ContentLocales` stays for sites with nothing stored.
