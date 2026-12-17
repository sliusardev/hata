<?php

namespace Hata\Widgets;

use Hata\Tables\ContentGrid;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;
use Livewire\Component;

/**
 * A grid of widgets, drawn by one partial wherever widgets appear (the dashboard): CSS grid whose columns
 * (`--hata-cols-md: 2`) and whose cells' spans (`--hata-span-xl: 2`) are custom properties set inline, read by
 * the rules in `resources/css/app.css` for `sm` to `2xl`, so any number from 1 to 12 works without a class list.
 * Below the grid's first breakpoint every widget takes the whole row.
 *
 * `$columns` is a number (from `lg`, as Filament's) or columns per breakpoint (`['md' => 2, 'xl' => 3]`). A cell's
 * span is its entry's `columnSpan` (1 to 12, `'full'`, or per breakpoint), capped by the columns; null takes one.
 * `$props` are given to every widget (`pageFilters`, `record`, `tableFilters`). A widget whose class says no in
 * `canView()` is left out (its own requests would be refused), a lazy one (`Widget::isLazy()`) loads right after the
 * page in the grid's one bundled request (`cell()`). No query.
 */
final readonly class WidgetGrid
{
    /**
     * The span that stands for the whole row: no grid has more columns.
     */
    private const int FULL = 12;

    /**
     * The widgets' reactive props (`Widget::$pageFilters`, `Widget::$tableFilters`) with their empty values.
     */
    private const array REACTIVE_PROPS = ['pageFilters' => [], 'tableFilters' => []];

    /**
     * @var array<string, int>
     */
    public array $breakpoints;

    /**
     * What every widget mounts with: the reactive props, empty unless given, and the rest given.
     *
     * @var array<string, mixed>
     */
    public array $props;

    /**
     * The widgets the grid draws: those given, less those whose class hides them (`canView()`).
     *
     * @var list<DashboardWidget>
     */
    public array $widgets;

    /**
     * Each drawn widget's cell (`cell()`), by key.
     *
     * @var array<string, array{component: string, params: array<string, mixed>, key: string}>
     */
    private array $cells;

    /**
     * @param  int|array<string, int>  $columns
     * @param  list<DashboardWidget>  $widgets
     * @param  array<string, mixed>  $props
     *
     * @throws InvalidArgumentException when the columns or a widget's span is not allowed
     */
    public function __construct(
        public int|array $columns,
        array $widgets,
        array $props = [],
    ) {
        $this->breakpoints = self::checkedColumns($columns);
        // every reactive prop is handed down: Livewire sets one its parent leaves out to null on the parent's next render
        $props = [...self::REACTIVE_PROPS, ...$props];
        $this->props = $props;
        $drawn = [];
        $cells = [];
        // a lazy widget is keyed by the state it is told: see `cell()`
        $stateKey = substr(md5((string) json_encode([$props['pageFilters'], $props['tableFilters']])), 0, 12);

        foreach ($widgets as $widget) {
            $problem = self::spanProblem($widget->columnSpan);

            if ($problem !== null) {
                throw new InvalidArgumentException("The widget [{$widget->key}] {$problem}");
            }

            $class = self::classOf($widget->component);
            $isWidget = $class !== null && is_subclass_of($class, Widget::class);

            // asked once per request, whoever asked first (the dashboard's list, `WidgetVisibility`)
            if ($isWidget && ! app(WidgetVisibility::class)->canView($class)) {
                continue;
            }

            $lazy = ! $isWidget || $class::isLazy();
            // a widget that ignores the filters is told none, so a filter change neither re-renders nor re-mounts it
            $reacts = ! $isWidget || $class::reactsToFilters();
            $params = $reacts ? $props : [...$props, ...self::REACTIVE_PROPS];
            $drawn[] = $widget;
            $cells[$widget->key] = [
                'component' => $widget->component,
                'params' => $lazy ? [...$params, 'lazy.bundle' => 'on-load'] : $params,
                'key' => 'widget-'.$widget->key.($lazy && $reacts ? '-'.$stateKey : ''),
            ];
        }

        $this->widgets = $drawn;
        $this->cells = $cells;
    }

    /**
     * The grid partial.
     */
    public function render(): Htmlable
    {
        return view('hata::partials.admin.widgets.grid', ['grid' => $this]);
    }

    /**
     * The grid's inline custom properties: its columns per breakpoint.
     */
    public function style(): string
    {
        $style = '';

        foreach ($this->breakpoints as $breakpoint => $count) {
            $style .= "--hata-cols-{$breakpoint}:{$count};";
        }

        return $style;
    }

    /**
     * A cell's inline custom properties: the widget's span per breakpoint (`--hata-span` from the first breakpoint on
     * for a single span), `'full'` as the most columns a grid has; empty for one column.
     */
    public function cellStyle(DashboardWidget $widget): string
    {
        $span = $widget->columnSpan ?? 1;

        if (! is_array($span)) {
            return $span === 1 ? '' : '--hata-span:'.self::spanNumber($span).';';
        }

        $style = '';

        foreach (ContentGrid::BREAKPOINTS as $breakpoint) {
            if (isset($span[$breakpoint])) {
                $style .= "--hata-span-{$breakpoint}:".self::spanNumber($span[$breakpoint]).';';
            }
        }

        return $style;
    }

    /**
     * What the grid draws for a widget: its component, the parameters it mounts with (the grid's props) and its key.
     *
     * A lazy widget loads right after the page, all of the grid's in one bundled request (Livewire's `lazy.bundle`
     * on load), and its key carries a hash of the state it is told (`pageFilters`, `tableFilters`): a placeholder
     * keeps the parameters it was drawn with until it loads, and Livewire hands no reactive change to a component
     * that has not loaded, so a changed filter draws every lazy widget anew, with the new state, whether it had loaded
     * or not (its placeholder, then the one bundled load), and it loses its own state (a chart's `$filter`, a table's
     * sort and page). A widget rendered with the page (`$isLazy` false) keeps its key and takes the change through its
     * reactive props. A widget that ignores the filters (`$reactsToFilters` false) is told none (empty `pageFilters`
     * and `tableFilters`) and keeps its key: a filter change does not touch it.
     *
     * @return array{component: string, params: array<string, mixed>, key: string}
     */
    public function cell(DashboardWidget $widget): array
    {
        return $this->cells[$widget->key];
    }

    /**
     * What is wrong with a span, as the end of a sentence that starts with the widget's name, or null.
     */
    public static function spanProblem(mixed $span): ?string
    {
        if ($span === null || self::validSpan($span)) {
            return null;
        }

        if (is_array($span) && $span !== []) {
            foreach ($span as $breakpoint => $value) {
                if (! in_array($breakpoint, ContentGrid::BREAKPOINTS, true)) {
                    return "has the column span breakpoint [{$breakpoint}]: use sm, md, lg, xl or 2xl.";
                }

                if (! self::validSpan($value)) {
                    return 'has the column span ['.self::describe($value)."] at {$breakpoint}: use 1 to 12 or 'full'.";
                }
            }

            return null;
        }

        return 'has the column span ['.self::describe($span)."]: use 1 to 12, 'full', or a span per breakpoint (['md' => 2, 'xl' => 1]).";
    }

    /**
     * @param  int|array<array-key, mixed>  $columns
     * @return array<string, int>
     *
     * @throws InvalidArgumentException
     */
    private static function checkedColumns(int|array $columns): array
    {
        if (is_int($columns)) {
            $columns = ['lg' => $columns];
        }

        if ($columns === []) {
            throw new InvalidArgumentException("A widget grid's columns are empty: use 1 to 12, or columns per breakpoint (['md' => 2, 'xl' => 3]).");
        }

        foreach ($columns as $breakpoint => $count) {
            if (! in_array($breakpoint, ContentGrid::BREAKPOINTS, true)) {
                throw new InvalidArgumentException("A widget grid has the breakpoint [{$breakpoint}]: use sm, md, lg, xl or 2xl.");
            }

            if (! is_int($count) || $count < 1 || $count > 12) {
                throw new InvalidArgumentException('A widget grid has ['.self::describe($count)."] columns at {$breakpoint}: use 1 to 12.");
            }
        }

        $ordered = [];

        foreach (ContentGrid::BREAKPOINTS as $breakpoint) {
            if (isset($columns[$breakpoint])) {
                $ordered[$breakpoint] = $columns[$breakpoint];
            }
        }

        return $ordered;
    }

    private static function validSpan(mixed $span): bool
    {
        return $span === 'full' || (is_int($span) && $span >= 1 && $span <= 12);
    }

    private static function spanNumber(int|string $span): int
    {
        return $span === 'full' ? self::FULL : (int) $span;
    }

    private static function describe(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : get_debug_type($value);
    }

    /**
     * The class of a Livewire component name or class (Livewire's own resolution, cached for the process), or null
     * when Livewire cannot resolve it (the registry reports that).
     *
     * @return class-string<Component>|null
     */
    private static function classOf(string $component): ?string
    {
        if (class_exists($component)) {
            /** @var class-string<Component> */
            return $component;
        }

        try {
            /** @var class-string<Component> */
            return app('livewire.factory')->resolveComponentClass($component);
        } catch (\Throwable) {
            return null;
        }
    }
}
