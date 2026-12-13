<?php

namespace Hata\Support\Admin;

use Hata\Pages\Cluster;
use Hata\Panels\CurrentPanel;
use InvalidArgumentException;

/**
 * The width and alignment of an admin page's central area (its header, table or form and their cards; never the
 * sidebar or the top bar), drawn by `<x-hata::admin.content>`.
 *
 * Two settings, where the more specific one wins: `maxContentWidth()` (`'full'` or one of `SIZES`) and
 * `contentAlignment()` (`'left'` or `'center'`) of a resource, a content type or a page, else (for a page in a
 * cluster) the cluster's, else the current panel's (`Panel::maxContentWidth()`, `contentAlignment()`), else the config's
 * `hata.panel.max_content_width` and `hata.panel.content_alignment`, else the page's own width (a list is full, a
 * two-column form `7xl`, a one-column form `3xl`) aligned left. Together they give the page's starting state: `full`,
 * or the alignment at the bounded width. The header's toggle cycles left → center → full in the browser and keeps the
 * choice in `localStorage` per section; no request is made.
 */
final readonly class ContentWidth
{
    /**
     * The widths a site may choose, each with its Tailwind class written out in full so the build keeps it.
     *
     * @var array<string, string>
     */
    public const array SIZES = [
        '3xl' => 'max-w-3xl',
        '4xl' => 'max-w-4xl',
        '5xl' => 'max-w-5xl',
        '6xl' => 'max-w-6xl',
        '7xl' => 'max-w-7xl',
        'screen-2xl' => 'max-w-screen-2xl',
    ];

    /**
     * Widths only Hata's own pages start from (the user forms), never a site's value.
     *
     * @var array<string, string>
     */
    private const array OWN_SIZES = [
        '2xl' => 'max-w-2xl',
    ];

    public const array ALIGNMENTS = ['left', 'center'];

    /**
     * The states of the header's toggle, in the order it cycles through them.
     */
    public const array STATES = ['left', 'center', 'full'];

    /**
     * The width a page that is full by its own nature takes when it is aligned left or centered.
     */
    public const string BOUNDED = '7xl';

    /**
     * @param  string  $section  the key the browser remembers the choice under (`users`, `resources.equipment`)
     * @param  string  $size  the bounded width (a `SIZES` key, or `2xl` for Hata's own pages), aligned left or centred
     * @param  'left'|'center'|'full'  $state  the state the page starts in when the browser has none stored
     */
    private function __construct(
        public string $section,
        public string $size,
        public string $state,
    ) {}

    /**
     * Resolves a page's width: its own declaration (a resource's, a content type's or a page's), else its cluster's
     * (a page in a cluster), else the current panel's, else the config's, else `$natural`, the width the page has by
     * its nature (`full`, a `SIZES` key or `2xl`). Width and alignment fall back each on its own.
     *
     * @param  string  $owner  names the declaration in the error ("The resource [equipment]")
     *
     * @throws InvalidArgumentException when a declared or configured value is not allowed
     */
    public static function resolve(string $section, ?string $width, ?string $alignment, string $natural = 'full', string $owner = 'The page', ?Cluster $cluster = null): self
    {
        $clusterOwner = $cluster !== null ? "The cluster [{$cluster->key()}]" : '';
        $clusterWidth = $cluster?->maxContentWidth();
        $clusterAlignment = $cluster?->contentAlignment();
        $panel = app(CurrentPanel::class)->get();
        $panelOwner = $panel !== null ? "The panel [{$panel->getId()}]" : '';
        $panelWidth = $panel?->getMaxContentWidth();
        $panelAlignment = $panel?->getContentAlignment();

        $width = match (true) {
            $width !== null => self::checkedWidth($width, "{$owner} maxContentWidth()"),
            $clusterWidth !== null => self::checkedWidth($clusterWidth, "{$clusterOwner} maxContentWidth()"),
            $panelWidth !== null => self::checkedWidth($panelWidth, "{$panelOwner} maxContentWidth()"),
            default => self::panelWidth(),
        };
        $alignment = match (true) {
            $alignment !== null => self::checkedAlignment($alignment, "{$owner} contentAlignment()"),
            $clusterAlignment !== null => self::checkedAlignment($clusterAlignment, "{$clusterOwner} contentAlignment()"),
            $panelAlignment !== null => self::checkedAlignment($panelAlignment, "{$panelOwner} contentAlignment()"),
            default => self::panelAlignment(),
        };

        if (! isset(self::SIZES[$natural]) && ! isset(self::OWN_SIZES[$natural]) && $natural !== 'full') {
            throw new InvalidArgumentException("The natural width [{$natural}] is not one of Hata's widths.");
        }

        $width ??= $natural;
        $size = $width !== 'full' ? $width : ($natural !== 'full' ? $natural : self::BOUNDED);

        return new self($section, $size, $width === 'full' ? 'full' : $alignment);
    }

    /**
     * A page that follows the panel's settings alone: Hata's own pages (users, roles, settings, media, …).
     */
    public static function panel(string $section, string $natural = 'full'): self
    {
        return self::resolve($section, null, null, $natural);
    }

    /**
     * The classes of the central area: its bounded width (the toggle's `full` lifts it, `center` centres it; both in
     * `resources/css/app.css` on `html[data-hata-content]`).
     */
    public function classes(): string
    {
        return 'w-full '.(self::SIZES[$this->size] ?? self::OWN_SIZES[$this->size]);
    }

    /**
     * The key the browser stores the choice under.
     */
    public function storageKey(): string
    {
        return 'hata.content-width.'.$this->section;
    }

    private static function panelWidth(): ?string
    {
        $width = config('hata.panel.max_content_width');

        if ($width === null || $width === '') {
            return null;
        }

        return self::checkedWidth($width, 'The config value hata.panel.max_content_width');
    }

    /**
     * @return 'left'|'center'
     */
    private static function panelAlignment(): string
    {
        $alignment = config('hata.panel.content_alignment');

        if ($alignment === null || $alignment === '') {
            return 'left';
        }

        return self::checkedAlignment($alignment, 'The config value hata.panel.content_alignment');
    }

    private static function checkedWidth(mixed $width, string $where): string
    {
        if ($width === 'full' || (is_string($width) && isset(self::SIZES[$width]))) {
            return $width;
        }

        throw new InvalidArgumentException(sprintf(
            "%s is [%s]: use 'full' or one of %s.",
            $where,
            is_scalar($width) ? (string) $width : get_debug_type($width),
            implode(', ', array_map(fn (string $size): string => "'{$size}'", array_keys(self::SIZES))),
        ));
    }

    /**
     * @return 'left'|'center'
     */
    private static function checkedAlignment(mixed $alignment, string $where): string
    {
        if ($alignment === 'left' || $alignment === 'center') {
            return $alignment;
        }

        throw new InvalidArgumentException(sprintf(
            "%s is [%s]: use 'left' or 'center'.",
            $where,
            is_scalar($alignment) ? (string) $alignment : get_debug_type($alignment),
        ));
    }
}
