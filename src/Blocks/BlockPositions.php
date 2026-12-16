<?php

namespace Hata\Blocks;

use Hata\Themes\Themes;

/**
 * The positions the admin offers and shows for blocks: those of the theme in use (`Themes::current()`, the preview
 * included), read from its manifest only (its code never runs in the admin), with their labels in the interface
 * language. A stored position the theme lacks is kept and shown as not in this theme (decision 85). No query; the
 * labels are read once per request. Bound `scoped`, so resolve it per call (`app()`).
 */
final class BlockPositions
{
    /**
     * @var array<string, string>|null
     */
    private ?array $labels = null;

    /**
     * The theme's positions, key => label; empty without a theme or when it declares none.
     *
     * @return array<string, string>
     */
    public function labels(): array
    {
        if ($this->labels === null) {
            $this->labels = [];

            foreach (app(Themes::class)->current()?->positionLabels() ?? [] as $key => $label) {
                // a numeric key ('2024') is an int array key
                $this->labels[(string) $key] = $label;
            }
        }

        return $this->labels;
    }

    /**
     * How many levels of a menu block the theme in use draws in the position (its manifest's `menuDepth`), or null
     * when it declares none, has no such position, or there is no position.
     */
    public function menuDepth(?string $key): ?int
    {
        return $key === null || $key === '' ? null : app(Themes::class)->current()?->menuDepthOf($key);
    }

    /**
     * How a stored position reads: the theme's label, the key marked as not in this theme, or "Not placed".
     */
    public function label(?string $key): string
    {
        if ($key === null || $key === '') {
            return __('hata::blocks.placement.not_placed');
        }

        return $this->labels()[$key] ?? $this->missing($key);
    }

    /**
     * A key the theme in use lacks, as an option or a cell shows it.
     */
    public function missing(string $key): string
    {
        return __('hata::blocks.placement.position_missing', ['key' => $key]);
    }
}
