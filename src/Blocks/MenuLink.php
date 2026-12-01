<?php

namespace Hata\Blocks;

/**
 * Where a menu item or a slide leads: a record (by its group of translations, so it follows the visitor's language),
 * the home page, a type's list at its base, or a URL. Stored as `array{kind: string, group?: int, type?: string,
 * url?: string}`, holding only the key its kind needs. Resolving it to an address is the public side's job.
 */
final readonly class MenuLink
{
    public const string KIND_ENTRY = 'entry';

    public const string KIND_HOME = 'home';

    public const string KIND_LIST = 'list';

    public const string KIND_URL = 'url';

    public const array KINDS = [self::KIND_ENTRY, self::KIND_HOME, self::KIND_LIST, self::KIND_URL];

    /**
     * The longest URL a link stores.
     */
    public const int MAX_URL = 2048;

    private function __construct(
        public string $kind,
        public ?int $group = null,
        public ?string $type = null,
        public ?string $url = null,
    ) {}

    public static function entry(int $group): self
    {
        return new self(self::KIND_ENTRY, group: $group);
    }

    public static function home(): self
    {
        return new self(self::KIND_HOME);
    }

    public static function list(string $type): self
    {
        return new self(self::KIND_LIST, type: $type);
    }

    /**
     * A link to a URL; null when the URL is not one a link may hold (see isAllowedUrl()).
     */
    public static function url(string $url): ?self
    {
        $url = self::trimUrl($url);

        return self::isAllowedUrl($url) ? new self(self::KIND_URL, url: $url) : null;
    }

    /**
     * The link a stored or form value describes, or null when it describes none: an unknown kind, or a kind without
     * its target (no group, no type, a URL that is not allowed). Lenient about the shape, never about the URL.
     */
    public static function from(mixed $value): ?self
    {
        if (! is_array($value)) {
            return null;
        }

        $group = $value['group'] ?? null;
        $type = $value['type'] ?? null;
        $url = $value['url'] ?? null;

        return match ($value['kind'] ?? null) {
            self::KIND_ENTRY => is_int($group) || (is_string($group) && ctype_digit($group)) ? ((int) $group > 0 ? self::entry((int) $group) : null) : null,
            self::KIND_HOME => self::home(),
            self::KIND_LIST => is_string($type) && $type !== '' ? self::list($type) : null,
            self::KIND_URL => is_string($url) ? self::url($url) : null,
            default => null,
        };
    }

    /**
     * Whether a link may lead to the URL: `http://` or `https://` with a host, `mailto:`, `tel:`, or a path of this
     * site starting with one `/`. Anything else is refused (`javascript:`, `data:`, `//host`, `/\host`), whatever its
     * case and the white space or control characters in front of it; a URL with a control character anywhere is
     * refused too. The security boundary of a link: checked on save, and again by the public side.
     */
    public static function isAllowedUrl(string $url): bool
    {
        $url = self::trimUrl($url);

        if ($url === '' || strlen($url) > self::MAX_URL || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }

        return preg_match('~^(?:https?://[^/\\\\\s?#]|mailto:.|tel:.|/(?![/\\\\]))~i', $url) === 1;
    }

    /**
     * The stored shape: the kind and its target only.
     *
     * @return array{kind: string, group?: int, type?: string, url?: string}
     */
    public function toArray(): array
    {
        return match ($this->kind) {
            self::KIND_ENTRY => ['kind' => $this->kind, 'group' => (int) $this->group],
            self::KIND_LIST => ['kind' => $this->kind, 'type' => (string) $this->type],
            self::KIND_URL => ['kind' => $this->kind, 'url' => (string) $this->url],
            default => ['kind' => $this->kind],
        };
    }

    /**
     * The shape the admin form binds: every key present, the empty ones blank.
     *
     * @return array{kind: string, group: int|null, type: string, url: string}
     */
    public static function formValue(?self $link, string $kind = ''): array
    {
        return [
            'kind' => $link->kind ?? $kind,
            'group' => $link?->group,
            'type' => $link->type ?? '',
            'url' => $link->url ?? '',
        ];
    }

    /**
     * The URL without the white space and control characters around it.
     */
    private static function trimUrl(string $url): string
    {
        return trim($url, "\x00..\x20\x7F");
    }
}
