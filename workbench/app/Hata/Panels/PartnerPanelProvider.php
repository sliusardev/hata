<?php

namespace App\Hata\Panels;

use App\Hata\Pages\StatsPage;
use App\Hata\Resources\OrderResource;
use Hata\Contracts\HataUser;
use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;
use Tests\Fixtures\Resources\MachineResource;

/**
 * The workbench host's second panel at `/partners` (the `Panels` suite lists it): the orders only here, the machines
 * here and in the admin, the stats page only here. Open to the users whose e-mail ends with `@partner.test` while
 * `$allows` holds (a test turns it off); `$calls` counts its `panel()` calls.
 */
class PartnerPanelProvider extends PanelProvider
{
    public static bool $allows = true;

    /**
     * How many times `panel()` ran.
     */
    public static int $calls = 0;

    public function panel(Panel $panel): Panel
    {
        self::$calls++;

        return $panel
            ->id('partners')
            ->path('partners')
            ->resources([OrderResource::class, MachineResource::class])
            ->pages([StatsPage::class]);
    }

    public function canAccess(HataUser $user): bool
    {
        return self::$allows && str_ends_with((string) $user->getAttribute('email'), '@partner.test');
    }
}
