<?php

namespace Tests\Fixtures\Widgets;

use Hata\Support\RawJs;
use Hata\Widgets\ChartWidget;

/**
 * Test-only line chart with a filter: a rising line this week, a falling one this year, and a tick formatter in raw JS.
 */
class SalesChartWidget extends ChartWidget
{
    public static int $filterCalls = 0;

    protected ?string $heading = 'Sales-Title';

    protected ?string $maxHeight = '260px';

    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getFilters(): ?array
    {
        self::$filterCalls++;

        return ['week' => 'This week', 'year' => 'This year'];
    }

    protected function getData(): array
    {
        $points = $this->filter === 'year' ? [90, 70, 50, 30, 10] : [10, 30, 50, 70, 90];

        return [
            'labels' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
            'datasets' => [['label' => 'Sales-'.$this->filter, 'data' => $points]],
        ];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                scales: {
                    y: { ticks: { callback: (value) => value + ' UAH' } },
                },
            }
            JS);
    }
}
