<?php

namespace Hata\Widgets\Concerns;

use Hata\Widgets\HasPageWidgets;
use Hata\Widgets\WidgetGrid;
use Illuminate\Contracts\Support\Htmlable;

/**
 * What a screen needs to be `HasPageWidgets`: its `widgetGrids()` are asked once per render (only when its view
 * reaches the shared header or central area), and each grid is drawn once, by the first of them to ask.
 *
 * @phpstan-require-implements HasPageWidgets
 */
trait DrawsPageWidgets
{
    /**
     * This render's grids, once asked; never in the component's state.
     *
     * @var array{0: WidgetGrid|null, 1: WidgetGrid|null}|null
     */
    private ?array $pageWidgetGrids = null;

    /**
     * Which of this render's grids are drawn already: 0 the header's, 1 the footer's.
     *
     * @var array<int, true>
     */
    private array $drawnWidgetGrids = [];

    /**
     * The grids of the screen's header and footer widgets the signed-in user sees, each null when it draws none.
     *
     * @return array{0: WidgetGrid|null, 1: WidgetGrid|null}
     */
    abstract protected function widgetGrids(): array;

    /**
     * A new render asks its grids anew (Livewire's trait hook).
     */
    public function renderingDrawsPageWidgets(): void
    {
        $this->pageWidgetGrids = null;
        $this->drawnWidgetGrids = [];
    }

    public function drawHeaderWidgets(): ?Htmlable
    {
        return $this->drawWidgetGrid(0);
    }

    public function drawFooterWidgets(): ?Htmlable
    {
        return $this->drawWidgetGrid(1);
    }

    private function drawWidgetGrid(int $position): ?Htmlable
    {
        if (isset($this->drawnWidgetGrids[$position])) {
            return null;
        }

        $this->drawnWidgetGrids[$position] = true;
        $this->pageWidgetGrids ??= $this->widgetGrids();

        return $this->pageWidgetGrids[$position]?->render();
    }
}
