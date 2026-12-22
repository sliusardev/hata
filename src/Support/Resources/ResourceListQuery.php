<?php

namespace Hata\Support\Resources;

use Hata\Livewire\Admin\Concerns\KnowsListTabs;
use Hata\Livewire\Admin\Concerns\QueriesList;
use Hata\Livewire\Admin\Concerns\QueriesResourceList;
use Hata\Resources\Resource;
use Hata\Tables\ListState;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * A resource's list without its page, for the signed-in user: `rows()` gives the rows the page would show in the
 * given state, all of them, whole, in its order. It is the page's own code (`QueriesResourceList`), not a copy.
 */
final class ResourceListQuery
{
    use KnowsListTabs;
    use QueriesList;
    use QueriesResourceList;

    /**
     * @var array<string, mixed>
     */
    private array $kept = [];

    public function __construct(public readonly Resource $resource, ListState $state)
    {
        $this->activeTab = $state->tab;
        $this->filters = $state->filters;
        $this->search = $state->search;
        $this->sort = $state->sort;
        $this->dir = $state->dir;
    }

    /**
     * @return Builder<*>
     */
    public function rows(): Builder
    {
        return $this->rowsQuery(forTable: false);
    }

    /**
     * What Livewire's `#[Computed]` does on the page: asked once, then kept.
     */
    public function __get(string $name): mixed
    {
        return $this->kept[$name] ??= match ($name) {
            'listColumns' => $this->listColumns(),
            'listFilters' => $this->listFilters(),
            'listFilterOptions' => $this->listFilterOptions(),
            'searchable' => $this->searchable(),
            default => throw new LogicException("The list has no [{$name}]."),
        };
    }
}
