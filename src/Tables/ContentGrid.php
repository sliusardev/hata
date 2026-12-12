<?php

namespace Hata\Tables;

use Hata\Pages\Page;
use Hata\Resources\Resource;
use InvalidArgumentException;

/**
 * The card grid of a table (`contentGrid()` on a page or a resource), resolved and checked: columns per breakpoint
 * (Filament's form, `['md' => 2, 'xl' => 3]`, one column below the first breakpoint), or Hata's `'cards'`, cards of a
 * fixed width as many as fit (`cardWidth()`, else `hata.panel.card_width`). The breakpoint classes are compiled into
 * Hata's `dist/` (`resources/css/app.css`), the fixed width is an inline `grid-template-columns`.
 */
final readonly class ContentGrid
{
    public const array BREAKPOINTS = ['sm', 'md', 'lg', 'xl', '2xl'];

    public const string WIDTH_PATTERN = '/\A\d+(\.\d+)?(rem|px|em|ch)\z/';

    /**
     * @param  array<string, int>  $columns  columns per breakpoint, in the breakpoints' order
     * @param  string|null  $cardWidth  the width of `'cards'`; null for the breakpoint form
     */
    private function __construct(
        public array $columns,
        public ?string $cardWidth,
    ) {}

    /**
     * The grid of a page or a resource, or null when it draws a table.
     *
     * @throws InvalidArgumentException when its `contentGrid()`, its `cardWidth()` or `hata.panel.card_width` is not allowed
     */
    public static function for(Page|Resource $owner): ?self
    {
        $grid = $owner->contentGrid();

        if ($grid === null) {
            return null;
        }

        $name = ($owner instanceof Page ? 'The page' : 'The resource')." [{$owner->key()}]";

        return self::resolve($grid, $owner->cardWidth(), config('hata.panel.card_width'), $name);
    }

    /**
     * @param  array<array-key, mixed>|string  $grid  `contentGrid()`'s value
     * @param  string|null  $cardWidth  `cardWidth()`'s value
     * @param  mixed  $panelWidth  `hata.panel.card_width`
     * @param  string  $owner  names the declaration in the error ("The page [reports]")
     *
     * @throws InvalidArgumentException
     */
    public static function resolve(array|string $grid, ?string $cardWidth, mixed $panelWidth, string $owner): self
    {
        if (is_string($grid)) {
            if ($grid !== 'cards') {
                throw new InvalidArgumentException("{$owner} contentGrid() is [{$grid}]: use 'cards' or columns per breakpoint (['md' => 2, 'xl' => 3]).");
            }

            $width = $cardWidth !== null
                ? self::checkedWidth($cardWidth, "{$owner} cardWidth()")
                : self::checkedWidth($panelWidth, 'The config value hata.panel.card_width');

            return new self([], $width);
        }

        if ($grid === []) {
            throw new InvalidArgumentException("{$owner} contentGrid() is empty: use 'cards' or columns per breakpoint (['md' => 2, 'xl' => 3]).");
        }

        $columns = [];

        foreach ($grid as $breakpoint => $count) {
            if (! in_array($breakpoint, self::BREAKPOINTS, true)) {
                throw new InvalidArgumentException("{$owner} contentGrid() has the breakpoint [{$breakpoint}]: use sm, md, lg, xl or 2xl.");
            }

            if (! is_int($count) || $count < 1 || $count > 12) {
                $given = is_scalar($count) ? (string) $count : get_debug_type($count);

                throw new InvalidArgumentException("{$owner} contentGrid() has [{$given}] columns at {$breakpoint}: use 1 to 12.");
            }
        }

        foreach (self::BREAKPOINTS as $breakpoint) {
            if (isset($grid[$breakpoint])) {
                $columns[$breakpoint] = $grid[$breakpoint];
            }
        }

        return new self($columns, null);
    }

    /**
     * The grid's classes: `grid gap-5`, and for the breakpoint form one column below the first breakpoint and the
     * given count from each.
     */
    public function classes(): string
    {
        $classes = ['grid', 'gap-5'];

        if ($this->cardWidth === null) {
            $classes[] = 'grid-cols-1';

            foreach ($this->columns as $breakpoint => $count) {
                $classes[] = "{$breakpoint}:grid-cols-{$count}";
            }
        }

        return implode(' ', $classes);
    }

    /**
     * The inline style of `'cards'`: as many cards of the width as fit, one narrower card on a narrower screen.
     */
    public function style(): ?string
    {
        return $this->cardWidth === null
            ? null
            : "grid-template-columns: repeat(auto-fill, minmax(min(100%, {$this->cardWidth}), {$this->cardWidth}))";
    }

    private static function checkedWidth(mixed $width, string $where): string
    {
        if (is_string($width) && preg_match(self::WIDTH_PATTERN, $width) === 1) {
            return $width;
        }

        throw new InvalidArgumentException(sprintf(
            "%s is [%s]: use a number with rem, px, em or ch ('22rem').",
            $where,
            is_scalar($width) ? (string) $width : get_debug_type($width),
        ));
    }
}
