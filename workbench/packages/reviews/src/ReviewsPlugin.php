<?php

namespace Acme\Reviews;

use Acme\Reviews\Pages\ReviewsReportPage;
use Acme\Reviews\Pages\ReviewsSettingsPage;
use Acme\Reviews\Resources\ReviewResource;
use Acme\Reviews\Widgets\ReviewsCountWidget;
use Hata\Panels\Panel;
use Hata\Panels\Plugin;

/**
 * What the package shows in a panel: `->plugins([ReviewsPlugin::make()])`.
 */
final class ReviewsPlugin implements Plugin
{
    private bool $widgets = true;

    public static function make(): static
    {
        return app(self::class);
    }

    public function withoutWidgets(): static
    {
        $this->widgets = false;

        return $this;
    }

    public function getId(): string
    {
        return 'reviews';
    }

    public function register(Panel $panel): void
    {
        $panel->resources([ReviewResource::class])
            ->pages([ReviewsReportPage::class, ReviewsSettingsPage::class])
            ->widgets($this->widgets ? [ReviewsCountWidget::class] : []);
    }

    public function boot(Panel $panel): void
    {
        $panel->menu()->group('reviews', 'acme-reviews::panel.menu', order: 20);
    }
}
