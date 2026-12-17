<?php

namespace Tests\Fixtures\Widgets;

use Hata\Support\RawJs;
use Hata\Widgets\ChartWidget;

/**
 * Test-only chart whose raw JS options throw when the browser reads them.
 */
class BrokenChartWidget extends ChartWidget
{
    protected ?string $heading = 'Broken-Chart';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return ['labels' => ['A'], 'datasets' => [['label' => 'Broken', 'data' => [1]]]];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make("(() => { throw new Error('broken-chart-options'); })()");
    }
}
