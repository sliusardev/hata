<?php

namespace Hata\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A record of a resource with public pages moved from `$oldPath` to `$newPath` (a rename, a new parent, a parent
 * deleted for good, a suffix on restore), and every record below it with it, in the language `$locale` (null for a
 * resource without translations). Dispatched once per move, after the transaction commits, so a module can clear a
 * cache, ping a search engine or log the change.
 */
final class ResourcePathsMoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $resourceKey,
        public readonly ?string $locale,
        public readonly string $oldPath,
        public readonly string $newPath,
    ) {}
}
