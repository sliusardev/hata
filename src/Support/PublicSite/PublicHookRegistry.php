<?php

namespace Hata\Support\PublicSite;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;

/**
 * What one public page reads from `PublicViewData` or `PublicMetaHooks`: the hooks resolved for its target.
 *
 * @extends Registry<PublicHook>
 */
final class PublicHookRegistry extends Registry
{
    public function __construct(private readonly string $name) {}

    public function name(): string
    {
        return $this->name;
    }

    public function describe(Entry $entry): string
    {
        return 'closure, order '.$entry->order;
    }
}
