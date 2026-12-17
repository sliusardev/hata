<?php

namespace Hata\Livewire\Admin;

use Closure;
use Flux\Flux;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\EmptyRecordTrash;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\PruneRecordTrash;
use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryState;
use Hata\Livewire\Admin\Concerns\HasListExtensions;
use Hata\Livewire\Admin\Concerns\ShowsResourceCluster;
use Hata\Models\Concerns\HasSearchIndex;
use Hata\Panels\Concerns\InteractsWithPanel;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\BulkAction;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\PageWidgets;
use Hata\Support\Content\PublicationStates;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\RecordTree;
use Hata\Support\Resources\ResourceTranslations;
use Hata\Support\Translation\VendorTranslations;
use Hata\Tables\Concerns\InteractsWithTable;
use Hata\Tables\ContentGrid;
use Hata\Tables\TableView;
use Hata\Widgets\Concerns\DrawsPageWidgets;
use Hata\Widgets\HasPageWidgets;
use Hata\Widgets\WidgetGrid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

/**
 * The list of a resource's records: its columns and filters (compiled into the list registries under
 * `resources.<key>`), search when the model is `Searchable`, sorting by a sortable column, and the row and bulk
 * actions registered under `resources.*` (Hata's own Edit and Delete) and `resources.<key>`. Hata's own Delete asks
 * in the page's dialog, which names the record. The page `hata::admin.resources.index` extends it and holds the
 * markup (decision 32). On a translatable resource of a multilingual site, the translation chips under each row's
 * title (`showsTranslations()`; the page reads their groups once, `ResourceTranslations::load()`) and Hata's filter
 * `locale`: the list opens on every language until one is chosen, and the session remembers the choice
 * (`<target>.locale`: `resources.<key>.locale`, `content.<key>.locale`), so the list opens in it again and a new record
 * starts in it. On a publishing resource (a `Publishable` model whose editors set the publication,
 * `publishesInForm()`) the tabs All, Published, Drafts and Scheduled (`tab` in the address), each with its count from
 * one query (`counts()`), Hata's column `status` and its row and bulk actions `publish` and `unpublish`. On a resource
 * with a trash (a `SoftDeletes` model) the tab Trash at the end (`onlyTrashed()`, the newest trashed first), where
 * Hata's column `removal`, its row and bulk `restore` and `force-delete` and "Empty the trash" (`EmptyRecordTrash`)
 * are; Delete then moves a record to the trash, and the list prunes the resource's trash at most once an hour, after
 * the response (`PruneRecordTrash::forResource()`). A resource without either has no tabs and reads nothing of them.
 * On a tree resource (`Resource::treeRelation()`) the rows come in tree order (`RecordTree::sort()`, one query) until a
 * column is sorted, with "Tree order" to go back, and on All, unsearched and unfiltered (the language aside), the
 * first column is indented by depth; Delete moves the subtree to the trash and its dialogs count the records below.
 * A content type's list is this list (`<admin>/content/<key>`, entries under `content.*`); a resource whose
 * `getListRedirectUrl()` gives an address (a block type's) sends there instead.
 * The page's view draws the table with `{{ $this->table }}` (`InteractsWithTable`, the shared renderer of Hata pages):
 * the search, filters, rows with the chips and `recordClasses()`, the bulk bar and the empty state of the tab.
 *
 * @property-read array<string, int> $counts
 * @property-read \Hata\Resources\Resource $resource
 * @property-read LengthAwarePaginator<int, Model> $records
 * @property-read bool $searchable
 * @property-read bool $hasAnyRecords
 * @property-read array<string, bool> $abilities
 * @property-read Model|null $deletingRecord
 * @property-read int $deletingDescendants
 * @property-read TableView $table
 * @property-read list<\Hata\Resources\Resource> $createMembers
 */
