<?php

namespace Tests\Fixtures\Pages;

use Hata\Forms\Components\Select;
use Hata\Pages\Dashboard;
use Tests\Fixtures\Widgets\FiltersWidget;
use Tests\Fixtures\Widgets\HelloWidget;

/**
 * A site's dashboard that replaces Hata's (it keeps the key `dashboard`): a period filter, the widget that prints
 * the filters it is told, and a lazy one.
 */
class SiteDashboard extends Dashboard
{
    public function filtersForm(): array
    {
        return [
            Select::make('period')->options(['7d' => 'Last 7 days', '30d' => 'Last 30 days'])->default('7d')->required(),
        ];
    }

    public function getWidgets(): array
    {
        return [FiltersWidget::class, HelloWidget::class];
    }

    public function getColumns(): int|array
    {
        return ['md' => 2];
    }
}
