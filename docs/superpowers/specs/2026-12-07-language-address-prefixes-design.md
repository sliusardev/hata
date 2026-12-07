# Language prefixes in addresses: design

Date: 2026-12-07. Status: approved by the user on 2026-12-07 (addresses keep no trailing slash).

## Intent

A site moved to Hata from another system must be able to keep its addresses one to one. The first real case
has Ukrainian as its default language at `/ua/…` (the home page at `/ua/`), while Hata today gives the default
language no prefix and knows Ukrainian only as `uk`.

Two things are missing, and both are added here:

1. **The default language's code in addresses**: a switch in Site settings → Languages. On: `/ua/about` is the
   page, and `/` and `/about` answer 301 to the prefixed address.
2. **A language's own prefix**: the language stays `uk` (`hreflang`, `<html lang>`, the `locale` column of the
   records, the admin), its addresses carry `ua`.

## Goals

- Both settings are changed in Site settings → Languages, by a user with `settings.edit`.
- Every address Hata prints (records, lists, terms, the home page, menus, the language switcher, canonical,
  `hreflang`, `/sitemap.xml`) follows them, because all of them are built by `ContentLocales::route()`.
- The route table stays what it is: built from code and config, cacheable, the same whatever is stored in the
  settings. No query and no cookie added to a public request.

## Non-goals

- A free-text prefix typed in the admin.
- Translated slugs, a language per domain, redirects from the addresses of a former default language (all three
  stay in "Not included" / "Known limitations" of `docs/specs/languages.md`).
- Any change to the service pages (`/login`, `/settings`, the admin path): they stay unprefixed.
- An upgrade path: nothing is stored about prefixes today, so a site that changes neither setting behaves as
  before.

## Anti-goals

- A route pattern that depends on the site settings (a cached route table would answer 404 for a new prefix).
- A prefixed route that takes an ordinary page's address for itself.
- A language whose `hreflang` or `<html lang>` becomes `ua`.

## Approaches

**A. The prefix is chosen from a known list (picked by the user).** The catalogue names the usual address
variants of a language (`uk` → `ua`, `cs` → `cz`, …), a site adds its own in `config/hata.php`, the admin offers
a select per language. The route pattern is the catalogue's codes plus every known variant: code and config
only. Cost: a variant nobody listed is one line of config written by the developer, not by an editor.

**B. Free text in the admin, the route pattern reads the settings.** Anything can be typed. Cost: with
`route:cache` a new prefix answers 404 until the cache is rebuilt, and rebuilding it inside a web request has
already failed once in this project; a page whose slug equals the new prefix disappears behind it.

**C. Free text, the route matches any short first segment.** No cache problem. Cost: `/faq/price` first enters
the language route and the middleware has to guess; a module's own routes inside `Route::localized()` cannot be
told apart at all. Rejected.

A was picked: a language's prefix is set once in a site's life and is the developer's decision; the switch for
the default language is the same in all three and stays in the admin.

## Design

### Vocabulary

- **code**: the language's key in the catalogue (`uk`). Unchanged everywhere it is used today.
- **prefix**: the first segment of the language's addresses (`ua`). Equals the code unless another is chosen.
- **variant**: a prefix a language may use besides its code.

### Where the variants come from

- `config/internal/languages.php`: an optional `'prefixes' => ['ua']` on a catalogue entry. Shipped for the
  well-known country-code spellings (the builder writes the list; at least `uk` → `ua`, `cs` → `cz`, `ja` → `jp`,
  `da` → `dk`, `el` → `gr`; `sv` → `se` is out, `se` being Northern Sami's code).
- `config/hata.php` → `content.prefixes`: `['uk' => ['ua']]`, a site's own. A language listed there **replaces**
  the catalogue's variants for that language (`'uk' => []` leaves it none), so a site can drop a shipped variant
  that would reserve a slug it needs; a language not listed keeps the catalogue's.
- A variant is valid when it is a lowercase slug of 2 to 10 characters (`[a-z0-9-]`), is not a catalogue code,
  and belongs to one language only. An invalid one is dropped while the config is read and reported by
  `php artisan content:check`; it never throws on a request.
- `LanguageCatalog::pattern()` returns the codes plus every valid variant. `ReservedSlugs` adds the variants to
  the codes, so no new record can take one as its first segment. An existing record whose first segment equals a
  variant added later is reported by `content:check` (it is hidden behind the prefix route).

### What is stored

| Setting | Config | Meaning |
|---|---|---|
| `content_locales` | `hata.content.locales` | each entry may carry `'prefix' => string`; absent means the code |
| `content_prefix_default` | `hata.content.prefix_default` | bool, default false: the default language's prefix is in its addresses |

`ContentLocales::entries()` keeps a stored prefix only when it is the code or one of that language's valid
variants, else the code: a broken value never breaks the site. Both keys join `Sitemap::SETTINGS`, so the
sitemap's `Last-Modified` moves when they change.

### `ContentLocales`

- `prefix(string $code): string`: the language's prefix.
- `prefixesDefault(): bool`.
- `codeForPrefix($prefix)`: a string is looked up among the site's languages by prefix **or** by code (so
  `/uk/…` still names Ukrainian and can be redirected); a string that names none is returned as it is and fails
  `isActive()` as today; null is the default language.
