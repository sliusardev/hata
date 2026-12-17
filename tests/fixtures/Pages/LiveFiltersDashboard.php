<?php

namespace Tests\Fixtures\Pages;

use Hata\Forms\Components\Select;
use Hata\Pages\Dashboard;
use Tests\Fixtures\Widgets\FiltersWidget;
use Tests\Fixtures\Widgets\LazyFiltersWidget;

/**
 * A second dashboard for the browser suite: a period filter, a lazy widget and one rendered with the page, each printing it.
 */
class LiveFiltersDashboard extends Dashboard
{
    /**
     * Widgets a test adds after the two (a notice).
     *
     * @var list<class-string>
     */
    public static array $more = [];

    /**
     * The widgets in place of the two, when a test gives them.
     *
     * @var list<class-string>|null
     */
    public static ?array $only = null;

    public function key(): string
    {
        return 'live-board';
    }

    public function filtersForm(): array
    {
        return [
            Select::make('period')->options(['7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days'])->default('7d')->required(),
        ];
    }

    public function getWidgets(): array
    {
        return self::$only ?? [LazyFiltersWidget::class, FiltersWidget::class, ...self::$more];
    }
}
