<?php

namespace Hata\Widgets;

use Hata\Support\RawJs;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;

/**
 * A widget of a Chart.js chart (Filament's names): `getType()`, `getData()` (Chart.js `labels` and `datasets`),
 * `getOptions()` (an array, or `RawJs` for options with functions), `getFilters()` with the chosen one in `$filter`
 * (a select at the end of the card's heading), `$maxHeight` and `$color` (the colour of the datasets that set none,
 * one of `WidgetColor::NAMES`; null: the panel's accent, then a fixed palette).
 *
 * The chart is drawn by the Alpine component `hataChart` (resources/js/chart-widget.js), which loads Chart.js (a chunk
 * of its own, resources/js/chart.js) when the first chart of the page starts, so a page without a chart never loads it.
 * The canvas is kept by Livewire (`wire:ignore`); the config travels in an attribute, and after a Livewire update (a
 * filter, a poll, the dashboard's filters) the chart takes the new one in place.
 */
abstract class ChartWidget extends Widget
{
    public const array TYPES = ['line', 'bar', 'pie', 'doughnut', 'polarArea', 'radar', 'scatter', 'bubble'];

    /**
     * The chosen filter, a key of `getFilters()`; null (or one not offered) is the first of them.
     */
    public ?string $filter = null;

    /**
     * The canvas's CSS `max-height` (`'300px'`); null for none.
     */
    protected ?string $maxHeight = null;

    /**
     * The colour of the datasets that set none; null for the series palette, the panel's accent first.
     */
    protected ?string $color = null;

    /**
     * The filters of this render: `getFilters()` called once, however often they are read.
     *
     * @var array<string, string>|null
     */
    private ?array $cachedFilters = null;

    private bool $filtersCached = false;

    /**
     * One of `TYPES`.
     */
    abstract protected function getType(): string;

    /**
     * Chart.js data: `labels` and `datasets`.
     *
     * @return array<string, mixed>
     */
    abstract protected function getData(): array;

    /**
     * Chart.js options, merged over Hata's (colours, font, motion); `RawJs` for options with functions.
     *
     * @return array<string, mixed>|RawJs|null
     */
    protected function getOptions(): array|RawJs|null
    {
        return null;
    }

    /**
     * The filters of the chart, value => label; null for none.
     *
     * @return array<string, string>|null
     */
    protected function getFilters(): ?array
    {
        return null;
    }

    /**
     * @return array<string, string>|null
     */
    protected function getCachedFilters(): ?array
    {
        if (! $this->filtersCached) {
            $this->cachedFilters = $this->getFilters();
            $this->filtersCached = true;
        }

        return $this->cachedFilters;
    }

    protected function body(): View
    {
        $type = $this->getType();

        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("The chart type [{$type}] of [".static::class.'] is not known: use one of '.implode(', ', self::TYPES).'.');
        }

        $this->filtersCached = false;
        $filters = $this->getCachedFilters();

        if ($filters !== null && $filters !== [] && ($this->filter === null || ! array_key_exists($this->filter, $filters))) {
            $this->filter = (string) array_key_first($filters);
        }

        $config = [
            'type' => $type,
            'data' => $this->getData(),
            'options' => $this->getOptions(),
            'color' => WidgetColor::check($this->color),
        ];

        return view('hata::partials.admin.widgets.chart', [
            'config' => RawJs::encode($config),
            'js' => RawJs::isIn($config),
            'maxHeight' => $this->maxHeight,
        ]);
    }

    protected function headerControls(): ?View
    {
        $filters = $this->getCachedFilters();

        return $filters === null || $filters === [] ? null : view('hata::partials.admin.widgets.chart-filter', ['filters' => $filters]);
    }
}
