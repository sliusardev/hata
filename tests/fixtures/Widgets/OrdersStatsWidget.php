<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\StatsOverviewWidget;
use Hata\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\HtmlString;

/**
 * Test-only stats widget: one stat of each kind a site writes.
 */
class OrdersStatsWidget extends StatsOverviewWidget
{
    /**
     * @var list<Stat>|null
     */
    public static ?array $stats = null;

    protected function getStats(): array
    {
        return self::$stats ?? [
            Stat::make('Orders-Label', 1280)
                ->description('12% up')
                ->descriptionIcon('arrow-trending-up', 'before')
                ->color('success')
                ->icon('shopping-cart')
                ->chart([3, 5, 4, 8])
                ->url('https://example.com/orders', shouldOpenInNewTab: true),
            Stat::make('Refunds-Label', new HtmlString('<b>Refunds-Html</b>'))
                ->description('Refunds-Description')
                ->descriptionColor('danger')
                ->extraAttributes(['data-test' => 'refunds-stat']),
            Stat::make('Visitors-Label', '3.4k'),
        ];
    }
}
