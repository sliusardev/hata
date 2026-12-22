<?php

namespace Tests\Fixtures\Panels;

use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panel;
use Hata\Widgets\DashboardWidget;
use Tests\Fixtures\Pages\ToolPage;
use Tests\Fixtures\Resources\NoteResource;

/**
 * The admin with one plugin: the notes, the tool page and the widget `plugin-hello` come from it alone. With
 * `$removesLink` its `boot()` takes the plugin's link off the menu.
 */
class PluggedAdminPanelProvider extends AdminPanelProvider
{
    public static bool $removesLink = false;

    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)->plugins([
            new RecordingPlugin(resources: [NoteResource::class], pages: [ToolPage::class], widgets: [new DashboardWidget('plugin-hello', 'test-hello-widget')]),
        ]);
    }

    public function boot(Panel $panel): void
    {
        RecordingPlugin::$log[] = "provider:boot:{$panel->getId()}";

        if (self::$removesLink) {
            $panel->menu()->remove('recording-link');
        }
    }
}
