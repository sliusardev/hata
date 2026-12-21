<?php

namespace Hata\Livewire\Admin\Concerns;

use Closure;
use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\BulkAction;
use Hata\Actions\Concerns\InteractsWithActions;
use Hata\Notifications\Notification;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Admin\Lists\TableFilters;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * What an admin list page takes from the registries: the columns the signed-in user sees, their eager loads and
 * their sorts, and the filters; and its actions, run by the one runner (`InteractsWithActions`): the record, bulk
 * and toolbar placements of its table (`listActions()`), their records found through `recordQuery()`. The page names
 * its target in `listContext()`.
 *
 * @property-read list<TableColumn> $listColumns
 * @property-read list<TableFilter> $listFilters
 * @property-read array<string, array<array-key, string>> $listFilterOptions
 */
trait HasListExtensions
{
    use InteractsWithActions;

    /**
     * The chosen value of each registered filter, by key (`?filter[key]=value`).
     *
     * @var array<string, mixed>
     */
    #[Url(as: 'filter', except: [])]
    public array $filters = [];

    /**
     * The ids of the rows picked with the checkboxes (strings, as the checkboxes send them; a crafted request may send
     * anything, which `selectedIds()` drops). Cleared whenever the rows change; a bulk action gets only those that are
     * records of the list's view.
     *
     * @var array<array-key, mixed>
     */
    public array $selected = [];

    abstract protected function listContext(): ListContext;

    /**
     * The list's own query for one record: everything that scopes the list for the current view (the type, the
     * language filter, the tab; the users list, all users), and nothing that only narrows it (search, filters). It is
     * the security boundary of its actions: an id outside it runs nothing (a danger toast, `actionRecordGone()`).
     *
     * @return Builder<*>
     */
    abstract protected function recordQuery(): Builder;

    /**
     * Drops what the page cached, after an action changed records.
     */
    abstract protected function forgetList(): void;

    /**
     * Checks again what the page's `mount()` checks (the list is there and the user may open it): run before a
     * registered action, so a user who lost the list's permission while the page was open cannot act from it.
     */
    abstract protected function authorizeList(): void;

    /**
     * @return list<TableColumn>
     */
    #[Computed]
    public function listColumns(): array
    {
        return app(TableColumns::class)->for(Auth::user(), $this->listContext());
    }

    /**
     * Adds every visible column's eager loads to the page's query, once.
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    protected function applyColumnLoads(Builder $query): Builder
    {
        foreach ($this->listColumns as $column) {
            if ($column->with instanceof Closure) {
                ($column->with)($query);
            } elseif ($column->with !== []) {
                $query->with($column->with);
            }
        }

        return $query;
    }

    /**
     * The sort of a visible, sortable column, or null.
     */
    protected function registeredSort(string $key): ?Closure
    {
        foreach ($this->listColumns as $column) {
            if ($column->key === $key) {
                return $column->sort;
            }
        }

        return null;
    }

    /**
     * @return list<TableFilter>
     */
    #[Computed]
    public function listFilters(): array
    {
        return app(TableFilters::class)->for(Auth::user(), $this->listContext());
    }

    /**
     * The options of every visible filter, by filter key; each filter's closure runs once per render.
     *
     * @return array<string, array<array-key, string>>
     */
    #[Computed]
    public function listFilterOptions(): array
    {
        $context = $this->listContext();
        $options = [];

        foreach ($this->listFilters as $filter) {
            $options[$filter->key] = ($filter->options)($context);
        }

        return $options;
    }

    /**
     * The value of every visible filter that holds one of its options, by filter key. The one rule for what narrows
     * the list: `applyFilters()` applies these, and only these make the list filtered (`hasListFilterValue()`), so a
     * forged, unknown or hidden key, or a value that is not an option, counts for nothing.
     *
     * @return array<string, string>
     */
    protected function activeListFilters(): array
    {
        $active = [];

        foreach ($this->listFilters as $filter) {
            $value = $this->filters[$filter->key] ?? '';

            if (is_string($value) && $value !== '' && array_key_exists($value, $this->listFilterOptions[$filter->key])) {
                $active[$filter->key] = $value;
            }
        }

        return $active;
    }

