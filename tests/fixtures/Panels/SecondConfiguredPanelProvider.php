<?php

namespace Tests\Fixtures\Panels;

use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;

/**
 * A second panel whose id and path a test sets, to meet `ConfiguredPanelProvider`'s.
 */
class SecondConfiguredPanelProvider extends PanelProvider
{
    public static string $id = 'more';

    public static string $path = 'more';

    public function panel(Panel $panel): Panel
    {
        return $panel->id(self::$id)->path(self::$path);
    }
}
