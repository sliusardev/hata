<?php

namespace Tests\Fixtures\Panels;

use Hata\Contracts\HataUser;
use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;
use Tests\Fixtures\Pages\ToolPage;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\NoteResource;

/**
 * A second panel at `/partners`: the notes only here, the makers here and in the admin, the tool page only here.
 * `$calls` counts its `panel()` calls; `$allows` is what `canAccess()` answers.
 */
class PartnerPanelProvider extends PanelProvider
{
    public static int $calls = 0;

    public static bool $allows = true;

    public function panel(Panel $panel): Panel
    {
        self::$calls++;

        return $panel
            ->id('partners')
            ->path('partners')
            ->resources([NoteResource::class, MakerResource::class])
            ->pages([ToolPage::class]);
    }

    public function canAccess(HataUser $user): bool
    {
        return self::$allows;
    }
}
