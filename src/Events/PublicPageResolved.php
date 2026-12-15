<?php

namespace Hata\Events;

use Hata\Support\PublicSite\PublicRecord;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A public page is about to be drawn: a record (`$record`, a `ResourceRecord` for content entries and resources alike,
 * or a module's record) or a list (`$list`, the `ContentType` or the `Resource` whose list it is) of the public source
 * `$sourceKey` (`resources`, or a module's). Dispatched after the lookup, the 404s and the preview gate, before the view renders, for a
 * module that only listens (counting views, warming a cache). To change the page, use `Hata::publicViewData()` and
 * `Hata::publicMeta()`.
 */
final class PublicPageResolved
{
    use Dispatchable;

    public function __construct(
        public readonly string $sourceKey,
        public readonly ?PublicRecord $record,
        public readonly mixed $list = null,
    ) {}
}
