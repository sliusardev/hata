<?php

namespace Hata\Support\Content;

use Hata\Models\Entry;
use Hata\Support\Resources\ResourceRecord;

/**
 * What the home of a language draws (`HomePage::resolve()`): a public record (`$record`, drawn by `ResourcePage` as the
 * home), else a view (`$view`: the theme's home, Hata's plain home or its introduction). `$chosen` is the chosen
 * record in the language, public or not, for the blocks' home context.
 */
final readonly class Home
{
    public function __construct(
        public ?ResourceRecord $record,
        public ?string $view,
        public ?Entry $chosen,
    ) {}
}
