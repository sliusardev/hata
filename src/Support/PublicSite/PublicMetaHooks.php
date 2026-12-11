<?php

namespace Hata\Support\PublicSite;

/**
 * Changes a module makes to the head of public pages after the page's own (structured data, robots):
 * `Hata::publicMeta()->on('content.posts')->add('schema', fn (PageMeta $meta, array $context) => ...)`. The closure
 * gets the scoped `PageMeta` and the page's variables.
 */
final class PublicMetaHooks extends PublicHooks
{
    public function name(): string
    {
        return 'public meta hook';
    }
}
