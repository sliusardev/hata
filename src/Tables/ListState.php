<?php

namespace Hata\Tables;

/**
 * What a user has narrowed a list to: the open tab, the filters' values, the search and the sort, as the list's address
 * holds them. Whoever reads it checks it as the list does, so an unknown value counts for nothing.
 */
final readonly class ListState
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        public string $tab = '',
        public array $filters = [],
        public string $search = '',
        public string $sort = '',
        public string $dir = '',
    ) {}
}
