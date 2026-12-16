<?php

namespace Hata\Pages;

use Hata\Contracts\HataUser;
use Hata\Panels\Panel;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Illuminate\Http\Request;

/**
 * A resource as a tab of its cluster (`Resource::cluster()`): its list's address, label (`pluralModelLabel()`), icon
 * and `navigationSort()`, open to a user who may open its list (any of `view`, `edit`, `create`, as its menu item
 * was). In memory, no query.
 */
final readonly class ResourceClusterEntry implements ClusterEntry
{
    public function __construct(public Resource $resource) {}

    public function tabId(): string
    {
        return 'resources.'.$this->resource->key();
    }

    public function clusterOf(): ?Cluster
    {
        return $this->resource->clusterInstance();
    }

    public function order(): int
    {
        return $this->resource->navigationSort();
    }

    public function label(): string
    {
        return $this->resource->pluralModelLabel();
    }

    public function icon(): string
    {
        return $this->resource->navigationIcon();
    }

    public function tabUrl(?Panel $panel = null): string
    {
        return $this->resource->getUrl('index', panel: $panel);
    }

    public function opensFor(HataUser $user): bool
    {
        return $this->resource->isAvailable()
            && array_any(['view', 'edit', 'create'], fn (string $action): bool => $this->resource->allows($action, $user));
    }

    public function panelIds(): array
    {
        return app(Resources::class)->panelsOf($this->resource);
    }

    /**
     * Whether the cluster's menu entry is current on the request outside the resource's routes
     * (`Resource::activatesClusterMenu()`). No query.
     */
    public function activatesMenu(Request $request): bool
    {
        return $this->resource->activatesClusterMenu($request);
    }

    public function routePatterns(Panel $panel): array
    {
        $cluster = $this->clusterOf();

        return $cluster === null ? [] : [$panel->routeName("{$cluster->key()}.{$this->resource->slug()}.*")];
    }
}
