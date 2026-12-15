<?php

namespace Hata\Support\Localization;

use Illuminate\Support\Facades\Route;

/**
 * The languages of the site's content: which are added, which are on, which is the default, and which one the
 * current request is in.
 *
 * Reads config only (`content.*`, written from the site settings), so a public request costs no query. The
 * default language is always in the list, on, and first; a broken stored value falls back to a working one
 * instead of breaking the site.
 */
class ContentLocales
{
    /**
     * The prefix of the route names registered under `{locale}` by Route::localized().
     */
    public const string ROUTE_PREFIX = 'localized.';

    /**
     * The session key that remembers the language of the site a visitor last saw.
     */
    public const string SESSION_KEY = 'site_locale';

    private ?string $current = null;

    /**
     * The localized route this request matched, without the name prefix and the locale parameter.
     *
     * @var array{name: string, parameters: array<string, mixed>}|null
     */
    private ?array $currentRoute = null;

    /**
     * The alternates the current page handed over itself (a content record), or null to build them from the route.
     *
     * @var array<string, string>|null
     */
    private ?array $alternates = null;

    /**
     * The config the memo of entries() was built from, and its result: built again when any of it changes (the site
     * settings are applied after this singleton may be made, and a test sets config mid-test). An identical array
     * is compared by pointer first, so the check costs three config reads.
     *
     * @var array{content: mixed, languages: mixed, locale: mixed, entries: list<array{code: string, active: bool, prefix: string}>}|null
     */
    private ?array $entries = null;

    public function __construct(private readonly LanguageCatalog $catalog) {}

    /**
     * The added languages as stored, made valid: the default first, then in the order added. A language's `prefix`
     * is the first segment of its addresses: the stored one when it is the code or one of the language's variants
     * (LanguageCatalog), else the code.
     *
     * @return list<array{code: string, active: bool, prefix: string}>
     */
    public function entries(): array
    {
        // Everything the entries are read from: `hata.content` holds the languages, the default, the interface
        // default and the site's variants, `hata.languages` the catalogue, and `app.locale` stands in for an unset
        // interface default.
        $content = config('hata.content');
        $languages = config('hata.languages');
        $locale = config('app.locale');

        if ($this->entries !== null && $this->entries['content'] === $content && $this->entries['languages'] === $languages && $this->entries['locale'] === $locale) {
            return $this->entries['entries'];
        }

        $entries = $this->buildEntries();
        $this->entries = ['content' => $content, 'languages' => $languages, 'locale' => $locale, 'entries' => $entries];

        return $entries;
    }

    /**
     * @return list<array{code: string, active: bool, prefix: string}>
     */
    private function buildEntries(): array
    {
        $entries = [];

        foreach ((array) config('hata.content.locales') as $entry) {
            $code = is_array($entry) ? ($entry['code'] ?? null) : null;

            if (! is_string($code) || isset($entries[$code]) || ! $this->catalog->has($code)) {
                continue;
            }

            $prefix = $entry['prefix'] ?? null;

            $entries[$code] = [
                'code' => $code,
                'active' => (bool) ($entry['active'] ?? false),
                'prefix' => is_string($prefix) && in_array($prefix, $this->catalog->variantsOf($code), true) ? $prefix : $code,
            ];
        }

        $default = config('hata.content.default_locale');

        if (! is_string($default) || ! isset($entries[$default])) {
            $default = match (true) {
                isset($entries[$this->interfaceDefault()]) => $this->interfaceDefault(),
                $entries !== [] => array_key_first($entries),
                is_string($default) && $this->catalog->has($default) => $default,
                default => $this->interfaceDefault(),
            };
        }

        $prefix = $entries[$default]['prefix'] ?? $default;
        unset($entries[$default]);

        return [['code' => $default, 'active' => true, 'prefix' => $prefix], ...array_values($entries)];
    }

    /**
     * @return list<Language>
     */
    public function all(): array
    {
        return array_map(fn (array $entry): Language => $this->language($entry['code']), $this->entries());
    }

    /**
     * @return list<Language>
     */
    public function active(): array
    {
        return array_values(array_map(
            fn (array $entry): Language => $this->language($entry['code']),
            array_filter($this->entries(), fn (array $entry): bool => $entry['active']),
        ));
    }

    /**
     * The codes of every language added to the site, in their order.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        return array_map(fn (Language $language): string => $language->code, $this->all());
    }

    /**
     * The codes of the switched-on languages, in their order.
     *
     * @return list<string>
     */
    public function activeCodes(): array
    {
        return array_map(fn (Language $language): string => $language->code, $this->active());
    }

    public function default(): Language
    {
        return $this->language($this->defaultCode());
    }

    public function defaultCode(): string
    {
        return $this->entries()[0]['code'];
    }

    public function has(string $code): bool
    {
        return array_any($this->entries(), fn (array $entry): bool => $entry['code'] === $code);
    }

    public function isActive(string $code): bool
    {
        return array_any($this->entries(), fn (array $entry): bool => $entry['code'] === $code && $entry['active']);
    }

    /**
     * The first segment of a language's addresses: its prefix, or the code itself for a language not on the site.
     */
    public function prefix(string $code): string
    {
        foreach ($this->entries() as $entry) {
            if ($entry['code'] === $code) {
                return $entry['prefix'];
            }
        }

        return $code;
    }

    /**
     * Whether the default language's addresses carry its prefix too (the `content_prefix_default` site setting).
     */
    public function prefixesDefault(): bool
    {
        return (bool) config('hata.content.prefix_default');
    }

