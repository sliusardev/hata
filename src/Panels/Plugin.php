<?php

namespace Hata\Panels;

/**
 * What a package shows in a panel (Filament's `Plugin`), switched on by one line of the site's panel provider:
 * `->plugins([ShopPlugin::make()])`. Only the panel's side of the package: its config, migrations, translations,
 * public routes, permissions and setting keys belong to its own service provider, because the whole site has them.
 * One object per panel, so each panel may give the plugin its own settings.
 */
interface Plugin
{
    /**
     * The plugin's id, unique in a panel: lowercase letters, digits and hyphens (`shop`).
     */
    public function getId(): string;

    /**
     * Adds the plugin's resources, pages and widgets to the panel. Runs at once, inside `Panel::plugin()`, once per
     * application instance and before the routes exist: configuration only (no query, no view, no address).
     */
    public function register(Panel $panel): void;

    /**
     * Adds menu groups and items, topbar items and assets (`$panel->menu()->group(...)`). Runs once, the first time a
     * request uses the panel (`Panels::boot()`), before the panel provider's `boot()`, so the site has the last word.
     */
    public function boot(Panel $panel): void;
}
