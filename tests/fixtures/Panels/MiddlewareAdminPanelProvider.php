<?php

namespace Tests\Fixtures\Panels;

use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panel;

/**
 * A site's admin provider that adds route middleware after `auth` to every admin route.
 */
class MiddlewareAdminPanelProvider extends AdminPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)->authMiddleware([MarkPanelRequest::class.':admin']);
    }
}
