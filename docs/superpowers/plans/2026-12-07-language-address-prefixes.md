# Language Prefixes in Addresses Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A site can put the default language's prefix into its addresses (`/` → `/ua`, `/about` → `/ua/about`) and give a language a prefix other than its code (`uk` at `/ua/…`), both from Site settings → Languages.

**Architecture:** A language's possible prefixes ("variants") are code and config (`config/internal/languages.php`, `hata.content.prefixes`), so the `{locale}` route pattern stays cacheable. Which prefix a language uses and whether the default language shows it are two stored settings read by `ContentLocales`, whose `route()` already builds every public address. A new sessionless middleware answers all prefix redirects before `StartSession`.

**Tech Stack:** PHP 8.4, Laravel 13, Livewire 4 SFC, Flux free, Pest on Testbench.

**Spec:** `docs/superpowers/specs/2026-12-07-language-address-prefixes-design.md` (read it first; it holds the reasons). Also `docs/specs/languages.md` for how the area works today.

## Global Constraints

- A language's **code** never changes meaning: `hreflang`, `<html lang>`, `entries.locale`, `app()->getLocale()`, the session's `site_locale` and everything in the admin use the code. Only the address segment is the prefix.
- The route table depends on code and config only, never on the stored settings.
- A redirect is `301`, `Cache-Control: no-cache`, keeps the query string, starts no session, sets no cookie, runs no query.
- Addresses carry no trailing slash.
- A variant: `^[a-z0-9-]{2,10}$`, not a catalogue code, owned by one language. An invalid one is dropped silently on a request.
- Nothing stored about prefixes → the site behaves exactly as before this change.
- Every new string in `resources/lang/en` and `resources/lang/uk` in the same task. Shipped migrations are not touched (none is needed).
- Before any test run: `bootstrap/cache/config.php` must not exist. Never two Pest runs at once. No `pest --parallel`.
- Commit per task, on a branch `language-address-prefixes`.

## Review Focus

1. A record saved before a variant was added whose first segment equals that variant (`/ua` as a page): expected to be reported by `content:check`, not silently hidden. Test in Task 1.
2. A stored prefix that stops being a variant (the site removed it from config): the language falls back to its code and its pages answer, no 404 and no redirect loop. Test in Task 2.
3. The default language changed in the admin while the switch is on: the new default's addresses are prefixed, the old default's stay prefixed, and no address redirects to itself. Test in Task 3.
4. A Livewire component on a prefixed default-language page (`/ua/…`): its update request keeps the language and is never redirected. Test in Task 3.
5. An existing action that rewrites the language list (switching a language on or off, adding, removing, making default) must not drop another language's stored prefix. Test in Task 4.

---

## File Structure

