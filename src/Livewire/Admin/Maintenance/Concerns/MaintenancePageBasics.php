<?php

namespace Hata\Livewire\Admin\Maintenance\Concerns;

use Hata\Livewire\Admin\Maintenance\MaintenanceCluster;

/**
 * What the three Maintenance pages share: the cluster, the reserved permission and its check on mount, and the width
 * of their central area. Each page keeps the permission check in its own actions too
 * (`$this->authorize('maintenance.run')`).
 */
trait MaintenancePageBasics
{
    public function cluster(): string
    {
        return MaintenanceCluster::class;
    }

    public function permission(): string
    {
        return 'maintenance.run';
    }

    /**
     * The pages' cards read best at 5xl; the cluster's tab bar takes the same width, so the two line up.
     */
    protected function naturalContentWidth(): string
    {
        return '5xl';
    }

    protected function authorizeMaintenance(): void
    {
        $this->authorize('maintenance.run');
    }
}
