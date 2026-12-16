<?php

namespace Tests\Fixtures\Resources;

use Tests\Fixtures\Pages\Clusters\ReportsCluster;

/**
 * Test-only resource in a cluster: the machines, as a tab of the reports cluster, between the sales (10) and the stock
 * (20) reports.
 */
class FleetResource extends MachineResource
{
    public function key(): string
    {
        return 'fleet';
    }

    public function cluster(): ?string
    {
        return ReportsCluster::class;
    }

    public function navigationSort(): int
    {
        return 15;
    }

    public function pluralModelLabel(): string
    {
        return 'Fleet';
    }

    public function modelLabel(): string
    {
        return 'Machine';
    }
}
