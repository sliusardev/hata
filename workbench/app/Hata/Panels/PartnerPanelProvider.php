<?php

namespace App\Hata\Panels;

use App\Hata\Pages\StatsPage;
use App\Hata\Resources\OrderResource;
use Hata\Contracts\HataUser;
use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;
use Hata\Widgets\DashboardWidget;
use Tests\Fixtures\Resources\MachineResource;

/**
 * The workbench host's second panel at `/partners` (the `Panels` suite lists it): the orders only here, the machines
 * here and in the admin, the stats page only here. Open to the users whose e-mail ends with `@partner.test` while
 * `$allows` holds (a test turns it off); `$calls` and `$boots` count its `panel()` and `boot()` calls; its dashboard has the widget `partner-hello`.
 */
class PartnerPanelProvider extends PanelProvider
{
    public static bool $allows = true;

    /**
     * How many times `panel()` ran.
     */
    public static int $calls = 0;

    /**
     * How many times `boot()` ran.
     */
    public static int $boots = 0;

    public function panel(Panel $panel): Panel
    {
        self::$calls++;

        return $panel
            ->id('partners')
            ->path('partners')
            ->brandName('Partners')
            ->resources([OrderResource::class, MachineResource::class])
            ->pages([StatsPage::class])
            ->widgets([new DashboardWidget('partner-hello', 'test-hello-widget')]);
    }

    public function boot(Panel $panel): void
    {
        self::$boots++;
    }

    public function canAccess(HataUser $user): bool
    {
        return self::$allows && str_ends_with((string) $user->getAttribute('email'), '@partner.test');
    }
}
