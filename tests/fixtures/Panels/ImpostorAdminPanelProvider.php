<?php

namespace Tests\Fixtures\Panels;

use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;

/**
 * Claims the id `admin` without being an `AdminPanelProvider`.
 */
class ImpostorAdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->id('admin')->path('control');
    }
}