    /**
     * Narrows the page's query by every visible filter whose value is one of its options; with `$rows` false, not by
     * those that narrow the rows shown only (`TableFilter::$rowsOnly`: for the tabs' counts and "Empty the trash").
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    protected function applyFilters(Builder $query, bool $rows = true): Builder
    {
        $filters = [];

        foreach ($this->listFilters as $filter) {
            $filters[$filter->key] = $filter;
        }

        foreach ($this->activeListFilters() as $key => $value) {
            if ($rows || ! $filters[$key]->rowsOnly) {
                ($filters[$key]->apply)($query, $value);
            }
        }

        return $query;
    }

    /**
     * Whether a registered filter narrows the list (see `activeListFilters()`); one that persists on clear
     * (`TableFilter::$persistsOnClear`) says what the list is about, so it does not count.
     */
    protected function hasListFilterValue(): bool
    {
        $active = $this->activeListFilters();

        return array_any($this->listFilters, fn (TableFilter $filter): bool => ! $filter->persistsOnClear && isset($active[$filter->key]));
    }

    /**
     * Clears the registered filters' values, but those of the filters that persist on clear
     * (`TableFilter::$persistsOnClear`).
     */
    protected function clearListFilters(): void
    {
        $kept = [];

        foreach ($this->listFilters as $filter) {
            if ($filter->persistsOnClear && array_key_exists($filter->key, $this->filters)) {
                $kept[$filter->key] = $this->filters[$filter->key];
            }
        }

        $this->filters = $kept;
    }

    public function updatedFilters(): void
    {
        $this->selected = [];
        $this->resetPage();
    }

    /**
     * The actions of one of the list's placements (`record`, `bulk`, `toolbar`), compiled by `ActionList::compile()`:
     * the list's built-ins, the owner's map, then the registries of its target. Asked once per request.
     *
     * @return list<Action|ActionGroup>
     */
    abstract protected function listActions(string $placement): array;

    /**
     * The actions of the component's other placements (a page's `header`): none by default.
     *
     * @param  array<string, mixed>  $context
     * @return list<Action|ActionGroup>
     */
    protected function otherPlacementActions(string $placement, array $context): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<Action|ActionGroup>
     */
    protected function placementActions(string $placement, array $context): array
    {
        if (in_array($placement, ['record', 'bulk', 'toolbar'], true)) {
            return ($context['table'] ?? 'main') === 'main' ? $this->listActions($placement) : [];
        }

        return $this->otherPlacementActions($placement, $context);
    }

    /**
     * The context of a placement of the list: where its buttons send the runner back to.
     *
     * @return array<string, mixed>
     */
    public function listActionContext(string $placement, ?Model $record = null): array
    {
        return ['placement' => $placement, 'table' => 'main', ...($record !== null ? ['record' => $record->getKey()] : [])];
    }

    /**
     * Whether the list has record actions at all (the "⋮" column: the code's list, a row's own checks come per row),
     * and bulk actions the user may run in this view (the checkboxes and the bar: their checks need no row).
     */
    public function listHasActions(string $placement): bool
    {
        $context = $this->listActionContext($placement);

        return $placement === 'bulk'
            ? $this->visibleActionsIn('bulk', $context) !== []
            : ! $this->actionsIn($placement, $context)->isEmpty();
    }

    /**
     * A record's actions as its row or card draws them: the inline ones (`button()`, `link()`, `iconButton()`) and the
     * groups, and those of its "⋮" menu; each the user may see for the record, given it.
     *
     * @return array{inline: list<Action|ActionGroup>, menu: list<Action>}
     */
    public function listRecordActions(Model $record): array
    {
        $parts = ['inline' => [], 'menu' => []];

        foreach ($this->visibleActionsIn('record', $this->listActionContext('record', $record), $record) as $item) {
            if ($item instanceof ActionGroup || $item->getView() !== null) {
                $parts['inline'][] = $item;
            } else {
                $parts['menu'][] = $item;
            }
        }

        return $parts;
    }

