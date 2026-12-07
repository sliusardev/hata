<?php

namespace Hata\Support\Localization;

/**
 * The built-in list of languages a site's content can be in. Code, not data: the route pattern is built from
 * it, so routes never depend on the database.
 */
class LanguageCatalog
{
    /**
     * The config arrays the memo was computed from, and its result: recomputed when either changes (a test may set
     * them after this singleton was made). An identical array is compared by pointer first, so the check is cheap.
     *
     * @var array{languages: mixed, prefixes: mixed, valid: array<string, list<string>>, invalid: list<array{code: string, variant: string, reason: 'format'|'code'|'repeated'}>}|null
     */
    private ?array $variants = null;

    /**
     * @return array<string, Language>
     */
    public function all(): array
    {
        $languages = [];

        foreach ((array) config('hata.languages') as $code => $entry) {
            $languages[(string) $code] = new Language((string) $code, (string) $entry['name'], (string) $entry['native'], (bool) ($entry['rtl'] ?? false));
        }

        return $languages;
    }

    public function has(string $code): bool
    {
        return array_key_exists($code, (array) config('hata.languages'));
    }

    public function find(string $code): ?Language
    {
        $entry = config('hata.languages')[$code] ?? null;

        return $entry === null ? null : new Language($code, (string) $entry['name'], (string) $entry['native'], (bool) ($entry['rtl'] ?? false));
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_map(strval(...), array_keys((array) config('hata.languages')));
    }

    /**
     * The route pattern of the `{locale}` prefix: any catalogue code and any valid variant, and nothing else.
     */
    public function pattern(): string
    {
        $prefixes = [...$this->codes(), ...array_merge(...array_values($this->variants()))];

        return implode('|', array_map(fn (string $code): string => preg_quote($code, '#'), $prefixes));
    }

    /**
     * The valid variants of every language that has any: the spellings its address prefix may take besides its
     * code. The catalogue's `prefixes`, each replaced by the site's `hata.content.prefixes` for a language listed
     * there.
     *
     * @return array<string, list<string>>
     */
    public function variants(): array
    {
        return $this->resolveVariants()['valid'];
    }

    /**
     * @return list<string>
     */
    public function variantsOf(string $code): array
    {
        return $this->variants()[$code] ?? [];
    }

    /**
     * The variants `variants()` dropped, and why: `format` (not 2 to 10 of a-z, 0-9 and `-`), `code` (a catalogue
     * code) or `repeated` (another language took it first).
     *
     * @return list<array{code: string, variant: string, reason: 'format'|'code'|'repeated'}>
     */
    public function invalidVariants(): array
    {
        return $this->resolveVariants()['invalid'];
    }

    /**
     * A repeated variant is kept by the first language that claims it: the site's `hata.content.prefixes` in its
     * order, then the catalogue in its order. Never throws: an invalid variant is only left out.
     *
     * @return array{languages: mixed, prefixes: mixed, valid: array<string, list<string>>, invalid: list<array{code: string, variant: string, reason: 'format'|'code'|'repeated'}>}
     */
    private function resolveVariants(): array
    {
        $languages = config('hata.languages');
        $prefixes = config('hata.content.prefixes');

        if ($this->variants !== null && $this->variants['languages'] === $languages && $this->variants['prefixes'] === $prefixes) {
            return $this->variants;
        }

        $catalogue = (array) $languages;
        $lists = [];

        foreach ((array) $prefixes as $code => $list) {
            if (array_key_exists($code, $catalogue)) {
                $lists[(string) $code] = (array) $list;
            }
        }

        foreach ($catalogue as $code => $entry) {
            $lists[(string) $code] ??= (array) ($entry['prefixes'] ?? []);
        }

        $valid = [];
        $invalid = [];
        $owners = [];

        foreach ($lists as $code => $list) {
            foreach ($list as $variant) {
                $variant = is_scalar($variant) ? (string) $variant : '';
                /** @var 'format'|'code'|'repeated'|null $reason */
                $reason = match (true) {
                    preg_match('/^[a-z0-9-]{2,10}\z/', $variant) !== 1 => 'format',
                    array_key_exists($variant, $catalogue) => 'code',
                    isset($owners[$variant]) && $owners[$variant] !== $code => 'repeated',
                    default => null,
                };

                if ($reason !== null) {
                    $invalid[] = ['code' => $code, 'variant' => $variant, 'reason' => $reason];
                } elseif (! isset($owners[$variant])) {
                    $owners[$variant] = $code;
                    $valid[$code][] = $variant;
                }
            }
        }

        return $this->variants = ['languages' => $languages, 'prefixes' => $prefixes, 'valid' => $valid, 'invalid' => $invalid];
    }
}
