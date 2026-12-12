<?php

namespace Tests\Fixtures\Pages\Clusters;

use Hata\Pages\Page;

/**
 * A page of the fixture `ReportsCluster`, at `<admin>/reports/stock`.
 */
class StockReportPage extends Page
{
    public function title(): string
    {
        return 'Stock report';
    }

    public function cluster(): ?string
    {
        return ReportsCluster::class;
    }

    public function slug(): string
    {
        return 'stock';
    }

    public function navigationSort(): int
    {
        return 20;
    }
}
