<?php

namespace Hata\Pages;

/**
 * The Site settings cluster (`/admin/settings`, `admin.clusters.settings`): Hata's own, one menu entry and a column of
 * tabs at the side, each tab a settings page (`Hata\Pages\SettingsPage`, or any page whose `cluster()` names this
 * class). A site or a module adds a section by adding such a page; each page keeps its own permission, and the menu
 * entry shows while the user may open one of them.
 */
final class SettingsCluster extends Cluster
{
    public function key(): string
    {
        return 'settings';
    }

    public function title(): string
    {
        return (string) __('hata::site_settings.title');
    }

    public function navigationIcon(): string
    {
        return 'adjustments-horizontal';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function navigationSort(): int
    {
        return 30;
    }

    public function subNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::Start;
    }
}
