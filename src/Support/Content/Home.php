<?php

namespace Hata\Support\Content;

use Hata\Models\Entry;
use Hata\Support\Resources\ResourceRecord;

/**
 * What the home of a language draws (`HomePage::resolve()`): its public home record (`$record`, drawn by `ResourcePage`
 * as the home), else a view (`$view`: the theme's home, Hata's plain home or its introduction). `$entry` is the home
 * record of the language, public or not (null when it has none), for the blocks' home context.
 */
final readonly class Home
{
    public function __construct(
        public ?ResourceRecord $record,
        public ?string $view,
        public ?Entry $entry,
    ) {}
}
