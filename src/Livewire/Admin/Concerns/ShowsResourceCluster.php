<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Pages\ClusterNavigation;
use Hata\Pages\ResourceClusterEntry;
use Hata\Resources\Resource;
use Hata\Support\Admin\ContentWidth;

/**
 * The list and forms of a resource in a cluster (`Resource::cluster()`) show the cluster's tab bar and the header's
 * cluster title, as a cluster's page does (`GuardsPage`): they hand the resource's tab to the request's
 * `ClusterNavigation` as they render. A Livewire trait hook, so a replaced page's own `rendering()` keeps it. Outside
 * a cluster: one method call, nothing else.
 *
 * @property-read \Hata\Resources\Resource $resource
 */
trait ShowsResourceCluster
{
    public function renderingShowsResourceCluster(): void
    {
        $resource = $this->resource;

        if ($resource->cluster() === null) {
            return;
        }

        // the list's width (full); a form's view gives its own once it knows it (`ClusterNavigation::useWidth()`)
        app(ClusterNavigation::class)->use(new ResourceClusterEntry($resource), fn (): ContentWidth => $resource->contentWidth());
    }
}
