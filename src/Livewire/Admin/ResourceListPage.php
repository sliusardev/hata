<?php

namespace Hata\Livewire\Admin;

use Closure;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Contracts\HataUser;
use Hata\Livewire\Admin\Concerns\HasListExtensions;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\ResourceTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The list of a resource's records: its columns and filters (compiled into the list registries under
 * `resources.<key>`), search when the model is `Searchable`, sorting by a sortable column, and the row and bulk
 * actions registered under `resources.*` (Hata's own Edit and Delete) and `resources.<key>`. Hata's own Delete asks
 * in the page's dialog, which names the record. The page `hata::admin.resources.index` extends it and holds the
 * markup (decision 32). On a translatable resource of a multilingual site, Hata's column `translations` (the chips,
 * whose groups the page reads once, `ResourceTranslations::load()`) and filter `locale`, whose value the session
 * remembers (`resources.<key>.locale`) as the language a new record starts in.
 *
 * @property-read \Hata\Resources\Resource $resource
 * @property-read LengthAwarePaginator<int, Model> $records
 * @property-read bool $searchable
 * @property-read bool $hasAnyRecords
 * @property-read array<string, bool> $abilities
 * @property-read Model|null $deletingRecord
 */
abstract class ResourceListPage extends Component
{
    use HasListExtensions {
        confirmRowAction as protected confirmRegisteredRowAction;
        updatedFilters as protected updatedRegisteredFilters;
    }
    use WithPagination;

    /**
     * The longest search term used; a longer one (a pasted text, a crafted query string) is cut.
     */
    public const int SEARCH_MAX = 200;

    #[Locked]
    public string $resourceKey = '';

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
     * The record the delete dialog asks about.
     */
    #[Locked]
    public ?int $deletingId = null;

    public bool $showDeleteModal = false;

