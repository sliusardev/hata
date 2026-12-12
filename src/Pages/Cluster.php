<?php

namespace Hata\Pages;

use Illuminate\Support\Str;

/**
 * A group of pages (`Hata\Pages\Page`) shown as one menu entry and a bar of tabs, each tab its own page (Filament's
 * cluster). A page joins one by naming its class in `Page::cluster()`; the registry (`Pages`) makes the cluster once
 * per class, the first time a page of it is added. A page of a cluster is served at `<admin>/<cluster key>/<page
 * slug>` and keeps its route name `admin.pages.<key>`; the cluster's own address `<admin>/<cluster key>` (route
 * `admin.clusters.<key>`) redirects to the first of its pages the user may open. A cluster has no permission of its
 * own: each page keeps its own.
 */
abstract class Cluster
{
    /**
     * The cluster's address segment under the admin: lowercase letters, digits and hyphens, in the one space of first
     * segments it shares with the pages' keys and the admin's own sections. By default from the class name:
     * `ReportsCluster` → `reports`.
     */
    public function key(): string
    {
        return Str::kebab(Str::beforeLast(class_basename(static::class), 'Cluster'));
    }

    /**
     * The menu entry's label and the heading over the tabs: a translation key or plain text.
     */
    abstract public function title(): string;

    public function navigationIcon(): string
    {
        return 'squares-2x2';
    }

    public function navigationGroup(): string
    {
        return 'data';
    }

    public function navigationSort(): int
    {
        return 100;
    }

    public function subNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::Top;
    }

    /**
     * The width of the cluster's pages' central area (as `Page::maxContentWidth()`); null leaves it to each page.
     */
    public function maxContentWidth(): ?string
    {
        return null;
    }

    /**
     * The alignment of the cluster's pages' central area (as `Page::contentAlignment()`); null leaves it to each page.
     */
    public function contentAlignment(): ?string
    {
        return null;
    }
}
