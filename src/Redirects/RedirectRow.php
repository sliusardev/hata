<?php

namespace Hata\Redirects;

/**
 * One pair of a list and what becomes of it; `$problem` says why it is not added.
 */
final readonly class RedirectRow
{
    public function __construct(
        public string $source,
        public string $target,
        public RowState $state,
        public ?string $problem = null,
    ) {}
}
