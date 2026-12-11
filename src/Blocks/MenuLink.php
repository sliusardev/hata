<?php

namespace Hata\Blocks;

/**
 * Where a menu item or a slide leads: a record (by its group of translations, so it follows the visitor's language),
 * the home page, a type's list at its base, a URL, or a record of a resource with public pages (by its resource and
 * its key; the public side follows its translations too). Stored as `array{kind: string, group?: int, type?: string,
 * url?: string, resource?: string, record?: int|string}`, holding only the keys its kind needs, never an address:
 * resolving it to one is the public side's job, so a rename or a new language prefix never breaks a link.
 */
final readonly class MenuLink
{
    public const string KIND_ENTRY = 'entry';

    public const string KIND_HOME = 'home';

    public const string KIND_LIST = 'list';

    public const string KIND_URL = 'url';

    public const string KIND_RECORD = 'record';

    public const array KINDS = [self::KIND_ENTRY, self::KIND_HOME, self::KIND_LIST, self::KIND_URL, self::KIND_RECORD];

    /**
     * The longest URL a link stores.
     */
    public const int MAX_URL = 2048;

    /**
     * A resource's key, and a record's key that is not a number (a ULID, a UUID), as a link stores them.
     */
    private const string KEY_FORMAT = '/^[A-Za-z0-9_-]{1,64}$/';

    private function __construct(
        public string $kind,
        public ?int $group = null,
        public ?string $type = null,
        public ?string $url = null,
        public ?string $resource = null,
        public int|string|null $record = null,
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
     * A link to a record of a resource with public pages, by the resource's key and the record's.
     */
    public static function record(string $resource, int|string $record): self
    {
        return new self(self::KIND_RECORD, resource: $resource, record: $record);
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
            self::KIND_RECORD => self::recordFrom($value['resource'] ?? null, $value['record'] ?? null),
            default => null,
        };
    }

    /**
     * The key a link's target is known by, for a lookup of the records links lead to: an `entry` link's group, a
     * `record` link's `resource:key`; null for the other kinds.
     */
    public function targetKey(): int|string|null
    {
        return match ($this->kind) {
            self::KIND_ENTRY => $this->group,
            self::KIND_RECORD => self::recordKey((string) $this->resource, (string) $this->record),
            default => null,
        };
    }

    /**
     * The key a record link is known by (`targetKey()`): `<resource>:<record>`.
     */
    public static function recordKey(string $resource, int|string $record): string
    {
        return $resource.':'.$record;
    }

    /**
     * The groups the `entry` links lead to, each once.
     *
     * @param  list<self>  $links
     * @return list<int>
     */
    public static function groups(array $links): array
    {
        $groups = [];

        foreach ($links as $link) {
            if ($link->kind === self::KIND_ENTRY) {
                $groups[(int) $link->group] = true;
            }
        }

        return array_keys($groups);
    }

    /**
     * The records the `record` links lead to, by resource key, each once.
     *
     * @param  list<self>  $links
     * @return array<string, list<int|string>>
     */
    public static function records(array $links): array
    {
        $records = [];

        foreach ($links as $link) {
            if ($link->kind === self::KIND_RECORD) {
                $records[(string) $link->resource][(string) $link->record] = $link->record;
            }
        }

        return array_map(array_values(...), $records);
    }

    /**
     * A record link from a value, lenient about the shape: a resource key, and a record key that is a positive number
     * (as a number or digits) or a short string of letters, digits, `-` and `_`.
     */
    private static function recordFrom(mixed $resource, mixed $record): ?self
    {
        if (! is_string($resource) || preg_match(self::KEY_FORMAT, $resource) !== 1) {
            return null;
        }

        return match (true) {
            is_int($record) => $record > 0 ? self::record($resource, $record) : null,
            is_string($record) && ctype_digit($record) => (int) $record > 0 ? self::record($resource, (int) $record) : null,
            is_string($record) && preg_match(self::KEY_FORMAT, $record) === 1 => self::record($resource, $record),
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
     * @return array{kind: string, group?: int, type?: string, url?: string, resource?: string, record?: int|string}
     */
    public function toArray(): array
    {
        return match ($this->kind) {
            self::KIND_ENTRY => ['kind' => $this->kind, 'group' => (int) $this->group],
            self::KIND_LIST => ['kind' => $this->kind, 'type' => (string) $this->type],
            self::KIND_URL => ['kind' => $this->kind, 'url' => (string) $this->url],
            self::KIND_RECORD => ['kind' => $this->kind, 'resource' => (string) $this->resource, 'record' => $this->record ?? 0],
            default => ['kind' => $this->kind],
        };
    }

    /**
     * The shape the admin form binds: every key present, the empty ones blank.
     *
     * @return array{kind: string, group: int|null, type: string, url: string, resource: string, record: int|string|null}
     */
    public static function formValue(?self $link, string $kind = ''): array
    {
        return [
            'kind' => $link->kind ?? $kind,
            'group' => $link?->group,
            'type' => $link->type ?? '',
            'url' => $link->url ?? '',
            'resource' => $link->resource ?? '',
            'record' => $link?->record,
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
