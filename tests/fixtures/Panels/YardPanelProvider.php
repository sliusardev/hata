<?php

namespace Tests\Fixtures\Panels;

use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;
use Tests\Fixtures\Pages\Clusters\SalesReportPage;
use Tests\Fixtures\Resources\FleetResource;

/**
 * A panel at `/yard` whose reports cluster holds the fleet (a resource in the cluster) and the sales report, where the
 * admin's holds the fleet and the stock report.
 */
class YardPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->id('yard')->path('yard')->resources([FleetResource::class])->pages([SalesReportPage::class]);
    }
}
