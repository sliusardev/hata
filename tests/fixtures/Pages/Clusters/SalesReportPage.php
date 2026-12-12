<?php

namespace Tests\Fixtures\Pages\Clusters;

use Hata\Pages\Page;

/**
 * A page of the fixture `ReportsCluster`, at `<admin>/reports/sales`.
 */
class SalesReportPage extends Page
{
    public function title(): string
    {
        return 'Sales report';
    }

    public function cluster(): ?string
    {
        return ReportsCluster::class;
    }

    public function slug(): string
    {
        return 'sales';
    }

    public function navigationSort(): int
    {
        return 10;
    }
}
