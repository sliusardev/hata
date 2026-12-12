<?php

namespace Hata\Pages;

use Closure;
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
     * The name of the page's route.
     */
    public function route(): string
    {
        return 'admin.pages.'.$this->key;
    }

    /**
     * The page's address under the admin: `<cluster key>/<slug>` in a cluster, else its key.
     */
    public function path(): string
    {
        return $this->cluster !== null ? $this->cluster->key().'/'.$this->page->slug() : $this->key;
    }
}
