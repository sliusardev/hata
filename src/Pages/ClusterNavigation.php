<?php

namespace Hata\Pages;

use Closure;
use Flux\Flux;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Support\Admin\ContentWidth;
use Hata\Support\Translation\VendorTranslations;

/**
 * The cluster of the page being drawn in this request (scoped), for the parts of the admin around the page: the app
 * layout draws the cluster's tab bar from it (above the page, or as a side list beside it for
 * `SubNavigationPosition::Start`) and `<x-hata::admin.page-header>` the cluster's title above the page's. The page
 * (`GuardsPage`) sets it when it renders, so a page's own view does nothing to get them; outside a cluster it stays
 * empty and costs nothing.
 *
 * The tabs are the cluster's pages and resources the user may open (`Pages::entriesOf()`), read from the registries
 * already built (one `Pages::all()` and one permission check per tab, on the user already loaded): no query. A
 * resource's list and forms (a resource in a cluster) set it as a page does.
 */
final class ClusterNavigation
{
    private ?ClusterEntry $entry = null;

    /**
     * @var (Closure(): ContentWidth)|null
     */
    private ?Closure $width = null;

    /**
     * @param  Closure(): ContentWidth  $width  the page's resolved width, read only when the bar is drawn at the top
     */
    public function use(ClusterEntry $entry, Closure $width): void
    {
        $this->entry = $entry;
        $this->width = $width;
    }

    /**
     * The width of the page being drawn, once its view knows it (a resource's form: 7xl with a side column, else 3xl),
     * in place of the one `use()` was given. Nothing outside a cluster.
     */
    public function useWidth(ContentWidth $width): void
    {
        if ($this->entry !== null) {
            $this->width = fn (): ContentWidth => $width;
        }
    }

    public function cluster(): ?Cluster
    {
        return $this->entry?->clusterOf();
    }

    /**
     * The cluster's title, translated, or null outside a cluster.
     */
    public function title(): ?string
    {
        $cluster = $this->cluster();

        return $cluster !== null ? VendorTranslations::label($cluster->title()) : null;
    }

    public function position(): SubNavigationPosition
    {
        return $this->cluster()?->subNavigationPosition() ?? SubNavigationPosition::Top;
    }

    /**
     * The width of the page the bar sits above, so the bar lines up with it.
     */
    public function width(): ContentWidth
    {
        return $this->width !== null ? ($this->width)() : ContentWidth::panel('pages');
    }

    /**
     * The tabs of `<x-hata::admin.tabs>`: the cluster's pages the user may open, in the menu's order, each a link
     * to its page, the page being drawn current. Empty outside a cluster.
     *
     * @return list<array{id: string, label: string, icon: string|null, href: string, current: bool}>
     */
    public function items(HataUser $user): array
    {
        $cluster = $this->cluster();

        if ($this->entry === null || $cluster === null) {
            return [];
        }

        $items = [];
        $panel = Hata::currentPanel();

        foreach (app(Pages::class)->entriesOf($cluster->key()) as $entry) {
            if (! $entry->opensFor($user)) {
                continue;
            }

            // in a panel, only the cluster's pages and resources that appear in it
            if ($panel !== null && ! ($entry instanceof PageEntry && ! $entry->underAdmin()) && ! in_array($panel->getId(), $entry->panelIds(), true)) {
                continue;
            }

            $icon = $entry->icon();

            $items[] = [
                'id' => $entry->tabId(),
                'label' => VendorTranslations::label($entry->label()),
                'icon' => Flux::componentExists('icon.'.$icon) ? $icon : null,
                'href' => $entry->tabUrl(),
                'current' => $entry->tabId() === $this->entry->tabId(),
            ];
        }

        return $items;
    }
}