    /**
     * The language of a public address from its `{locale}` route parameter: the site language whose prefix, code or
     * other variant it is, the default language when the address has none, else the segment itself. An address
     * whose language is not active answers 404 (isActive()). Shared by SetContentLocale and LookUpContent, so both
     * read an address the same way.
     */
    public function codeForPrefix(mixed $prefix): string
    {
        $entry = $this->entryForPrefix($prefix, $this->entries());

        return $entry['code'] ?? (string) $prefix;
    }

    /**
     * The site's host as the admin shows it in front of an address (`example.com`, `example.com/site`): the root
     * address without its scheme.
     */
    public function host(): string
    {
        return (string) preg_replace('#^https?://#', '', rtrim(url('/'), '/'));
    }

    /**
     * The first segment an address in the language codeForPrefix() names should have: null for the default language
     * while its prefix is off, else that language's prefix. A segment that names no site language is returned as it
     * is: nothing to redirect to, the address answers 404 later.
     */
    public function canonicalPrefix(mixed $prefix): ?string
    {
        $entries = $this->entries();
        $entry = $this->entryForPrefix($prefix, $entries);

        if ($entry === null) {
            return (string) $prefix;
        }

        if ($entry['code'] === $entries[0]['code'] && ! $this->prefixesDefault()) {
            return null;
        }

        return $entry['prefix'];
    }

    /**
     * The site's default interface language: what guests and users without a language of their own see in
     * the admin and on the sign-in pages. Not `app.locale`, which holds the current request's language once
     * the middleware has run.
     */
    public function interfaceDefault(): string
    {
        return (string) (config('hata.content.interface_default') ?? config('app.locale'));
    }

    /**
     * The content language of this request: the one in the address on a public page, the default elsewhere.
     */
    public function current(): Language
    {
        return $this->language($this->current ?? $this->defaultCode());
    }

    /**
     * @param  array{name: string, parameters: array<string, mixed>}|null  $route
     */
    public function setCurrent(string $code, ?array $route = null): void
    {
        $this->current = $code;
        $this->currentRoute = $route;
        // A new request starts without the alternates a previous page handed over.
        $this->alternates = null;
    }

    /**
     * The address of a localized route in a language (the current one when null): the plain route for the
     * default language while its prefix is off, the copy prefixed with the language's prefix otherwise. A site's own
     * route for `/` takes the address of Hata's `home` (`HomePage`), and with it the name once Laravel refreshes its
     * lookups: the home's address stays `/`.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function route(string $name, array $parameters = [], ?string $locale = null, bool $absolute = true): string
    {
        $prefix = $this->canonicalPrefix($locale ?? $this->current()->code);

        if ($prefix === null && $name === 'home' && ! Route::has('home')) {
            return $absolute ? url('/') : '/';
        }

        return $prefix === null
            ? route($name, $parameters, $absolute)
            : route(self::ROUTE_PREFIX.$name, ['locale' => $prefix, ...$parameters], $absolute);
    }

    /**
     * The current page in every active language, for a language switcher and `hreflang`. Empty outside a
     * localized route. A page whose address differs per language (a content record) hands its own over with
     * useAlternates().
     *
     * @return array<string, string> code => address
     */
    public function alternates(): array
    {
        if ($this->alternates !== null) {
            return $this->alternates;
        }

        if ($this->currentRoute === null || ! Route::has(self::ROUTE_PREFIX.$this->currentRoute['name'])) {
            return [];
        }

        $alternates = [];

        foreach ($this->active() as $language) {
            $alternates[$language->code] = $this->route($this->currentRoute['name'], $this->currentRoute['parameters'], $language->code);
        }

        return $alternates;
    }

    /**
     * The language switcher's links, ready to print: every active language with the address its link leads to (this
     * page in it when there is one, else that language's home page) and whether it is the page's language.
     *
     * @return list<array{code: string, name: string, hreflang: string, url: string, current: bool}>
     */
    public function switcher(): array
    {
        $current = $this->current()->code;
        $alternates = $this->alternates();
        $links = [];

        foreach ($this->active() as $language) {
            $links[] = [
                'code' => $language->code,
                'name' => $language->native,
                'hreflang' => $language->hreflang(),
                'url' => $language->code === $current
                    ? url()->current()
                    : $alternates[$language->code] ?? $this->route('home', [], $language->code),
                'current' => $language->code === $current,
            ];
        }

        return $links;
    }

    /**
     * Use exactly these addresses as the current page's alternates (code => address), in place of the current route
     * rebuilt in every active language. Reset when the next request sets the current language.
     *
     * @param  array<string, string>  $alternates
     */
    public function useAlternates(array $alternates): void
    {
        $this->alternates = $alternates;
    }

    /**
     * The site language an address segment names, by its prefix, its code or another of its variants; the default one
     * for no segment.
     *
     * @param  list<array{code: string, active: bool, prefix: string}>  $entries
     * @return array{code: string, active: bool, prefix: string}|null
     */
    private function entryForPrefix(mixed $prefix, array $entries): ?array
    {
        if (! is_string($prefix)) {
            return $entries[0];
        }

        foreach ($entries as $entry) {
            if ($entry['prefix'] === $prefix || $entry['code'] === $prefix) {
                return $entry;
            }
        }

        // An unchosen variant (`ua` while Ukrainian's prefix is `uk`) is reserved for its language anyway: it is read
        // as that language, so its old addresses are sent to the chosen prefix instead of answering 404.
        foreach ($entries as $entry) {
            if (in_array($prefix, $this->catalog->variantsOf($entry['code']), true)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * A language by its code. One that is not in the catalogue (an interface language with a code of its own)
     * still gets a name, from the interface languages.
     */
    public function language(string $code): Language
    {
        $name = (string) (config('hata.panel.interface_locales')[$code] ?? $code);

        return $this->catalog->find($code) ?? new Language($code, $name, $name);
    }
}
