<?php

namespace Tests\Fixtures\Pages;

use Hata\Pages\Dashboard;
use Tests\Fixtures\Widgets\BrokenChartWidget;

/**
 * A dashboard for the browser suite with a chart whose raw JS throws.
 */
class BrokenChartDashboard extends Dashboard
{
    public function key(): string
    {
        return 'broken-chart-board';
    }

    public function getWidgets(): array
    {
        return [BrokenChartWidget::class];
    }
}
