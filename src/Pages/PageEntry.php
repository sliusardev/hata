<?php

namespace Hata\Pages;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;

/**
 * One page in its registry: the page's key, its class, the instance its declaration is read from (`title()`,
 * `navigationIcon()`, …, as `Resources` keeps a resource), its permission (`permission()`, null for every user of the admin)
 * its menu order and its cluster (`Page::cluster()`, made once per class by the registry), if any.
 */
final readonly class PageEntry implements ClusterEntry, Entry
{
    use HasChanges;

    /**
     * @param  class-string<Page>  $class
     */
    public function __construct(
        public string $key,
        public string $class,
        public Page $page,
        public string|Closure|null $permission = null,
        public int $order = 100,
        public ?Cluster $cluster = null,
    ) {}

    /**
     * The name of the page's route: `<cluster key>.<slug>` in a cluster with its own path; else `<panel id>.pages.<key>`
     * in the panel given, else in the current panel when the page appears in it, else in the first panel, in config
     * order, it appears in (`admin.pages.<key>` for a page that appears in none).
     */
    public function route(?Panel $panel = null): string
    {
        if ($this->cluster?->path() !== null) {
            return $this->cluster->key().'.'.$this->page->slug();
        }

        // the dashboard is at every panel's root: the given panel's, else the current one's, else the admin's
        if ($this->key === Dashboard::KEY) {
            return ($panel ?? app(CurrentPanel::class)->get())?->routeName('dashboard') ?? 'admin.dashboard';
        }

        $id = $panel?->getId() ?? app(Panels::class)->resolveId(app(Pages::class)->panelsOf($this->key)) ?? 'admin';

        return "{$id}.pages.{$this->key}";
    }

    /**
     * The address of the page (`route()`'s, so in the panel given, else the current one when the page appears in it,
     * else the first it appears in, else the admin), built through `Panel::route()`; in a cluster with its own path,
     * which is in no panel, its own route.
     *
     * @param  array<array-key, mixed>  $parameters
     */
    public function url(?Panel $panel = null, array $parameters = []): string
    {
        if (! $this->underAdmin()) {
            return route($this->route(), $parameters);
        }

        $panels = app(Panels::class);

        if ($this->key === Dashboard::KEY) {
            return ($panel ?? app(CurrentPanel::class)->get() ?? $panels->admin())->route('dashboard', $parameters);
        }

        $panel ??= $panels->resolve(app(Pages::class)->panelsOf($this->key)) ?? $panels->admin();

        return $panel->route("pages.{$this->key}", $parameters);
    }

    /**
     * The page's address: under its panel's path `<cluster key>/<slug>` in a cluster, else its key; from the site root
     * `<cluster path>/<slug>` in a cluster with its own path.
     */
    public function path(): string
    {
        if ($this->cluster === null) {
            return $this->key;
        }

        return ($this->cluster->path() ?? $this->cluster->key()).'/'.$this->page->slug();
    }

    /**
     * Whether the page is served in a panel (its cluster, if any, has no path of its own).
     */
    public function underAdmin(): bool
    {
        return $this->cluster?->path() === null;
    }

    public function tabId(): string
    {
        return $this->key;
    }

    public function clusterOf(): ?Cluster
    {
        return $this->cluster;
    }

    public function order(): int
    {
        return $this->order;
    }

    public function label(): string
    {
        return $this->page->title();
    }

    public function icon(): string
    {
        return $this->page->navigationIcon();
    }

    public function tabUrl(?Panel $panel = null): string
    {
        return $this->url($panel);
    }

    public function opensFor(HataUser $user): bool
    {
        return app(Pages::class)->allows($user, $this);
    }

    public function panelIds(): array
    {
        return app(Pages::class)->panelsOf($this->key);
    }

    public function routePatterns(Panel $panel): array
    {
        $route = $this->route($panel);

        return [$route, $route.'.*'];
    }
}
