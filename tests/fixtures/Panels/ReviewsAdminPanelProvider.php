<?php

namespace Tests\Fixtures\Panels;

use Acme\Reviews\ReviewsPlugin;
use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panel;

/**
 * The admin of a site that switched the test package on, in the one line a site writes.
 */
class ReviewsAdminPanelProvider extends AdminPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)->plugins([ReviewsPlugin::make()]);
    }
}