    /**
     * The list's actions are told its context (the target, the tab, the trash).
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionListContext(array $context): ?ListContext
    {
        return in_array($context['placement'] ?? null, ['record', 'bulk', 'toolbar'], true) ? $this->listContext() : null;
    }

    /**
     * A row's record, through the list's own query (`recordQuery()`): a key outside it, or of a record a group's list
     * no longer owns, is a record that is gone.
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionRecord(array $context): ?Model
    {
        if (! array_key_exists('record', $context)) {
            return null;
        }

        abort_unless(($context['placement'] ?? null) === 'record', 404);

        $key = $context['record'];
        $record = is_int($key) || is_string($key) ? $this->findListRecord($key) : null;

        return $record !== null && $this->ownedInList($record) ? $record : null;
    }

    /**
     * The selected records, read again through `recordQuery()` (an id outside the view is dropped, never handed
     * over); with `fetchSelectedRecords(false)` models holding their keys only, unread.
     *
     * @param  array<string, mixed>  $context
     * @return EloquentCollection<int, Model>
     */
    protected function actionRecords(BulkAction $action, array $context): EloquentCollection
    {
        $ids = $this->selectedIds();
        $query = $this->recordQuery();

        if ($ids === []) {
            return $query->getModel()->newCollection();
        }

        if (! $action->shouldFetchSelectedRecords()) {
            $keys = $query->whereKey($ids)->pluck($query->getModel()->getQualifiedKeyName())->all();

            return $query->getModel()->newCollection(array_map(fn (mixed $key): Model => $query->getModel()->newInstance()->setAttribute($query->getModel()->getKeyName(), $key), $keys));
        }

        return $query->whereKey($ids)->get();
    }

    /**
     * The record an action was asked for is no longer in the list (deleted, moved out of the view by someone else):
     * a danger toast and the list read again, never an error page.
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionRecordGone(array $context): void
    {
        Notification::make()->title(__('hata::common.actions.record_gone'))->danger()->send();

        $this->forgetList();
    }

    protected function authorizeActions(): void
    {
        $this->authorizeList();
    }

    /**
     * After an action ran: the list is read again; a bulk action that asks for it clears the selection.
     *
     * @param  array<string, mixed>  $context
     */
    protected function afterActionCalled(Action $action, array $context): void
    {
        if ($action instanceof BulkAction && $action->shouldDeselectRecordsAfterCompletion()) {
            $this->selected = [];
        }

        $this->forgetList();
    }

    /**
     * What a record's action names it by (`:title` in a modal's text): its `title` or `name`, else its key. A list
     * with a title of its own (a resource's `getRecordTitle()`) says so.
     */
    public function listRecordTitle(Model $record): string
    {
        foreach (['title', 'name'] as $attribute) {
            $value = $record->getAttribute($attribute);

            if (is_scalar($value) && (string) $value !== '') {
                return (string) $value;
            }
        }

        return '#'.$record->getKey();
    }

    /**
     * The selected keys as the model keys them: positive integers for an integer key, else non-empty strings (a ULID,
     * a UUID); anything else the browser sent is dropped. More than `BulkAction::MAX_RECORDS` (more than any page of the
     * list, a crafted request) is refused with a 422 before any query.
     *
     * @return list<int|string>
     */
    protected function selectedIds(): array
    {
        abort_if(count($this->selected) > BulkAction::MAX_RECORDS, 422);

        $integer = in_array($this->recordQuery()->getModel()->getKeyType(), ['int', 'integer'], true);
        $ids = [];

        foreach ($this->selected as $id) {
            if ($integer) {
                $id = filter_var($id, FILTER_VALIDATE_INT);

                if (is_int($id) && $id > 0) {
                    $ids[] = $id;
                }
            } elseif ((is_string($id) || is_int($id)) && $id !== '' && strlen((string) $id) <= 255) {
                $ids[] = (string) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * One record of the list by its key (an int, or a string: a code, a ULID), within `recordQuery()`; null when it is
     * not there (also when the key cannot be one of the model's: `keyFits()`).
     */
    protected function findListRecord(int|string $key): ?Model
    {
        $query = $this->recordQuery();

        return static::keyFits($query->getModel(), $key) ? $query->whereKey($key)->first() : null;
    }

    /**
     * Whether a key the browser sent can be one of the model's: a model with an integer key takes an integer (or its
     * digits) only, so a forged text never reaches the database, where PostgreSQL refuses it with an error.
     */
    protected static function keyFits(Model $model, int|string $key): bool
    {
        return is_int($key)
            || ! in_array($model->getKeyType(), ['int', 'integer'], true)
            || filter_var($key, FILTER_VALIDATE_INT) !== false;
    }

    /**
     * Whether a resource owns the record on this list (`Resource::recordResource()`: always on a resource's own list,
     * the record's member on a group's); a list without a resource owns its records. A method call, no query.
     */
    protected function ownedInList(Model $record): bool
    {
        try {
            $this->listContext()->resource?->recordResource($record);
        } catch (AuthorizationException) {
            return false;
        }

        return true;
    }
}
