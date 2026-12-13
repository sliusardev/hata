<?php

namespace Hata\Panels;

use Hata\Contracts\HataUser;

/**
 * Configures one panel (Filament's panel provider): `panel()` returns the configured `Panel`. Not a Laravel service
 * provider: the classes are listed in `config/hata.php` → `panels`, and `Panels` makes each one and calls `panel()`
 * once per application instance, after every service provider has booted, so `panel()` is a code-only builder call
 * (no query, no view).
 */
abstract class PanelProvider
{
    abstract public function panel(Panel $panel): Panel;

    /**
     * Whether the user may enter the panel (Filament's `canAccessPanel()`); asked through the gate `hata.panel`, so a
     * super admin enters every panel. Any signed-in user by default: the panel's resources and pages still check their
     * own permissions.
     */
    public function canAccess(HataUser $user): bool
    {
        return true;
    }

    /**
     * Where a site adds menu items, topbar items and assets to this panel (`$panel->menu()->add(...)`), with the same
     * registry API as Hata's admin. Runs once, the first time a request uses the panel (`Panels::boot()`).
     */
    public function boot(Panel $panel): void
    {
        //
    }
}
