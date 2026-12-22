<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Models\Concerns\HasSearchIndex;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\RecordTree;
use Hata\Tables\Tab;
use Hata\Tables\TabSet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * A resource's list as a query: its tabs, search, filters and order over the resource's own base query. The list page
 * (`ResourceListPage`) and an export (`ResourceListQuery`) share it, so a file holds the rows of the screen. Used with
 * `QueriesList` and `KnowsListTabs`; the host gives `$resource`.
 *
 * @property-read bool $searchable
 */
trait QueriesResourceList
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * The key of a sortable column; empty (or anything else) is the resource's `defaultSort()`.
     */
    #[Url(except: '')]
    public string $sort = '';

    #[Url(except: '')]
    public string $dir = '';

    /**
     * The sort key of a tree's order (no column's).
     */
    public const string TREE_SORT = 'tree';

    /**
     * The list's rows, every page of them: the resource's base query in the open tab, the visible columns' eager loads,
     * the filters, the search and the order, ties broken by the key. `$forTable` false reads whole records without what only
     * the table draws.
     *
     * @return Builder<*>
     */
    protected function rowsQuery(bool $forTable = true): Builder
    {
        $query = $this->recordQuery();
        $select = $forTable ? $this->resource->getTableSelect() : null;

        // a resource that names its list's columns: only those, before the columns' own loads add theirs; one with
        // public pages also reads what its address line needs (`path`, and `locale` when it translates)
        if ($select !== null) {
            $model = $query->getModel();

            if (app(Resources::class)->address($this->resource) !== null) {
                $select = [...$select, 'path', ...($this->resource->isTranslatable() ? ['locale'] : [])];
            }

            $query->select(array_values(array_unique(array_map($model->qualifyColumn(...), [$model->getKeyName(), ...$select]))));
        }

        $query = $this->applyFilters($this->applyColumnLoads($query, $forTable ? null : $this->sortColumn()));
        $term = trim($this->search);

        if ($this->searchable && $term !== '') {
            $query->scopes(['search' => [$term]]);
        }

        [$sort, $direction] = [$this->sortColumn(), $this->sortDirection()];
        $registered = $this->registeredSort($sort);
        $keyName = $query->getModel()->getKeyName();

        if ($sort === self::TREE_SORT && ($tree = RecordTree::for($this->resource)) !== null) {
            return $tree->sort($query, $this->listContext()->locale !== null);
        }

        if ($sort === '') {
            // The trash without a chosen sort: the newest trashed first.
            $query->orderBy(RecordTrash::column($query->getModel()), 'desc');
            $direction = 'desc';
        } elseif ($registered !== null) {
            $registered($query, $direction);
        } else {
            // only the default reaches here (a chosen sort needs its column): ordered by the resource, whatever the
            // table shows
            $this->resource->applyDefaultSort($query, $direction);
        }

        if ($sort !== $keyName) {
            $query->orderBy($query->getModel()->getQualifiedKeyName(), $direction);
        }

        return $query;
    }

    /**
     * The built-in tabs (`TabSet::defaults()`: All, the publishing ones for a resource whose editors publish, Trash
     * for one with a trash), changed by the resource's `getTabs()` and a module's `Hata::tabs()` on its target.
     *
     * @return array<string, Tab>
     *
     * @throws \LogicException when a trash tab is on a resource without a trash
     */
    protected function makeListTabs(): array
    {
        $resource = $this->resource;

        $tabs = TabSet::resolve(
            TabSet::defaults($resource->publishes() && $resource->publishesInForm(), $resource->trashes()),
            $resource->getTabs(),
            $resource->hasAutomaticTabs(),
            $resource->target(),
            $this->listUser(),
        );
        TabSet::ensureTrashIsKept($tabs, $resource->trashes(), $resource->target());

        return $tabs;
    }

    protected function defaultActiveTab(): ?string
    {
        return $this->resource->getDefaultActiveTab();
    }

    /**
     * Whether the model keeps a search index (a resource's `Searchable`, or Hata's own `HasSearchIndex` on a core
     * resource's model), so the list offers search; both answer the `search` scope.
     */
    #[Computed]
    public function searchable(): bool
    {
        $traits = class_uses_recursive($this->resource::getModel());

        return isset($traits[Searchable::class]) || isset($traits[HasSearchIndex::class]);
    }

    /**
     * The column the list is sorted by: the chosen one while it is a visible sortable column, else the resource's
     * default.
     */
    public function sortColumn(): string
    {
        if ($this->sort !== '' && $this->registeredSort($this->sort) !== null) {
            return $this->sort;
        }

        // The trash is in the order its records were trashed, which no column shows; a tree is in its own order.
        return match (true) {
            $this->inTrashTab() => '',
            $this->resource->treeRelation() !== null => self::TREE_SORT,
            default => $this->resource->defaultSort()[0],
        };
    }

    /**
     * @return 'asc'|'desc'
     */
    public function sortDirection(): string
    {
        if ($this->sortColumn() === self::TREE_SORT) {
            return 'asc';
        }

        if ($this->sortColumn() !== $this->sort) {
            return $this->resource->defaultSort()[1];
        }

        return $this->dir === 'desc' ? 'desc' : 'asc';
    }

    /**
     * The list as its registered entries see it; a group's names the content types among the members it lists
     * (`ResourceGroup::listedMembers()`), for the columns and entries that ask what the rows are (`supports()`).
     */
    protected function listContext(): ListContext
    {
        $resource = $this->resource;
        $locale = $this->filters['locale'] ?? null;
        $shown = $resource->isTranslatable() && is_string($locale) && in_array($locale, app(ContentLocales::class)->codes(), true);
        $types = $resource instanceof ResourceGroup
            ? array_values(array_filter($resource->listedMembers($this->listUser(), $this->filters), fn (Resource $member): bool => $member instanceof ContentType))
            : [];

        return new ListContext($resource->target(), $resource->contentType(), $this->openTabKey(), $types, resource: $resource, locale: $shown ? $locale : null, trash: $this->inTrashTab());
    }

    /**
     * The resource's base query (its scopes) in the list's tab: what the list and its actions may reach.
     *
     * @return Builder<Model>
     */
    protected function recordQuery(): Builder
    {
        $query = $this->listBaseQuery();

        return $this->openTab()?->applyTo($query) ?? $query;
    }

    /**
     * The resource's base query (`recordQuery()`); a group's only over the members the user may view
     * (`allowedMembers('view')`, asked once per request), so its rows, counts, actions and bulk scope never reach the
     * records of a member the user may not see. No query of its own.
     *
     * @return Builder<Model>
     */
    protected function listBaseQuery(): Builder
    {
        $resource = $this->resource;

        return $resource instanceof ResourceGroup ? $resource->membersQuery($resource->allowedMembers('view', $this->listUser())) : $resource->recordQuery();
    }

    protected function listUser(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }
}
