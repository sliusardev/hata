<?php

namespace Hata\Redirects;

use Hata\Support\Content\ContentRouter;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;

/**
 * An address of this site in the one form it is compared in: the path without the host, percent-decoded, with one
 * leading slash, no trailing one and no doubled ones, its letter case kept; the query, when there is one, with its
 * parameters sorted. What would change its meaning when read again (`%`, `?`, `#`, a space) stays encoded, so
 * parsing the text of an address gives the same address.
 */
final readonly class OldAddress
{
    public const int MAX = 2048;

    private function __construct(public string $path, public ?string $query) {}

    /**
     * From what a person typed or an import read.
     *
     * @throws InvalidAddress
     */
    public static function parse(string $text): self
    {
        $text = trim($text);

        if ($text === '') {
            throw new InvalidAddress('source_empty', 'source');
        }

        if (! mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidAddress('source_invalid', 'source');
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $text) === 1) {
            $text = OwnSite::strip($text) ?? throw new InvalidAddress('other_site', 'source');
        }

        $address = self::normalise($text) ?? throw new InvalidAddress('source_invalid', 'source');

        if (mb_strlen($address->text()) > self::MAX) {
            throw new InvalidAddress('too_long', 'source');
        }

        return $address;
    }

    /**
     * The address a visitor asked for, or null when it is not text. Read from the request line, not from
     * `getPathInfo()`, which takes `/index.php` for this site's own front controller and drops it.
     */
    public static function fromRequest(Request $request): ?self
    {
        // `/x` may be sent as a full address too
        $uri = (string) preg_replace('#^https?://[^/?]*#i', '', $request->getRequestUri());
        $base = $request->getBasePath();

        $uri = $base !== '' && str_starts_with($uri, $base.'/') ? substr($uri, strlen($base)) : $uri;

        // a query that is not text (an old encoding, a line break) must not lose the redirect of the path
        return self::normalise($uri) ?? self::normalise(explode('?', $uri, 2)[0]);
    }

    public function text(): string
    {
        return $this->query === null ? $this->path : $this->path.'?'.$this->query;
    }

    public function hash(): string
    {
        return hash('sha256', $this->text());
    }

    public function pathHash(): string
    {
        return hash('sha256', $this->path);
    }

    /**
     * The hashes it is looked up by, in order: with its query, then the path alone.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return $this->query === null ? [$this->pathHash()] : [$this->hash(), $this->pathHash()];
    }

    /**
     * The address `RedirectToLanguagePrefix` would send this one to: with the first segment its language should have.
     * The same address where there is nothing to change.
     */
    public function withLanguagePrefix(): self
    {
        $path = ltrim($this->path, '/');

        if (preg_match('#^'.ContentRouter::PATH_PATTERN.'\z#', $path) !== 1) {
            return $this;
        }

        $locales = app(ContentLocales::class);
        $segments = explode('/', $path);
        $prefix = $locales->has($locales->codeForPrefix($segments[0])) ? array_shift($segments) : null;
        $canonical = $locales->canonicalPrefix($prefix);

        return new self('/'.implode('/', $canonical === null ? $segments : [$canonical, ...$segments]), $this->query);
    }

    private static function normalise(string $text): ?self
    {
        [$path, $query] = [...explode('?', explode('#', $text, 2)[0], 2), null];

        $path = rawurldecode((string) $path);
        $path = '/'.trim((string) preg_replace('#/+#', '/', $path), '/');

        $pairs = [];

        foreach (explode('&', (string) $query) as $pair) {
            [$name, $value] = [...explode('=', $pair, 2), ''];
            [$name, $value] = [urldecode($name), urldecode($value)];

            if ($name.$value !== '') {
                $pairs[] = self::encode($name, '&=+\\\\').($value === '' ? '' : '='.self::encode($value, '&=+\\\\'));
            }
        }

        sort($pairs, SORT_STRING);

        $address = new self(self::encode($path), $pairs === [] ? null : implode('&', $pairs));

        // a line break or another control character is never a part of an address somebody means
        return mb_check_encoding($address->text(), 'UTF-8') && preg_match('/%(?:[01][0-9A-F]|7F)/', $address->text()) !== 1 ? $address : null;
    }

    private static function encode(string $text, string $also = ''): string
    {
        return (string) preg_replace_callback(
            '/[\x00-\x20\x7F%?#'.$also.']/',
            fn (array $match): string => rawurlencode($match[0]),
            $text,
        );
    }
}
