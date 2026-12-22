<?php

namespace Tests\Fixtures\Panels;

use App\Hata\Panels\PartnerPanelProvider;
use Hata\Panels\Panel;

/**
 * The partner panel with a dashboard of its own (`PartnerDashboard` in its `pages()`).
 */
class DashboardPartnerPanelProvider extends PartnerPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)->pages([PartnerDashboard::class]);
    }
}