| File | Responsibility |
|---|---|
| `config/internal/languages.php` | `'prefixes'` on catalogue entries (shipped variants) |
| `config/hata.php` | `content.prefixes` (a site's own), `content.prefix_default` |
| `src/Support/Localization/LanguageCatalog.php` | the valid variants map, the route pattern |
| `src/Support/Localization/ReservedSlugs.php` | variants are reserved |
| `src/Support/Localization/ContentLocales.php` | a language's prefix, the switch, prefix → code, the canonical prefix, `route()` |
| `src/Http/Middleware/RedirectToLanguagePrefix.php` (new) | every prefix redirect, before the session |
| `src/Http/Middleware/SetContentLocale.php`, `LookUpContent.php`, `src/Themes/ThemeErrorPages.php` | read the language through `codeForPrefix()`; no redirect left in them |
| `src/Actions/Settings/SetDefaultLocalePrefixed.php`, `SetContentLocalePrefix.php` (new) | store the two settings |
| `resources/views/livewire/admin/settings/sections/languages.blade.php` | the switch row, "In addresses" |
| `src/Console/Commands/CheckContentAddresses.php` | reports invalid variants and records hidden by one |

---

### Task 1: Variants in the catalogue, the route pattern and the reserved slugs

**Files:**
- Modify: `config/internal/languages.php`, `config/hata.php` (the "Content languages" block), `src/Support/Localization/LanguageCatalog.php`, `src/Support/Localization/ReservedSlugs.php`, `src/Console/Commands/CheckContentAddresses.php`, `src/HataServiceProvider.php` (register `LanguageCatalog` as a singleton, next to `ContentLocales` at line 149)
- Test: `tests/Feature/Localization/LanguagePrefixVariantsTest.php` (new)

**Interfaces:**
- Produces, on `LanguageCatalog`:
  - `variants(): array<string, list<string>>` — code → its valid variants (codes without any are absent). Memoized on the instance.
  - `variantsOf(string $code): list<string>`
  - `invalidVariants(): list<array{code: string, variant: string, reason: 'format'|'code'|'repeated'}>` — what `variants()` dropped.
  - `pattern(): string` — now the codes plus every valid variant.

- [ ] **Step 1: Write the failing tests** in `LanguagePrefixVariantsTest.php`:

```php
it('ships ua as a variant of uk', fn () => expect(app(LanguageCatalog::class)->variantsOf('uk'))->toContain('ua'));

it('lets a site replace a language\'s variants', function () {
    config(['hata.content.prefixes' => ['uk' => ['ukr'], 'cs' => []]]);
    app()->forgetInstance(LanguageCatalog::class);
    $catalog = app(LanguageCatalog::class);
    expect($catalog->variantsOf('uk'))->toBe(['ukr'])
        ->and($catalog->variantsOf('cs'))->toBe([])
        ->and($catalog->variantsOf('ja'))->toBe(['jp']);
});

it('drops invalid variants and names them', function () {
    config(['hata.content.prefixes' => ['uk' => ['UA', 'de', 'x', 'ok1'], 'ru' => ['ok1']]]);
    app()->forgetInstance(LanguageCatalog::class);
    $catalog = app(LanguageCatalog::class);
    expect($catalog->variantsOf('uk'))->toBe(['ok1'])
        ->and($catalog->variantsOf('ru'))->toBe([])
        ->and(collect($catalog->invalidVariants())->pluck('reason', 'variant')->all())
        ->toBe(['UA' => 'format', 'de' => 'code', 'x' => 'format', 'ok1' => 'repeated']);
});

it('puts the variants into the route pattern and the reserved slugs', function () {
    expect(preg_match('#^('.app(LanguageCatalog::class)->pattern().')$#', 'ua'))->toBe(1)
        ->and(app(ReservedSlugs::class)->contains('ua'))->toBeTrue();
});
```

Plus two tests of `content:check` (follow the existing tests of that command for the setup): it prints a line for each invalid variant of `hata.content.prefixes`, and a line for a published page whose path's first segment is `ua` (create the record with the path written directly, as an older record would be).

- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Localization/LanguagePrefixVariantsTest.php` — FAIL (`variantsOf` undefined).
- [ ] **Step 3: Implement.** Shipped variants in `config/internal/languages.php`: `uk` → `ua`, `cs` → `cz`, `ja` → `jp`, `da` → `dk`, `el` → `gr`, and any other well-known country-code spelling that is not a catalogue code (check each against the file's keys; `se`, `kr` and the like are codes and stay out). `config/hata.php`: `'prefixes' => []` and `'prefix_default' => false` with a comment block in the file's style. A language listed in `hata.content.prefixes` replaces the catalogue's list for that language. "repeated": the first language in catalogue order keeps the variant. The first `/ua…` record check in `CheckContentAddresses` is one query on `entries.path` over the variants (exact match or `variant/%`).
- [ ] **Step 4: Run** the file again — PASS; then `vendor/bin/pest tests/Feature/Localization` — PASS.
- [ ] **Step 5: Commit** `Name the prefixes a language's addresses may use`.

---

### Task 2: `ContentLocales` knows a language's prefix and the switch

**Files:**
- Modify: `src/Support/Localization/ContentLocales.php`, `src/HataServiceProvider.php:252` (settings definitions), `src/Support/Seo/Sitemap.php:36` (`SETTINGS`)
- Test: `tests/Feature/Localization/LanguagePrefixesTest.php` (new)

**Interfaces:**
- Consumes: `LanguageCatalog::variantsOf()`.
- Produces, on `ContentLocales`:
  - `entries(): list<array{code: string, active: bool, prefix: string}>` — `prefix` is the stored one when it is the code or a valid variant of that language, else the code.
  - `prefix(string $code): string` (the code itself for a language not on the site)
  - `prefixesDefault(): bool` — `(bool) config('hata.content.prefix_default')`
  - `codeForPrefix(mixed $prefix): string` — null → the default code; a string → the site language whose prefix **or** code it is; else the string itself.
  - `canonicalPrefix(mixed $prefix): ?string` — the first segment the address should have for the language `codeForPrefix()` names: null for the default language with the switch off, else that language's prefix. For a string that names no site language: the string itself (no redirect; it 404s later).
  - `route()` — unchanged signature; the plain route when `canonicalPrefix` of the language is null, else `localized.<name>` with `locale` = the language's prefix.
  - `isDefaultPrefix()` is removed (Task 3 removes its two callers; keep it until then).
- Settings: `content_prefix_default` → `hata.content.prefix_default`, type `bool` (see how `home_page` passes `'int'`). `Sitemap::SETTINGS` gains `content_prefix_default` (`content_locales` is already there).

- [ ] **Step 1: Write the failing tests** (helper at the top of the file: `function languages(array $entries, string $default, bool $prefixed = false)` that sets `hata.content.locales`, `default_locale`, `prefix_default`):

```php
it('uses the code as the prefix unless a valid variant is stored', function () {
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true, 'prefix' => 'xx']], 'uk');
    $locales = app(ContentLocales::class);
    expect($locales->prefix('uk'))->toBe('ua')->and($locales->prefix('en'))->toBe('en');
});

it('falls back to the code when the stored prefix is no longer a variant', function () {
    config(['hata.content.prefixes' => ['uk' => []]]);
    app()->forgetInstance(LanguageCatalog::class);
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]], 'en');
    expect(app(ContentLocales::class)->prefix('uk'))->toBe('uk')
        ->and(app(ContentLocales::class)->route('home', [], 'uk', false))->toBe('/uk');
});

it('reads a language from its prefix or its code', function () {
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]], 'uk');
    $locales = app(ContentLocales::class);
    expect($locales->codeForPrefix('ua'))->toBe('uk')
        ->and($locales->codeForPrefix('uk'))->toBe('uk')
        ->and($locales->codeForPrefix(null))->toBe('uk')
        ->and($locales->codeForPrefix('de'))->toBe('de');
});

it('names the prefix an address should carry', function (bool $prefixed, mixed $has, ?string $should) {
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]], 'uk', $prefixed);
    expect(app(ContentLocales::class)->canonicalPrefix($has))->toBe($should);
})->with([
    [false, null, null], [false, 'ua', null], [false, 'uk', null], [false, 'en', 'en'],
    [true, null, 'ua'], [true, 'ua', 'ua'], [true, 'uk', 'ua'], [true, 'en', 'en'], [true, 'de', 'de'],
]);

it('builds addresses with the prefix', function (bool $prefixed, string $home, string $about) {
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]], 'uk', $prefixed);
    $locales = app(ContentLocales::class);
    expect($locales->route('home', [], 'uk', false))->toBe($home)
        ->and($locales->route('content', ['path' => 'about'], 'uk', false))->toBe($about)
        ->and($locales->route('content', ['path' => 'about'], 'en', false))->toBe('/en/about');
})->with([[false, '/', '/about'], [true, '/ua', '/ua/about']]);
```

Also: storing `content_prefix_default` through `SiteSettings::put()` moves the sitemap's `sitemap_changed_at` marker (copy the existing assertion for `content_locales`).

- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Localization/LanguagePrefixesTest.php` — FAIL.
- [ ] **Step 3: Implement** the interface above. Every existing caller of `entries()` that reads only `code` and `active` keeps working; PHPStan's array shapes on `ContentLocaleAction::store()` and the section's `siteLanguages()` gain `prefix` in Task 4 and 5.
- [ ] **Step 4: Run** the file — PASS; `composer types:check` — clean.
- [ ] **Step 5: Commit** `Give a content language its address prefix`.

---

### Task 3: Redirects before the session, and the middleware read the prefix

**Files:**
- Create: `src/Http/Middleware/RedirectToLanguagePrefix.php`
- Modify: `src/HataServiceProvider.php` (the `localized` macro near line 507: both groups get `[RedirectToLanguagePrefix::class, SetContentLocale::class]`; `configureMiddleware()`: `addToMiddlewarePriorityBefore(StartSession::class, RedirectToLanguagePrefix::class)` so it also runs before `LookUpContent`), `src/Http/Middleware/SetContentLocale.php` (remove the redirect branch and `withoutPrefix()`, update the class comment), `src/Http/Middleware/LookUpContent.php` (remove the `isDefaultPrefix` branch), `src/Themes/ThemeErrorPages.php:185-205` (`setContentLanguage()`), `src/Support/Localization/ContentLocales.php` (remove `isDefaultPrefix()`), `src/Support/Localization/ReservedSlugs.php` (it skips routes that carry `SetContentLocale`: unchanged, but confirm the new middleware does not alter that)
- Test: `tests/Feature/Localization/LanguagePrefixAddressesTest.php` (new); existing expectations in `ContentLanguagesTest.php` about the default prefix's 301 stay green

**Interfaces:**
- Consumes: `ContentLocales::canonicalPrefix()`, `codeForPrefix()`, `prefix()`.
- Produces: `RedirectToLanguagePrefix::handle(Request $request, Closure $next): Response` — when `canonicalPrefix($route->parameter('locale'))` differs from the parameter, a 301 to the same path with the first segment replaced, added or removed (query string kept, `Cache-Control: no-cache`); else `$next`. With no route or on Livewire's update route: `$next`.

- [ ] **Step 1: Write the failing tests.** Site: `uk` (prefix `ua`, default), `en`, both active; one published page `about` in each language (linked translations), the home page not chosen. Each row for the switch off and on:

```php
it('answers an address by the prefix it carries', function (bool $prefixed, string $address, int $status, ?string $location) {
    // set up as above
    $response = $this->get($address);
    $response->assertStatus($status);
    if ($location !== null) {
        $response->assertRedirect($location)->assertHeader('Cache-Control', 'no-cache, private');
        expect($response->headers->getCookies())->toBe([]);
    }
})->with([
    [false, '/about', 200, null],
    [false, '/ua/about?x=1', 301, '/about?x=1'],
    [false, '/uk/about', 301, '/about'],
    [false, '/en/about', 200, null],
    [true, '/about?x=1', 301, '/ua/about?x=1'],
    [true, '/', 301, '/ua'],
    [true, '/ua', 200, null],
    [true, '/ua/about', 200, null],
    [true, '/uk/about', 301, '/ua/about'],
    [true, '/en/about', 200, null],
    [true, '/wp-admin', 301, '/ua/wp-admin'],
    [true, '/ua/wp-admin', 404, null],
]);
```

(Assert the redirect target with the test host's base URL as the existing 301 test in `ContentLanguagesTest.php` does; copy its exact `Cache-Control` expectation.) Further tests in the same file:

- no query runs for any 301 row (`DB::enableQueryLog()`; the log is empty) and no session row is written (`sessions` driver `array`: `Set-Cookie` absent);
- on `/ua/about` with the switch on: `<html lang="uk"`, canonical `…/ua/about`, `hreflang="uk"` → `…/ua/about`, `hreflang="x-default"` → `…/ua/about`, the switcher's `en` link → `…/en/about`; `app()->getLocale()` during the request is `uk` and the session's `site_locale` is `uk`;
- `/sitemap.xml` lists `…/ua/about` and `…/ua`, not `…/about`;
- a 404 under `/ua/nothing` (switch on) renders with `lang="uk"`; under `/en/nothing` with `lang="en"`;
- Review Focus 3: switch on, make `en` the default through `SetDefaultContentLocale`: `/en/about` 200, `/ua/about` 200, `/about` 301 → `/en/about`, and following any 301 of the table never returns the address it came from;
- Review Focus 4: the Livewire test of `ContentLanguagesTest.php` ("a real Livewire component on a localized route through Livewire's update endpoint") repeated for a page at `/ua/…` with the switch on: the update answers 200 and the component still sees `uk`.

- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Localization/LanguagePrefixAddressesTest.php` — FAIL.
- [ ] **Step 3: Implement.** `SetContentLocale` keeps everything else it does and passes the **code** to `setCurrent()`. `ThemeErrorPages::setContentLanguage()`: with a route, `codeForPrefix($route->parameter('locale'))`; without one, the first path segment through `codeForPrefix()` when it names an active site language, else the default.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Localization tests/Feature/Themes tests/Feature/Content` (or the content tests' actual folder) — PASS; then the `SeoRoutesOff` and `AdminPath` suites — PASS.
- [ ] **Step 5: Commit** `Answer language prefix redirects before the session`.

---

### Task 4: The two actions, and the list keeps its prefixes

**Files:**
- Create: `src/Actions/Settings/SetDefaultLocalePrefixed.php`, `src/Actions/Settings/SetContentLocalePrefix.php`
- Modify: `src/Actions/Settings/ContentLocaleAction.php` (the `store()` shape), `AddContentLocale.php`, `RemoveContentLocale.php`, `SetContentLocaleActive.php`, `SetDefaultContentLocale.php` (each keeps every entry's `prefix`), `src/Exceptions/ContentLocaleException.php` (`notAVariant()`), `resources/lang/{en,uk}/site_settings.php` (the refusal's message, beside the existing `languages.errors.*`)
- Test: `tests/Feature/Localization/LanguagePrefixActionsTest.php` (new)

**Interfaces:**
- Produces:
  - `SetDefaultLocalePrefixed::handle(AdminUser $actor, bool $on): void` — stores `content_prefix_default` together with the whole list (through `store(..., more: [...])`).
  - `SetContentLocalePrefix::handle(AdminUser $actor, string $code, string $prefix): void` — refusals `ContentLocaleException::notAdded()`, `notAVariant()` (the prefix is neither the code nor one of `variantsOf($code)`).
  - `ContentLocaleAction::store()` takes `list<array{code: string, active: bool, prefix?: string}>` and writes `prefix` only when it differs from the code.

- [ ] **Step 1: Write the failing tests:** both actions store what `ContentLocales` then reads (`prefixesDefault()`, `prefix('uk') === 'ua'`); both refuse a user without `settings.edit` (`AuthorizationException`); `SetContentLocalePrefix` refuses `('de', 'de')` on a site without German (not added) and `('uk', 'ru')`, `('uk', 'zz')` (not a variant); setting the prefix back to `'uk'` removes the stored key; Review Focus 5 as a dataset over the four existing actions — with `uk` stored at prefix `ua`, after `AddContentLocale('de')`, `SetContentLocaleActive('en', false)`, `SetDefaultContentLocale('en')`, `RemoveContentLocale('en')` the prefix of `uk` is still `ua`.
- [ ] **Step 2: Run** the file — FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the file and `tests/Feature/Localization/ContentLanguagesTest.php` — PASS; `composer types:check` — clean.
- [ ] **Step 5: Commit** `Store a language's prefix and the default language's switch`.

---

### Task 5: The Languages section

**Files:**
- Modify: `resources/views/livewire/admin/settings/sections/languages.blade.php`, `resources/lang/{en,uk}/site_settings.php` (under `languages`)
- Test: `tests/Feature/Admin/Settings/LanguagesSectionTest.php`

**Interfaces:**
- Consumes: the two actions of Task 4, `ContentLocales::prefix()`, `prefixesDefault()`, `LanguageCatalog::variantsOf()`.
- Produces, on the section component: `confirmPrefixDefault(): void` (opens the confirmation), `setPrefixDefault(SetDefaultLocalePrefixed $action): void`, `editPrefix(string $code): void` (opens the dialog), `savePrefix(SetContentLocalePrefix $action): void`; `siteLanguages()` rows gain `prefix: string` and `variants: list<string>`.

- [ ] **Step 1: Write the failing tests** in `LanguagesSectionTest.php`, in the style of its existing ones: the section shows the switch row and its two example addresses; confirming the switch stores `content_prefix_default = true` and toasts; a language with variants has the "In addresses" menu item and one without has none (`uk` vs `en`); the default language's row has a "⋮" menu holding only that item when it has variants; saving the dialog with `ua` stores the prefix and the row's address pattern prints `/ua/…`; a tampered `savePrefix` with `zz` is a danger toast and stores nothing; a user without `settings.edit` cannot call either.
- [ ] **Step 2: Run** the file — FAIL.
- [ ] **Step 3: Implement.** The switch row is a card row above the list, in the look of the section's other cards (`flux:switch`, the heading, a description that prints the two patterns for the current default language, e.g. `/about` ↔ `/ua/about`); the switch does not flip until the confirmation is accepted (`<x-hata::confirm-modal>` as the list's other confirmations; text: every address of the default language changes, the old ones redirect to the new). "In addresses" opens a `flux:modal` with a native `flux:select` of the code and its variants, a line saying the language itself stays `<code>` for search engines, and Save. Both go through the section's existing `changeLanguages()` (stored at once, reload, toast). Update `list_description`, which today says "The default language opens without a prefix". Strings in both languages; Ukrainian labels: «Показувати код мови за замовчуванням в адресах», «В адресах».
- [ ] **Step 4: Run** the file and `tests/Feature/Localization/TranslationParityTest.php` — PASS.
- [ ] **Step 5: Commit** `Add the address prefix controls to the Languages section`.

---

### Task 6: Documents, the full checks and the release

**Files:**
- Modify: `docs/specs/languages.md` (The site's languages, Addresses, Routing, Languages section, Performance, Not included, Tests, Known limitations), `docs/specs/site-settings.md` (the key registry: `content_prefix_default`), `docs/specs/package.md` (the published config: `content.prefixes`, `content.prefix_default`), `docs/specs/content.md` (where it says the default language's prefix answers a 301 in `LookUpContent`/`SetContentLocale`), `docs/decisions.md` (decision 88, at the end), `CLAUDE.md` (index line `88. A language's address prefix is chosen from known variants, and the default language may carry its own`; the Languages convention line mentions the prefix), `README.md` only if it describes the address scheme

- [ ] **Step 1:** Write the documents. Decision 88 states the date (2026-12-07), the choice (approach A of the spec), the two rejected approaches with their cost, the sessionless redirect and why, and "no trailing slash".
- [ ] **Step 2:** `npm run build`, then `git status dist` — commit `dist/` if it changed (the section's view gained classes).
- [ ] **Step 3:** Confirm `bootstrap/cache/config.php` is absent, then `composer test` (Pint, PHPStan, Pest on SQLite) — all green. Then the suite on MySQL and on PostgreSQL, one after the other (connection settings as in `.github/workflows/tests.yml`; local MySQL at `-h127.0.0.1`, root, no password; PostgreSQL user `root`, database `hata_testing`).
- [ ] **Step 4: Commit** `Document language address prefixes`.
- [ ] **Step 5:** Stop here for the user's browser pass on the demo (https://hata.test; the demo follows this checkout through its path repository): the switch, "In addresses" for Ukrainian → `ua`, the public addresses, the language switcher, `/sitemap.xml`. Merge, push, `gh run watch` and the tag `v0.8.0` happen only on the user's word.
