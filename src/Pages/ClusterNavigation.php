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
 * The tabs are the cluster's pages the user may open, read from the registry already built (one `Pages::all()` and
 * one permission check per page, on the user already loaded): no query.
 */
final class ClusterNavigation
{
    private ?PageEntry $entry = null;

    /**
     * @var (Closure(): ContentWidth)|null
     */
    private ?Closure $width = null;

    /**
     * @param  Closure(): ContentWidth  $width  the page's resolved width, read only when the bar is drawn at the top
     */
    public function use(PageEntry $entry, Closure $width): void
    {
        $this->entry = $entry;
        $this->width = $width;
    }

    public function cluster(): ?Cluster
    {
        return $this->entry?->cluster;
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

        $pages = app(Pages::class);
        $items = [];

        $panel = Hata::currentPanel();

        foreach ($pages->all() as $entry) {
            if ($entry->cluster?->key() !== $cluster->key() || ! $pages->allows($user, $entry)) {
                continue;
            }

            // in a panel, only the cluster's pages that appear in it
            if ($panel !== null && $entry->underAdmin() && ! in_array($panel->getId(), $pages->panelsOf($entry->key), true)) {
                continue;
            }

            $icon = $entry->page->navigationIcon();

            $items[] = [
                'id' => $entry->key,
                'label' => VendorTranslations::label($entry->page->title()),
                'icon' => Flux::componentExists('icon.'.$icon) ? $icon : null,
                'href' => route($entry->route()),
                'current' => $entry->key === $this->entry->key,
            ];
        }

        return $items;
    }
}
