<?php

namespace Tests\Fixtures\Pages;

use Hata\Pages\Dashboard;
use Tests\Fixtures\Widgets\HelloWidget;

/**
 * A second dashboard: a key of its own, so a Hata page at `<admin>/sales` with the permission `sales.view`.
 */
class SalesDashboard extends Dashboard
{
    public function key(): string
    {
        return 'sales';
    }

    public function getWidgets(): array
    {
        return [HelloWidget::class];
    }
}
