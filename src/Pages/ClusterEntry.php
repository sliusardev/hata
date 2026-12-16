<?php

namespace Hata\Pages;

use Hata\Contracts\HataUser;
use Hata\Panels\Panel;

/**
 * One tab of a cluster: a page (`PageEntry`) or a resource (`ResourceClusterEntry`), as the cluster's redirect
 * (`ClusterController`), its tab bar (`ClusterNavigation`) and its menu entry treat them. In memory, no query.
 */
interface ClusterEntry
{
    /**
     * The tab's id, unique in the cluster: a page's key, or `resources.<key>`.
     */
    public function tabId(): string;

    public function clusterOf(): ?Cluster;

    /**
     * The tab's order (`navigationSort()`, or the order a `modify()` gave a page's entry).
     */
    public function order(): int;

    /**
     * The tab's label, a translation key or plain text.
     */
    public function label(): string;

    public function icon(): string;

    /**
     * The tab's address in the panel given, else its own (`url()` of a page, a resource's list).
     */
    public function tabUrl(?Panel $panel = null): string;

    /**
     * Whether the user may open the tab: a page's permission (`Pages::allows()`), a resource's list (`view`, `edit` or
     * `create`).
     */
    public function opensFor(HataUser $user): bool;

    /**
     * The ids of the panels the tab appears in.
     *
     * @return list<string>
     */
    public function panelIds(): array;

    /**
     * The names of the tab's routes in the panel, as patterns for the menu entry's current state.
     *
     * @return list<string>
     */
    public function routePatterns(Panel $panel): array;
}
