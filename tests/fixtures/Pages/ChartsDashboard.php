<?php

namespace Tests\Fixtures\Pages;

use Hata\Pages\Dashboard;
use Tests\Fixtures\Widgets\SalesChartWidget;

/**
 * A dashboard for the browser suite with a line chart and its filter.
 */
class ChartsDashboard extends Dashboard
{
    public function key(): string
    {
        return 'charts-board';
    }

    public function getWidgets(): array
    {
        return [SalesChartWidget::class];
    }
}
