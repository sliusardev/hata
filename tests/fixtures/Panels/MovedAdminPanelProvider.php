<?php

namespace Tests\Fixtures\Panels;

use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panel;

/**
 * A site's admin provider that moves the admin with `path()` instead of `HATA_PANEL_PATH`.
 */
class MovedAdminPanelProvider extends AdminPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)->path('backoffice');
    }
}