    public function mount(string $resource): void
    {
        $this->resourceKey = $resource;

        $this->authorizeList();
        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX);
        $this->rememberLocale();
    }

    public function updatedFilters(): void
    {
        $this->updatedRegisteredFilters();
        $this->rememberLocale();
    }

    /**
     * The column the first link of a row goes on: the first one other than the translation chips.
     */
    public function linkColumn(): ?string
    {
        foreach ($this->listColumns as $column) {
            if ($column->key !== 'translations') {
                return $column->key;
            }
        }

        return null;
    }

    #[Computed]
    public function resource(): Resource
    {
        return app(Resources::class)->find($this->resourceKey) ?? abort(404);
    }

    /**
     * What the signed-in user may do with the resource's records, by action (`view`, `create`, `edit`, `delete`).
     *
     * @return array<string, bool>
     */
    #[Computed]
    public function abilities(): array
    {
        $user = $this->listUser();
        $abilities = [];

        foreach (Resources::ACTIONS as $action) {
            $abilities[$action] = $this->resource->allows($action, $user);
        }

        return $abilities;
    }

    /**
     * Whether the model keeps a search index, so the list offers search.
     */
    #[Computed]
    public function searchable(): bool
    {
        return in_array(Searchable::class, class_uses_recursive($this->resource::$model), true);
    }

    /**
     * One page of records: the resource's base query, the visible columns' eager loads, the filters, the search
     * and the sort. The page query, the count and one query per eager load, whatever the number of rows.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    #[Computed]
    public function records(): LengthAwarePaginator
    {
        $query = $this->applyFilters($this->applyColumnLoads($this->recordQuery()));
        $term = trim($this->search);

        if ($this->searchable && $term !== '') {
            $query->scopes(['search' => [$term]]);
        }

        [$sort, $direction] = [$this->sortColumn(), $this->sortDirection()];
        $registered = $this->registeredSort($sort);
        $keyName = $query->getModel()->getKeyName();

        if ($registered !== null) {
            $registered($query, $direction);
        } else {
            $query->orderBy($query->getModel()->qualifyColumn($sort), $direction);
        }

        if ($sort !== $keyName) {
            $query->orderBy($query->getModel()->getQualifiedKeyName(), $direction);
        }

        /** @var LengthAwarePaginator<int, Model> $records */
        $records = $query->paginate($this->resource->perPage());

        if (array_any($this->listColumns, fn ($column): bool => $column->key === 'translations') && ResourceTranslations::shown($this->resource)) {
            ResourceTranslations::load($this->resource, $records->getCollection());
        }

        return $records;
    }

    /**
     * Whether the resource has any record at all, for the empty state (asked only when the page is empty).
     */
    #[Computed]
    public function hasAnyRecords(): bool
    {
        return $this->recordQuery()->exists();
    }

    /**
     * The column the list is sorted by: the chosen one while it is a visible sortable column, else the resource's
     * default.
     */
    public function sortColumn(): string
    {
        return $this->sort !== '' && $this->registeredSort($this->sort) !== null ? $this->sort : $this->resource->defaultSort()[0];
    }

    /**
     * @return 'asc'|'desc'
     */
    public function sortDirection(): string
    {
        if ($this->sortColumn() !== $this->sort) {
            return $this->resource->defaultSort()[1];
        }

        return $this->dir === 'desc' ? 'desc' : 'asc';
    }

    /**
     * Sorts by a sortable column, ascending first; the same column again flips the direction.
     */
    public function sortBy(string $key): void
    {
        if ($this->registeredSort($key) === null) {
            return;
        }

        if ($this->sortColumn() === $key) {
            $this->dir = $this->sortDirection() === 'asc' ? 'desc' : 'asc';
        } else {
            $this->dir = 'asc';
        }

        $this->sort = $key;
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX);
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedPaginators(): void
    {
        $this->selected = [];
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->filters = [];
        $this->selected = [];
        $this->resetPage();
    }

    public function isFiltered(): bool
    {
        return trim($this->search) !== '' || $this->hasListFilterValue();
    }

    /**
     * The record the delete dialog names.
     */
    #[Computed]
    public function deletingRecord(): ?Model
    {
        return $this->deletingId === null ? null : $this->recordQuery()->find($this->deletingId);
    }

    /**
     * Hata's own Delete opens the page's dialog, which names the record; any other action is the registry's.
     */
    public function confirmRowAction(string $key, int $id): void
    {
        if (! $this->isOwnDelete($key)) {
            $this->confirmRegisteredRowAction($key, $id);

            return;
        }

        $this->authorizeList();
        $record = $this->recordQuery()->whereKey($id)->firstOrFail();

        abort_unless($this->resource->allows('delete', $this->listUser(), $record), 403);

        $this->deletingId = $id;
        $this->showDeleteModal = true;
        unset($this->deletingRecord);
    }

    /**
     * Deletes one record of the list, as the delete dialog confirms it, through the row action `delete` as the
     * registries hold it: 404 when it is removed, 403 when it (or the resource) does not allow the record, a danger
     * toast when other records still refer to it.
     */
    public function deleteRecord(int $id): void
    {
        $this->authorizeList();
        $action = $this->rowActionNamed('delete');
        $record = $this->recordFor($action, $id);
        $context = $this->listContext();
        $user = $this->listUser();
        $handler = (string) $action->handler;

        $this->runHandler(fn (): mixed => app($handler)($record, $user, $context));

        $this->closeDeleteModal();
        $this->forgetList();
    }

    /**
     * Deletes the selected records of the list's view through the bulk action `delete` (403 when the user may not
     * delete the resource's records).
     */
    public function deleteSelected(): void
    {
        $this->authorizeList();

        abort_unless($this->resource->allows('delete', $this->listUser()), 403);

        $this->runBulkAction('delete');
    }

    /**
     * Forgets the record when the delete dialog closes (Cancel included).
     */
    public function updatedShowDeleteModal(bool $open): void
    {
        if (! $open) {
            $this->closeDeleteModal();
        }
    }

    protected function listContext(): ListContext
    {
        return new ListContext($this->resource->target(), null, resource: $this->resource);
    }

    /**
     * The resource's base query (its scopes): what the list and its actions may reach.
     *
     * @return Builder<Model>
     */
    protected function recordQuery(): Builder
    {
        $resource = $this->resource;

        return $resource->getEloquentQuery();
    }

    protected function forgetList(): void
    {
        unset($this->records, $this->hasAnyRecords, $this->deletingRecord);

        // The action emptied the page the list was on: show the last one that still has rows.
        if ($this->getPage() > 1 && $this->records->isEmpty()) {
            $this->setPage(max(1, $this->records->lastPage()));
            unset($this->records);
        }
    }

    /**
     * The list opens with any of `view`, `edit` and `create`, as a content type's list does.
     */
    protected function authorizeList(): void
    {
        $user = $this->listUser();

        abort_unless(array_any(['view', 'edit', 'create'], fn (string $action): bool => $this->resource->allows($action, $user)), 403);
    }

    /**
     * The address the first column links to: the record's edit page, once that page exists and for a user it opens
     * for (`view` on the record, as the edit page checks), so a user who may only create gets no link to a 403.
     *
     * @return Closure(Model): ?string
     */
    protected function rowUrl(): Closure
    {
        $resource = $this->resource;
        $key = $resource->key();
        $exists = Route::has('admin.resources.edit');
        $user = $this->listUser();

        return fn (Model $record): ?string => $exists && $resource->allows('view', $user, $record)
            ? route('admin.resources.edit', ['resource' => $key, 'record' => $record->getKey()])
            : null;
    }

    /**
     * Whether the row action of this key is Hata's own Delete (a site may have given it another handler).
     */
    private function isOwnDelete(string $key): bool
    {
        foreach ($this->listRowActions as $action) {
            if ($action->key === $key) {
                return $action->handler === DeleteRecord::class;
            }
        }

        return false;
    }

    /**
     * Keeps the language filter's value (empty for every language) in the session, so a new record starts in it.
     */
    private function rememberLocale(): void
    {
        if (! ResourceTranslations::shown($this->resource)) {
            return;
        }

        $locale = $this->activeListFilters()['locale'] ?? '';
        session()->put("resources.{$this->resourceKey}.locale", $locale);
    }

    private function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingId = null;
        unset($this->deletingRecord);
    }

    private function listUser(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }
}
