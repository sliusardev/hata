<?php

namespace Tests\Fixtures\Pages\Clusters;

use Hata\Pages\Cluster;

/**
 * A site's cluster for the clusters' tests: its key, `reports`, is the fixture `ReportsPage`'s, so a test removes
 * that page before it adds the cluster's.
 */
class ReportsCluster extends Cluster
{
    public function title(): string
    {
        return 'Reports';
    }
}
