<?php

namespace Hata\Support\PublicSite;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;

/**
 * One hook a module adds to the public pages of a target (`Hata::publicViewData()`, `Hata::publicMeta()`): its key,
 * its order (lower runs first) and the closure the page calls, with the page's variables as `$context`. Without a
 * `$permission` every visitor gets the hook; with one (an ability, or a `Closure(HataUser): bool`) only a signed-in
 * user it allows (`PublicHooks::hooksFor()`).
 */
final readonly class PublicHook implements Entry
{
    use HasChanges;

    public function __construct(
        public string $key,
        public Closure $callback,
        public int $order = 100,
        public string|Closure|null $permission = null,
    ) {}
}