abstract class ResourceListPage extends Component implements HasPageWidgets
{
    use DrawsPageWidgets;
    use HasListExtensions {
        confirmRowAction as protected confirmRegisteredRowAction;
        updatedFilters as protected updatedRegisteredFilters;
        bulkActionTexts as protected registeredBulkActionTexts;
    }
    use InteractsWithPanel;
    use InteractsWithTable;
    use ShowsResourceCluster;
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
     * The sort key of a tree's order (no column's).
     */
    public const string TREE_SORT = 'tree';

    /**
     * The tab the list shows: one of `tabs()`, else All.
     */
    #[Url(except: 'all')]
    public string $tab = 'all';

    /**
     * The record the delete dialog asks about.
     */
    #[Locked]
    public int|string|null $deletingId = null;

    public bool $showDeleteModal = false;

    public bool $showEmptyTrashModal = false;

    public function mount(string $resource): void
    {
        $this->resourceKey = $resource;
        // before a list that answers with another address: a user who may not open the list gets 403, not a redirect
        $this->authorizeList();
        $locale = $this->filters['locale'] ?? '';
        $redirect = $this->resource->getListRedirectUrl(array_filter([
            'tab' => $this->tab === 'all' ? '' : $this->tab,
            'q' => $this->search,
            'locale' => is_string($locale) ? $locale : '',
            'sort' => $this->sort,
            'dir' => $this->dir,
        ], fn (string $value): bool => $value !== ''));

        if ($redirect !== null) {
            $this->redirect($redirect);

            return;
        }

        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX);
        $this->tab = $this->knownTab($this->tab);
        $this->openInRememberedLocale();
        $this->rememberLocale();
        $this->pruneTrash();
    }

    public function updatedTab(): void
    {
        $this->tab = $this->knownTab($this->tab);
        $this->selected = [];
        $this->resetPage();
    }

    /**
     * The tabs the list offers, in order: All, Published, Drafts and Scheduled for a publishing resource, and Trash
     * last for one with a trash (All and Trash alone without publishing); none otherwise (the list is then All alone,
     * without a tab bar).
     *
     * @return list<string>
     */
    public function tabs(): array
    {
        $resource = $this->resource;
        $tabs = $resource->publishes() && $resource->publishesInForm() ? ['all', 'published', 'drafts', 'scheduled'] : [];

        if ($resource->trashes()) {
            $tabs = [...($tabs === [] ? ['all'] : $tabs), 'trash'];
        }

        return $tabs;
    }

    /**
     * How many records each tab holds, by tab, in the language and filters the list shows, whatever the search and the
     * filters that narrow the rows only (`TableFilter::$rowsOnly`): one
     * query of a scalar subquery per tab, each over the resource's `getEloquentQuery()`. Empty (and no query) for a
     * list without tabs.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        $tabs = $this->tabs();

        if ($tabs === []) {
            return [];
        }

        $model = $this->resource->newModel();
        $counts = $model->getConnection()->query();

        // `select()` replaces whatever columns the resource's query selects (a `withCount()`), so each is one value.
        foreach ($tabs as $tab) {
            $counts->selectSub($this->applyFilters($this->inTab($this->listBaseQuery(), $tab), rows: false)->reorder()->toBase()->select(new Expression('count(*)')), $tab.'_count');
        }

        $row = (array) $counts->first();
        $result = [];

        foreach ($tabs as $tab) {
            $result[$tab] = (int) ($row[$tab.'_count'] ?? 0);
        }

        return $result;
    }

    public function updatedFilters(): void
    {
        $this->updatedRegisteredFilters();
        $this->rememberLocale();
    }

    #[Computed]
    public function resource(): Resource
    {
        $resources = app(Resources::class);
        $resource = $resources->find($this->resourceKey);

        // a resource the component's panel does not list is not there, nor an unavailable one (`isAvailable()`)
        abort_unless($resource !== null && in_array($this->panelId, $resources->panelsOf($resource), true) && $resource->isAvailable(), 404);

        return $resource;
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
     * One page of records: the resource's base query, the visible columns' eager loads, the filters, the search
     * and the sort. The page query, the count and one query per eager load, whatever the number of rows.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    #[Computed]
    public function records(): LengthAwarePaginator
    {
        $query = $this->recordQuery();
        $select = $this->resource->getTableSelect();

        // a resource that names its list's columns: only those, before the columns' own loads add theirs; one with
        // public pages also reads what its address line needs (`path`, and `locale` when it translates)
        if ($select !== null) {
            $model = $query->getModel();

            if (app(Resources::class)->address($this->resource) !== null) {
                $select = [...$select, 'path', ...($this->resource->isTranslatable() ? ['locale'] : [])];
            }

            $query->select(array_values(array_unique(array_map($model->qualifyColumn(...), [$model->getKeyName(), ...$select]))));
        }

        $query = $this->applyFilters($this->applyColumnLoads($query));
        $term = trim($this->search);

        if ($this->searchable && $term !== '') {
            $query->scopes(['search' => [$term]]);
        }

        [$sort, $direction] = [$this->sortColumn(), $this->sortDirection()];
        $registered = $this->registeredSort($sort);
        $keyName = $query->getModel()->getKeyName();

        if ($sort === self::TREE_SORT && ($tree = RecordTree::for($this->resource)) !== null) {
            /** @var LengthAwarePaginator<int, Model> $records */
            $records = $tree->sort($query, $this->listContext()->locale !== null)->paginate($this->resource->perPage());

            return $this->withTranslations($records);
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

        /** @var LengthAwarePaginator<int, Model> $records */
        $records = $query->paginate($this->resource->perPage());

        return $this->withTranslations($records);
    }

    /**
     * The page's records with their groups' translations read, for the chips (one query).
     *
     * @param  LengthAwarePaginator<int, Model>  $records
     * @return LengthAwarePaginator<int, Model>
     */
    private function withTranslations(LengthAwarePaginator $records): LengthAwarePaginator
    {
        if ($this->showsTranslations()) {
            ResourceTranslations::load($this->resource, $records->getCollection(), $this->listUser());
        }

        return $records;
    }

    /**
     * Whether the rows are indented by depth: in tree order on All, with no search and no filter but the language
     * (the tree of one language is whole), where every record's parent is listed before it.
     */
    public function indentsTree(): bool
    {
        return $this->sortColumn() === self::TREE_SORT && $this->tab === 'all' && trim($this->search) === ''
            && array_diff_key($this->activeListFilters(), ['locale' => true]) === [];
    }

    /**
     * Back to the tree's order from a sorted column.
     */
    public function resetSort(): void
    {
        [$this->sort, $this->dir] = ['', ''];
        $this->selected = [];
        $this->resetPage();
    }

    /**
     * Whether the rows carry the translation chips, one wrapping line under the first column's value (the title), as
     * the content list draws them: a `Translatable` model on a site with more than one content language.
     */
    public function showsTranslations(): bool
    {
        return ResourceTranslations::shown($this->resource);
    }

    /**
     * Whether the resource has any record at all, for the empty state: asked only when the page is empty and the list
     * is unfiltered (no search, filter or language), so the tabs' counts below hold every record.
     */
    #[Computed]
    public function hasAnyRecords(): bool
    {
        // The tabs' counts are read for the page anyway, and All's is every record (the filters are off here).
        if ($this->tabs() !== []) {
            return ($this->counts['all'] ?? 0) + ($this->counts['trash'] ?? 0) > 0;
        }

        return $this->recordQuery()->exists();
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
            $this->tab === 'trash' => '',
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

    /**
     * Clears the search and the filters, but those that persist on clear (`TableFilter::$persistsOnClear`: the Blocks
     * list's Type).
     */
    public function clearFilters(): void
    {
        $this->search = '';
        $this->clearListFilters();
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
     * How many records below the one the delete dialog asks about go to the trash with it (a tree resource's; one
     * query, only while the dialog is open).
     */
    #[Computed]
    public function deletingDescendants(): int
    {
        $record = $this->showDeleteModal ? $this->deletingRecord : null;

        return $record === null || ! $this->resource->trashes() ? 0 : count(RecordTree::for($this->resource)?->descendantKeys($record) ?? []);
    }

    /**
     * Hata's own Delete for good says how many trashed records below the record go with it (a tree resource's).
     */
    protected function rowActionDescription(RowAction $action, Model $record, string $description): string
    {
        $tree = $action->key === 'force-delete' && $action->handler === ForceDeleteRecord::class ? RecordTree::for($this->resource) : null;
        $below = $tree === null ? 0 : count($tree->descendantKeys($record));

        return $below > 0 ? $description.' '.trans_choice('hata::resources.trash.with_descendants', $below) : $description;
    }

    /**
     * Hata's own Delete opens the page's dialog, which names the record; any other action is the registry's.
     */
    public function confirmRowAction(string $key, int|string $id): void
    {
        if (! $this->isOwnDelete($key)) {
            $this->confirmRegisteredRowAction($key, $id);

            return;
        }

        $this->authorizeList();
        $record = $this->findListRecord($id);

        if ($record === null || ! $this->ownedInList($record)) {
            $this->recordGone();

            return;
        }

        abort_unless($this->resource->allows('delete', $this->listUser(), $record), 403);

        $this->deletingId = $id;
        $this->showDeleteModal = true;
        unset($this->deletingRecord, $this->deletingDescendants);
    }

    /**
     * A row action's question names the record by the resource's title.
     */
    protected function listRecordTitle(Model $record): string
    {
        return $this->resource->getRecordTitle($record);
    }

    /**
     * Hata's own bulk Delete on a resource with a trash moves the records there, and its dialog says so.
     *
     * @return array{heading: string, description: string, confirm: string}
     */
    protected function bulkActionTexts(BulkAction $action, int $count): array
    {
        if ($action->key !== 'delete' || ! $this->resource->trashes() || $action->modalDescription !== null) {
            return $this->registeredBulkActionTexts($action, $count);
        }

        return [
            'heading' => trans_choice('hata::resources.trash.move_many_heading', $count),
            'description' => trans_choice('hata::resources.trash.move_many_confirm', (int) config('hata.content.trash_days')),
            'confirm' => (string) __('hata::resources.trash.move'),
        ];
    }

    /**
     * Deletes one record of the list, as the delete dialog confirms it, through the row action `delete` as the
     * registries hold it: 404 when it is removed, 403 when it (or the resource) does not allow the record, a danger
     * toast when the record is gone or other records still refer to it.
     */
    public function deleteRecord(int|string $id): void
    {
        $this->authorizeList();
        $action = $this->rowActionNamed('delete');
        $record = $this->recordFor($action, $id);

        if ($record === null) {
            $this->closeDeleteModal();

            return;
        }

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

    /**
     * How many records "Empty the trash" deletes: what the Trash tab shows with its filters (the language included),
     * not the search, which hides the button, nor a filter that narrows the rows only.
     */
    public function trashCount(): int
    {
        $resource = $this->resource;

        if (! $resource->trashes()) {
            return 0;
        }

        // a group's: what `EmptyRecordTrash` empties, the trash of the members the user sees and may delete from
        return $this->applyFilters(RecordTrash::only($resource instanceof ResourceGroup ? $resource->membersQuery($resource->trashMembers($this->listUser())) : $resource->recordQuery()), rows: false)->count();
    }

    /**
     * Whether the Trash tab offers "Empty the trash": for a user with `delete` (on a group's list, on a member it lists:
     * `ResourceGroup::emptiedMembers()`), while the tab holds records with its filters and nothing is searched (the
     * search narrows the rows shown, not what is emptied).
     */
    public function canEmptyTrash(): bool
    {
        return $this->tab === 'trash' && $this->abilities['delete'] && $this->emptiesSomething() && trim($this->search) === '' && ($this->counts['trash'] ?? 0) > 0;
    }

    /**
     * Whether "Empty the trash" reaches any member: always for a resource, for a group while a member it lists may be
     * emptied by the user. No query.
     */
    private function emptiesSomething(): bool
    {
        $resource = $this->resource;

        return ! $resource instanceof ResourceGroup || $resource->emptiedMembers($this->listUser(), $this->filters) !== [];
    }

    /**
     * Asks before the trash is emptied (403 without `delete`, 404 without a trash).
     */
    public function confirmEmptyTrash(): void
    {
        $this->authorizeList();

        // Not while searching: the search narrows the rows shown, not what is emptied (the button is hidden then).
        abort_unless($this->resource->trashes() && $this->tab === 'trash' && trim($this->search) === '', 404);
        abort_unless($this->resource->allows('delete', $this->listUser()) && $this->emptiesSomething(), 403);

        $this->showEmptyTrashModal = true;
    }

    /**
     * Deletes for good every record in the resource's trash (`EmptyRecordTrash`).
     */
    public function emptyTrash(EmptyRecordTrash $emptyTrash): void
    {
        $this->authorizeList();

        // Not while searching: the search narrows the rows shown, not what is emptied (the button is hidden then).
        abort_unless($this->resource->trashes() && $this->tab === 'trash' && trim($this->search) === '', 404);
        abort_unless($this->resource->allows('delete', $this->listUser()) && $this->emptiesSomething(), 403);

        $removed = $emptyTrash->handle($this->listUser(), $this->resource, fn (Builder $query) => $this->applyFilters($query, rows: false));

        $this->showEmptyTrashModal = false;
        $this->selected = [];
        $this->forgetList();

        Flux::toast(variant: 'success', text: trans_choice('hata::resources.trash.deleted_many', $removed));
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

        return new ListContext($resource->target(), $resource->contentType(), $this->tab, $types, resource: $resource, locale: $shown ? $locale : null);
    }

    /**
     * A group's create control (`ResourceGroup::createActions()`): the members the user may create, the one the list
     * is narrowed to (`listedMembers()`) first; empty for any other resource, whose list has its own create button.
     *
     * @return list<\Hata\Resources\Resource>
     */
    #[Computed]
    public function createMembers(): array
    {
        $resource = $this->resource;

        if (! $resource instanceof ResourceGroup) {
            return [];
        }

        $user = $this->listUser();
        $members = $resource->createActions($user);
        $listed = $resource->listedMembers($user, $this->filters);

        if (count($listed) !== 1) {
            return $members;
        }

        usort($members, fn (Resource $a, Resource $b): int => ($b === $listed[0]) <=> ($a === $listed[0]));

        return $members;
    }

    /**
     * The member a group's list is narrowed to (`listedMembers()` holds one of several), else null.
     */
    public function narrowedMember(): ?Resource
    {
        $resource = $this->resource;

        if (! $resource instanceof ResourceGroup) {
            return null;
        }

        $user = $this->listUser();
        $listed = $resource->listedMembers($user, $this->filters);

        return count($listed) === 1 && count($resource->allowedMembers('view', $user)) > 1 ? $listed[0] : null;
    }

    /**
     * The resource's base query (its scopes) in the list's tab: what the list and its actions may reach.
     *
     * @return Builder<Model>
     */
    protected function recordQuery(): Builder
    {
        return $this->inTab($this->listBaseQuery(), $this->tab);
    }

    /**
     * The resource's base query (`recordQuery()`); a group's only over the members the user may view
     * (`allowedMembers('view')`, asked once per request), so its rows, counts, actions and bulk scope never reach the
     * records of a member the user may not see. No query of its own.
     *
     * @return Builder<Model>
     */
    private function listBaseQuery(): Builder
    {
        $resource = $this->resource;

        return $resource instanceof ResourceGroup ? $resource->membersQuery($resource->allowedMembers('view', $this->listUser())) : $resource->recordQuery();
    }

    /**
     * The query narrowed to the records of a tab (All: as it is).
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected function inTab(Builder $query, string $tab): Builder
    {
        if ($tab === 'trash') {
            return $this->resource->trashes() ? RecordTrash::only($query) : $query;
        }

        $state = match ($tab) {
            'published' => EntryState::Published,
            'drafts' => EntryState::Draft,
            'scheduled' => EntryState::Scheduled,
            default => null,
        };

        return $state === null || ! $this->resource->publishes() || ! $this->resource->publishesInForm() ? $query : PublicationStates::apply($query, $state, $query->getModel()->getTable());
    }

    /**
     * The tab, when the list offers it; else All.
     */
    private function knownTab(string $tab): string
    {
        return in_array($tab, $this->tabs(), true) ? $tab : 'all';
    }

    protected function forgetList(): void
    {
        unset($this->records, $this->hasAnyRecords, $this->deletingRecord, $this->deletingDescendants, $this->counts);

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
     * The grids of the list's header and footer widgets (the resource's `getHeaderWidgets()`, `getFooterWidgets()` and
     * a module's, under the resource's target), each null when it draws none, each widget told the active filters as
     * `tableFilters`. Code only, no query.
     *
     * @return array{0: WidgetGrid|null, 1: WidgetGrid|null}
     */
    protected function widgetGrids(): array
    {
        $resource = $this->resource;

        return app(PageWidgets::class)->grids(
            $this->listUser(),
            $resource->target(),
            $resource->getHeaderWidgets(),
            $resource->getFooterWidgets(),
            $resource->getHeaderWidgetsColumns(),
            $resource->getFooterWidgetsColumns(),
            fn (): array => ['tableFilters' => $this->activeListFilters()],
        );
    }

    /**
     * `$this->table` (`InteractsWithTable`); every other property as Livewire serves it.
     *
     * @param  string  $property
     */
    public function __get($property): mixed
    {
        return $property === 'table' ? $this->tableView() : parent::__get($property);
    }

    /**
     * The list's table: the columns (`resources.<key>`), this request's records, the sort, the search, the checkboxes
     * when there are bulk actions, the translation chips, "Empty the trash" and `recordClasses()`; its empty state
     * tells an empty Trash tab, a resource without records, a tab whose records are in another, and a search or filter
     * that hides them apart (whether the resource has any record is asked only then).
     */
    protected function makeTableView(): TableView
    {
        $resource = $this->resource;
        $records = $this->records;
        $filtered = $this->isFiltered();
        $nothingYet = $records->isEmpty() && ! $filtered && ! $this->hasAnyRecords;
        $emptyTab = $records->isEmpty() && ! $filtered && ! $nothingYet && $this->tab !== 'all';
        $emptyTrashTab = $this->tab === 'trash' && $records->isEmpty() && ! $filtered;

        [$emptyIcon, $emptyHeading, $emptyText] = match (true) {
            $emptyTrashTab => ['trash', __('hata::resources.trash.empty_state.title'), trans_choice('hata::resources.trash.empty_state.description', (int) config('hata.content.trash_days'))],
            $nothingYet => [$resource->emptyStateIcon() ?? $resource->navigationIcon(), VendorTranslations::label($resource->emptyStateHeading() ?? 'hata::resources.list.empty.title'), VendorTranslations::label($resource->emptyStateDescription() ?? 'hata::resources.list.empty.description')],
            $emptyTab => [$resource->navigationIcon(), __('hata::resources.list.empty_tab.title'), __('hata::resources.list.empty_tab.description')],
            default => ['magnifying-glass', __('hata::resources.list.no_results.title'), __('hata::resources.list.no_results.description')],
        };

        return new TableView(
            columns: $this->listColumns,
            records: $records,
            context: $this->listContext(),
            sortBy: $this->sortColumn(),
            direction: $this->sortDirection(),
            emptyHeading: (string) $emptyHeading,
            emptyText: (string) $emptyText,
            emptyIcon: $emptyIcon,
            selectable: $this->listBulkActions !== [],
            searchable: $this->searchable,
            rowUrl: $this->rowUrl(),
            rowLabel: $resource->getRecordTitle(...),
            rowBelow: $this->showsTranslations() ? 'hata::partials.admin.resources.translations-cell' : null,
            filtered: $filtered,
            emptyTrash: $this->canEmptyTrash(),
            recordClasses: $resource->recordClasses(),
            grid: ContentGrid::for($resource),
            layout: app(Resources::class)->layout($resource->key()),
            depths: $this->indentsTree() ? RecordTree::for($resource)?->depths($records->getCollection()) : null,
            treeOrder: $resource->treeRelation() !== null && $this->tab !== 'trash' && $this->sortColumn() !== self::TREE_SORT,
            // a group's list with no record yet offers its create control there too
            emptyActions: $nothingYet && $this->createMembers !== [] ? new HtmlString(view('hata::partials.admin.resources.group-create', [
                'members' => $this->createMembers,
                'group' => $resource,
                'narrowed' => $this->narrowedMember(),
                'size' => 'sm',
            ])->render()) : null,
        );
    }

    /**
     * The address the first column links to: the record's edit page, once that page exists and for a user it opens
     * for (`view` on the record, as the edit page checks), so a user who may only create gets no link to a 403. On a
     * group's list, the edit page of the record's member.
     *
     * @return Closure(Model): ?string
     */
    protected function rowUrl(): Closure
    {
        $resource = $this->resource;
        $user = $this->listUser();

        if ($resource instanceof ResourceGroup) {
            // a group's row leads to its member's edit page (a method call per row, no query)
            return function (Model $record) use ($resource, $user): ?string {
                $member = $resource->memberFor($record);

                return $member !== null && $member->hasPage('edit') && $member->allows('view', $user, $record)
                    ? $member->getUrl('edit', ['record' => $record->getKey()])
                    : null;
            };
        }

        $exists = $resource->hasPage('edit');

        return fn (Model $record): ?string => $exists && $resource->allows('view', $user, $record)
            ? $resource->getUrl('edit', ['record' => $record->getKey()])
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
     * Opens the list in the language chosen last (the session's, `localeSessionKey()`) when the address names none;
     * every language until one is chosen.
     */
    private function openInRememberedLocale(): void
    {
        if (array_key_exists('locale', $this->filters) || ! ResourceTranslations::shown($this->resource)) {
            return;
        }

        $remembered = session($this->resource->localeSessionKey());

        if (is_string($remembered) && $remembered !== '') {
            $this->filters['locale'] = $remembered;
        }
    }

    /**
     * Keeps the language filter's value (empty for every language) in the session, so the list opens in it again and
     * a new record starts in it.
     */
    private function rememberLocale(): void
    {
        if (! ResourceTranslations::shown($this->resource)) {
            return;
        }

        $locale = $this->activeListFilters()['locale'] ?? '';
        session()->put($this->resource->localeSessionKey(), $locale);
    }

    /**
     * Deletes for good what the resource's trash has kept longer than `trash_days`, at most once an hour and after
     * the response is sent, so no cron is needed.
     */
    private function pruneTrash(): void
    {
        $resource = $this->resource;

        $key = 'resources.prune_trash.'.$resource->key();

        if (! $resource->trashes() || ! Cache::add($key, true, now()->addHour())) {
            return;
        }

        defer(function () use ($resource): void {
            try {
                app(PruneRecordTrash::class)->forResource($resource);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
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
