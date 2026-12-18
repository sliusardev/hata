<?php

namespace Hata\Panels;

use Hata\Contracts\HataUser;
use Illuminate\Support\Facades\Gate;

/**
 * Hata's admin, the panel `admin` at `hata.panel.path`, open to users with `admin.access`. Listed first in
 * `config/hata.php` → `panels`; a site may put a subclass of it in its place, never another class.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->path(PanelPath::configured())
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s');
    }

    public function canAccess(HataUser $user): bool
    {
        return Gate::forUser($user)->allows('admin.access');
    }
}