- `canonicalPrefix(mixed $prefix): ?string` replaces `isDefaultPrefix()`: what the address's first segment
  should be for the language it names (null for none). The request is a redirect when it differs from what
  the address has. The four cases:

  | Address has | Switch | Answer |
  |---|---|---|
  | no prefix | off | the default language's page |
  | no prefix | on | 301 to `/<default prefix>/…` |
  | the default language's prefix | off | 301 to the address without it (today's behaviour) |
  | the default language's prefix | on | the page |
  | another language's prefix | either | the page |
  | a language's code, when its prefix is a variant | either | 301 to the address with the prefix (or without one, for the default language with the switch off) |

- `route()`: the plain route for the default language with the switch off, else the `localized.` copy with
  `locale` set to the language's **prefix**.

### Middleware

- **New `RedirectToLanguagePrefix`**, on both copies of every `Route::localized()` route and placed before
  `StartSession` in the middleware priority (as `LookUpContent` is, and before it): answers the redirects of the
  table above (301, `Cache-Control: no-cache`, query string kept) from the route's `{locale}` parameter and
  config alone. No session is started, no cookie set and no query run for a redirect, so with the switch on a
  bot's `/wp-admin` costs a 301 and then a sessionless 404, never a session row. It is not a Livewire persistent
  middleware, so a Livewire update request never meets it. Today's 301 from the default language's prefix moves
  here from `SetContentLocale` (it loses its session too).
- `SetContentLocale`: no longer redirects; reads the language through `codeForPrefix()` and goes on as today
  with the language's **code** (`setCurrent`, `app()->setLocale`, the session's `site_locale`).
- `LookUpContent`: reads the language through `codeForPrefix()`; its "default prefix passes on" branch goes,
  because such a request no longer reaches it.
- `ThemeErrorPages::setContentLanguage()`: with a route, reads `{locale}` through `codeForPrefix()`; with no
  route matched it tests the first segment against the site's prefixes and codes (today
  `LanguageCatalog::has()`), so an error page under `/ua/…` is in Ukrainian.

### Home page and the rest

- `/` with the switch on is a 301 to `/<default prefix>` (no trailing slash: `route()` prints none, and the
  shipped `.htaccess` already answers `/ua/` with a 308 (a permanent redirect) to `/ua`; an old site's `/ua/` therefore still arrives,
  by one redirect). `HomeController`, the content controller's "this
  record is the home page" redirect, `home_url()`, the theme preview's redirect and the admin's "Open the site"
  already go through `ContentLocales::route('home')` and need no change.
- `hreflang`'s `x-default` keeps pointing at the default language's address, now the prefixed one.
- `/sitemap.xml`, `/robots.txt`, `media/*`, `themes/*` are not localized and do not move.

### Languages section

- Above the list, a switch row: **"Show the default language's code in addresses"**, with the two address
  patterns it switches between shown under it (`example.com/about` ↔ `example.com/ua/about`). Turning it either
  way asks for a confirmation that says every address of the default language changes and that the old ones
  redirect.
- In the list, a language that has variants gets **"In addresses"** in its "⋮" menu, opening a small dialog with
  a select of its code and variants; the default language gets a "⋮" menu for this one item. A language without
  variants shows nothing new. The row's address pattern (already shown) prints the prefix.
- Both are stored at once, like the other changes of the list, through two new actions in
  `Hata\Actions\Settings`: `SetDefaultLocalePrefixed(AdminUser $actor, bool $on)` and
  `SetContentLocalePrefix(AdminUser $actor, string $code, string $prefix)` (refusals: not added, not a variant of
  that language), each authorizing `settings.edit`.

### Cost per request

Unchanged: config reads. `entries()` gains one array lookup per language; the variants map is built once per
`LanguageCatalog` instance (it is a singleton) from config.

## Tests

In `tests/Feature/Localization`: the six rows of the table for a record, a list and the home page; the query
string and the cache header on each redirect; no `Set-Cookie` and no query on any of the redirects; a Livewire update on a prefixed default-language page; `route()`,
the switcher, `hreflang`, canonical and the sitemap with the switch on and with a variant; `<html lang>` stays the
code; an invalid, repeated or code-shaped variant in config is dropped; a stored prefix that is no longer a
variant falls back to the code; the pattern and the reserved slugs carry the variants; serialization of the
routes still passes; the two actions, their refusals and permission; the section's switch and dialog.

## Documents

`docs/specs/languages.md` (addresses, routing, the section, known limitations), `docs/specs/site-settings.md`
(the new key), `docs/specs/package.md` (the `content.prefixes` config), decision 88 in `docs/decisions.md` and
its line in `CLAUDE.md`, English and Ukrainian strings.

## Left to the builder

- The exact shipped list of variants.
- Whether the variants map lives on `LanguageCatalog` or a small class beside it.
- The wording of the confirmations and the layout of the switch row, in the look of the section's other cards.

## Release

`v0.8.0`. After it, in the demo: `content.prefixes` is not needed (`ua` ships), set Ukrainian's prefix to `ua`
and turn the switch on.
