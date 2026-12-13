<?php

namespace Hata\Pages;

use Closure;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;

/**
 * One page in its registry: the page's key, its class, the instance its declaration is read from (`title()`,
 * `navigationIcon()`, …, as `Resources` keeps a resource), its permission (`permission()`, null for every user of the admin)
 * its menu order and its cluster (`Page::cluster()`, made once per class by the registry), if any.
 */
final readonly class PageEntry implements Entry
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

        $id = $panel?->getId() ?? app(Panels::class)->resolveId(app(Pages::class)->panelsOf($this->key)) ?? 'admin';

        return "{$id}.pages.{$this->key}";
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
}
