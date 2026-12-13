<?php

namespace Tests\Fixtures\Panels;

use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;

/**
 * A panel whose id and path a test sets before `Panels` is built.
 */
class ConfiguredPanelProvider extends PanelProvider
{
    public static string $id = 'extra';

    public static string $path = 'extra';

    public function panel(Panel $panel): Panel
    {
        return $panel->id(self::$id)->path(self::$path);
    }
}
