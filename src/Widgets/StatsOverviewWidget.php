<?php

namespace Hata\Widgets;

use Hata\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Contracts\View\View;

/**
 * A widget of stats (Filament's): a tile per `Stat`, each a label, a value, a line under it and a sparkline. No card
 * heading by default. The sparklines are drawn by the server as SVG (Filament draws them with Chart.js), so a page of
 * stats never loads the chart script. `getStats()` is where the widget's queries go: keep them constant, never one per
 * stat where one grouped query does.
 */
abstract class StatsOverviewWidget extends Widget
{
    /**
     * The stats, in order.
     *
     * @return list<Stat>
     */
    abstract protected function getStats(): array;

    /**
     * The stats of this render: `getStats()` called once, however often they are read.
     *
     * @var list<Stat>|null
     */
    private ?array $cachedStats = null;

    /**
     * @return list<Stat>
     */
    protected function getCachedStats(): array
    {
        return $this->cachedStats ??= $this->getStats();
    }

    /**
     * The tiles per row on a wide card: as many as the stats up to three, four for four, three for more.
     */
    protected function getColumns(): int
    {
        $count = count($this->getCachedStats());

        return match (true) {
            $count === 4 => 4,
            default => max(1, min($count, 3)),
        };
    }

    protected function body(): View
    {
        $this->cachedStats = null;
        $stats = $this->getCachedStats();
        $columns = max(1, min($this->getColumns(), 6));

        return view('hata::partials.admin.widgets.stats-overview', [
            'stats' => $stats,
            'columns' => $columns,
            // written out in full so Tailwind finds them; the tiles follow the card's width, not the window's
            'gridClasses' => match ($columns) {
                1 => 'grid-cols-1',
                2 => 'grid-cols-1 @md:grid-cols-2',
                3 => 'grid-cols-1 @md:grid-cols-2 @3xl:grid-cols-3',
                4 => 'grid-cols-1 @md:grid-cols-2 @4xl:grid-cols-4',
                5 => 'grid-cols-1 @md:grid-cols-2 @3xl:grid-cols-3 @5xl:grid-cols-5',
                default => 'grid-cols-1 @md:grid-cols-2 @3xl:grid-cols-3 @6xl:grid-cols-6',
            },
        ]);
    }
}
