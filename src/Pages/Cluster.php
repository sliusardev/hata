<?php

namespace Hata\Pages;

use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Illuminate\Support\Str;

/**
 * A group of pages (`Hata\Pages\Page`) shown as one menu entry and a bar of tabs, each tab its own page (Filament's
 * cluster). A page joins one by naming its class in `Page::cluster()`; the registry (`Pages`) makes the cluster once
 * per class, the first time a page of it is added. A page of a cluster is served at `<admin>/<cluster key>/<page
 * slug>` and keeps its route name `admin.pages.<key>`; the cluster's own address `<admin>/<cluster key>` (route
 * `admin.clusters.<key>`) redirects to the first of its pages the user may open. A cluster has no permission of its
 * own: each page keeps its own.
 *
 * A cluster with its own `path()` lives outside the admin instead: its pages at `<path>/<page slug>` (route
 * `<cluster key>.<page slug>`), its redirect at `<path>` (route `<cluster key>`), with no admin menu entry; with
 * `requiresAdminAccess()` false they are open to every signed-in user (each page's permission still applies).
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

    /**
     * The cluster's address from the site root (`'settings'`, `'account/area'`), or null (the default) for
     * `<admin>/<key>`: lowercase letters, digits and hyphens, `/` between segments. Its first segment must not be
     * taken by a route registered before the pages' (checked while the routes register).
     */
    public function path(): ?string
    {
        return null;
    }

    /**
     * Whether the cluster's pages need access to their panel (the gate `hata.panel`; for the admin `admin.access`, and
     * the admin's `verified`) besides their own permission. False only with a `path()`: a cluster in a panel that
     * returns false is refused when its first page is added.
     */
    public function requiresAdminAccess(): bool
    {
        return true;
    }

    /**
     * The name of the cluster's own route, the redirect to its first page: `<key>` for a cluster with its own path;
     * else `<panel id>.clusters.<key>` in the panel given, else in the current panel when one of its pages or resources appears in
     * it, else in the first panel, in config order, one of them appears in (`admin.clusters.<key>` when none does).
     */
    final public function routeName(?Panel $panel = null): string
    {
        if ($this->path() !== null) {
            return $this->key();
        }

        $id = $panel?->getId();

        if ($id === null) {
            $pages = app(Pages::class);
            $ids = [];

            foreach ($pages->entriesOf($this->key()) as $entry) {
                array_push($ids, ...$entry->panelIds());
            }

            $id = app(Panels::class)->resolveId(array_values(array_unique($ids))) ?? 'admin';
        }

        return "{$id}.clusters.{$this->key()}";
    }
}
