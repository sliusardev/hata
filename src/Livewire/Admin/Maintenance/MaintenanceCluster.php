<?php

namespace Hata\Livewire\Admin\Maintenance;

use Hata\Pages\Cluster;

/**
 * The Maintenance cluster (`/admin/maintenance`, `admin.clusters.maintenance`): Hata's own, one menu entry and a bar
 * of three tabs, each its own page: Actions, Journal and Logs. Its pages keep the reserved `maintenance.run`.
 */
final class MaintenanceCluster extends Cluster
{
    public function title(): string
    {
        return (string) __('hata::maintenance.title');
    }

    public function navigationIcon(): string
    {
        return 'wrench-screwdriver';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function navigationSort(): int
    {
        return 40;
    }
}
