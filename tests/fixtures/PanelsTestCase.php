<?php

namespace Tests\Fixtures;

use App\Hata\Panels\PartnerPanelProvider;
use App\Hata\Resources\OrderResource;
use Hata\Panels\AdminPanelProvider;
use Illuminate\Foundation\Application;
use Tests\Fixtures\Widgets\HelloWidget;
use Tests\TestCase;

/**
 * An application whose config lists a second panel (`partners`) before Hata's routes load, as a site's
 * `config/hata.php` → `panels` does.
 */
abstract class PanelsTestCase extends TestCase
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // unless a test boots with panels of its own (`withBootConfig()`)
        $app['config']->set('hata.panels', self::$bootConfig['hata.panels'] ?? [AdminPanelProvider::class, PartnerPanelProvider::class]);

        // the component of the partner dashboard's widget
        $app->booted(fn () => HelloWidget::register());
    }

    protected function setUp(): void
    {
        parent::setUp();

        PartnerPanelProvider::$allows = true;
        PartnerPanelProvider::$boots = 0;
        OrderResource::$group = 'data';
    }
}
