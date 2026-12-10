<?php

namespace Hata\Forms\Components\Concerns;

/**
 * A select's two searches (decision 98): `searchable()` is the search field of its dropdown, typed into on the client
 * (no request, no query); `searchableInList()` keeps its value in the record's search index, the meaning
 * `searchable()` has on every other field.
 */
trait HasSearchableOptions
{
    /**
     * Whether the dropdown has a search field: true forces it, false turns it off, null (unset) gives it to a select of
     * more than `Select::SEARCH_THRESHOLD` options (the empty choice not counted).
     */
    public ?bool $searchableOptions = null;

    /**
     * A search field in the dropdown that filters the options as one types (`false` keeps the plain native select).
     * Unset, a select of more than seven options gets one on its own. For the admin list's search, use
     * `searchableInList()`.
     */
    public function searchable(bool $condition = true): static
    {
        $this->searchableOptions = $condition;

        return $this;
    }

    /**
     * The admin list's search also finds a record by this select's value, kept in its search index (what
     * `searchable()` means on every other field).
     */
    public function searchableInList(): static
    {
        $this->isSearchable = true;

        return $this;
    }

    protected function searchIndexMethod(): string
    {
        return 'searchableInList()';
    }
}
