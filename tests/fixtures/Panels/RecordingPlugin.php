<?php

namespace Tests\Fixtures\Panels;

use Hata\Pages\Page;
use Hata\Panels\Panel;
use Hata\Panels\Plugin;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Widgets\DashboardWidget;
use Hata\Widgets\Widget;

/**
 * A plugin that adds what it is given, and a menu item `<id>-link` when it boots; `$log` records each
 * `register` and `boot` as `<id>:<method>:<panel>`.
 */
final class RecordingPlugin implements Plugin
{
    /**
     * @var list<string>
     */
    public static array $log = [];

    /**
     * Whether `register()` makes the mistake of asking for the menu.
     */
    public static bool $usesMenuInRegister = false;

    /**
     * @param  list<class-string<\Hata\Resources\Resource>>  $resources
     * @param  list<class-string<Page>>  $pages
     * @param  list<DashboardWidget|class-string<Widget>>  $widgets
     */
    public function __construct(
        private readonly string $id = 'recording',
        private readonly array $resources = [],
        private readonly array $pages = [],
        private readonly array $widgets = [],
    ) {}

    public function getId(): string
    {
        return $this->id;
    }

    public function register(Panel $panel): void
    {
        self::$log[] = "{$this->id}:register:{$panel->getId()}";

        if (self::$usesMenuInRegister) {
            $panel->menu();
        }

        $panel->resources($this->resources)->pages($this->pages)->widgets($this->widgets);
    }

    public function boot(Panel $panel): void
    {
        self::$log[] = "{$this->id}:boot:{$panel->getId()}";

        $panel->menu()
            ->group($this->id, 'Recording', order: 50)
            ->add(new AdminMenuItem("{$this->id}-link", 'Recording link', 'link', $panel->routeName('dashboard'), null, $this->id));
    }
}
