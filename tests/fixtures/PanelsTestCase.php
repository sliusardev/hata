<?php

namespace Tests\Fixtures;

use App\Hata\Panels\PartnerPanelProvider;
use Hata\Panels\AdminPanelProvider;
use Illuminate\Foundation\Application;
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

        $app['config']->set('hata.panels', [AdminPanelProvider::class, PartnerPanelProvider::class]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        PartnerPanelProvider::$allows = true;
    }
}
