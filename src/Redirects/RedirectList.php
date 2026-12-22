<?php

namespace Hata\Redirects;

/**
 * What a list of pairs comes to, a row for each pair in its order.
 */
final readonly class RedirectList
{
    /**
     * @param  list<RedirectRow>  $rows
     */
    public function __construct(public array $rows) {}

    public function count(RowState $state): int
    {
        return count($this->rows($state));
    }

    /**
     * @return list<RedirectRow>
     */
    public function rows(RowState $state): array
    {
        return array_values(array_filter($this->rows, fn (RedirectRow $row): bool => $row->state === $state));
    }
}
