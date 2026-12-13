<?php

namespace Hata\Pages;

/**
 * The Account cluster (`/settings`, route `account`): Hata's own, the signed-in user's own pages (Profile, Language,
 * Security, Appearance, `Hata\Pages\AccountPage`), outside the admin and open to every signed-in user, with a column
 * of tabs at the side. A site or a module adds a tab with a page whose `cluster()` names this class (listed in
 * `config/hata.php` → `pages` or added with `Hata::pages()->add()`): it is served at `/settings/<slug>`, named
 * `account.<slug>`. No admin menu entry of its own: the admin's "My profile" item links to its Profile page.
 */
final class AccountCluster extends Cluster
{
    public function key(): string
    {
        return 'account';
    }

    public function title(): string
    {
        return (string) __('hata::settings.heading');
    }

    public function navigationIcon(): string
    {
        return 'user-circle';
    }

    public function navigationGroup(): string
    {
        return 'account';
    }

    public function subNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::Start;
    }

    public function path(): string
    {
        return 'settings';
    }

    public function requiresAdminAccess(): bool
    {
        return false;
    }
}
