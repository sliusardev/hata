<?php

namespace Hata\Livewire\Admin\Concerns;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Notifications\Notification;
use Hata\Support\Admin\Lists\BulkAction;
use Hata\Support\Admin\Lists\BulkActions;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\RowActions;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Admin\Lists\TableFilters;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * What an admin list page takes from the registries: the columns the signed-in user sees, their eager loads and
 * their sorts, and the filters. The page names its target in `listContext()`.
 *
 * @property-read list<TableColumn> $listColumns
 * @property-read list<TableFilter> $listFilters
 * @property-read array<string, array<array-key, string>> $listFilterOptions
 * @property-read list<RowAction> $listRowActions
 * @property-read RowAction|null $pendingRowAction
 * @property-read list<BulkAction> $listBulkActions
 * @property-read BulkAction|null $pendingBulkAction
 * @property-read array{heading: string, description: string, confirm: string} $rowActionDialog
 * @property-read array{heading: string, description: string, confirm: string} $bulkActionDialog
 */
trait HasListExtensions
{
    /**
     * The chosen value of each registered filter, by key (`?filter[key]=value`).
     *
     * @var array<string, mixed>
     */
    #[Url(as: 'filter', except: [])]
    public array $filters = [];

    /**
     * The action a dialog waits for a confirmation of, and the record it was opened for.
     */
    #[Locked]
    public ?string $rowActionKey = null;

    #[Locked]
    public int|string|null $rowActionId = null;

    public bool $showRowActionModal = false;

    /**
     * The ids of the rows picked with the checkboxes (strings, as the checkboxes send them; a crafted request may send
     * anything, which `selectedIds()` drops). Cleared whenever the rows change; a bulk action gets only those that are
     * records of the list's view.
     *
     * @var array<array-key, mixed>
     */
    public array $selected = [];

    /**
     * The bulk action a dialog waits for a confirmation of.
     */
    #[Locked]
    public ?string $bulkActionKey = null;

    public bool $showBulkActionModal = false;

    abstract protected function listContext(): ListContext;

    /**
     * The list's own query for one record: everything that scopes the list for the current view (the type, the
     * language filter, the tab; the users list, all users), and nothing that only narrows it (search, filters). It is
     * the security boundary of `runRowAction()`: an id outside it runs nothing (a danger toast, `recordGone()`).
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
     * The registered row actions this list shows in its tab, for the signed-in user (a record's own check is
     * `RowAction::allows()`).
     *
     * @return list<RowAction>
     */
    #[Computed]
    public function listRowActions(): array
    {
        return app(RowActions::class)->for(Auth::user(), $this->listContext());
    }

    /**
     * The action the confirmation dialog is open for.
     */
    #[Computed]
    public function pendingRowAction(): ?RowAction
    {
        foreach ($this->listRowActions as $action) {
            if ($action->key === $this->rowActionKey && ! $action->isLink()) {
                return $action;
            }
        }

        return null;
    }

    /**
     * Opens the shared dialog when the action asks for a confirmation, else runs it. The record is checked first
     * either way, so the dialog never opens for a record outside the view (a danger toast) or one the user may not
     * act on (403).
     */
    public function confirmRowAction(string $key, int|string $id): void
    {
        $this->authorizeList();
        $action = $this->rowActionNamed($key);

        if (! $action->isConfirmationRequired()) {
            $this->runRowAction($key, $id);

            return;
        }

        if ($this->recordFor($action, $id) === null) {
            return;
        }

        $this->rowActionKey = $key;
        $this->rowActionId = $id;
        $this->showRowActionModal = true;
    }

    /**
     * The texts of the open row action's dialog: `modalHeading` (else the action's label) as heading,
     * `modalSubmitActionLabel` (else the label) as button, and its question (`modalDescription`: a closure given the
     * record, or a text with `:title`, the record's `listRecordTitle()`; else a general one). One query, only while
     * the dialog is open.
     *
     * @return array{heading: string, description: string, confirm: string}
     */
    #[Computed]
    public function rowActionDialog(): array
    {
        $action = $this->pendingRowAction;

        if ($action === null || $this->rowActionId === null) {
            return ['heading' => '', 'description' => '', 'confirm' => ''];
        }

        $record = $this->findListRecord($this->rowActionId);
        $label = VendorTranslations::label($action->label);
        $description = $action->modalDescription;

        $text = $description instanceof Closure
            ? ($record !== null ? (string) $action->bound($description, $this)($record) : '')
            : VendorTranslations::label($description ?? 'hata::common.actions.confirm_run', ['title' => $record !== null ? $this->listRecordTitle($record) : '']);

        return [
            'heading' => $action->modalHeading !== null ? VendorTranslations::label($action->modalHeading) : $label,
            'description' => $record !== null ? $this->rowActionDescription($action, $record, $text) : $text,
            'confirm' => $action->modalSubmitActionLabel !== null ? VendorTranslations::label($action->modalSubmitActionLabel) : $label,
        ];
    }

    /**
     * The question of a row action's dialog as the list words it: as given, unless the list adds to one of its own
     * actions (a tree resource's Delete for good counts the records below).
     */
    protected function rowActionDescription(RowAction $action, Model $record, string $description): string
    {
        return $description;
    }

    /**
     * The texts of the open bulk action's dialog (`bulkActionTexts()`).
     *
     * @return array{heading: string, description: string, confirm: string}
     */
    #[Computed]
    public function bulkActionDialog(): array
    {
        $action = $this->pendingBulkAction;

        return $action === null
            ? ['heading' => '', 'description' => '', 'confirm' => '']
            : $this->bulkActionTexts($action, count($this->selectedIds()));
    }

    /**
     * What a row action's question names a record by (`:title`): its `title` or `name`, else its key. A list with a
     * title of its own (a resource's `getRecordTitle()`) says so.
     */
    protected function listRecordTitle(Model $record): string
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
     * A bulk action's dialog: its label as heading and button, its question (`modalDescription`, else a general one
     * counting the selected records). A list may word one of its own actions (a resource's Delete into its trash).
     *
     * @return array{heading: string, description: string, confirm: string}
     */
    protected function bulkActionTexts(BulkAction $action, int $count): array
    {
        $label = (string) __($action->label);

        return [
            'heading' => $label,
            'description' => $action->modalDescription !== null ? (string) __($action->modalDescription) : trans_choice('hata::common.bulk.confirm', $count),
            'confirm' => $label,
        ];
    }

    /**
     * Runs what the dialog was opened for.
     */
    public function runPendingRowAction(): void
    {
        abort_if($this->rowActionKey === null || $this->rowActionId === null, 404);

        $this->runRowAction($this->rowActionKey, $this->rowActionId);
    }

    /**
     * Runs a handler or closure action on one record: the action must be visible in this list for this user (404),
     * the record must be in `recordQuery()` (else a danger toast: it is gone), and the action must allow it (403),
     * all before the handler is resolved. A closure declared on a page runs with `$this` this live page
     * (`RowAction::bound()`).
     */
    public function runRowAction(string $key, int|string $id): void
    {
        $this->authorizeList();
        $action = $this->rowActionNamed($key);
        $user = $this->rowActionUser();
        $record = $this->recordFor($action, $id);

        if ($record === null) {
            return;
        }

        $context = $this->listContext();
        $closure = $action->action;

        $this->runHandler($closure !== null
            ? fn (): mixed => $action->bound($closure, $this)($record, $user, $context)
            : fn (): mixed => app((string) $action->handler)($record, $user, $context));

        $this->closeRowAction();
        $this->forgetList();
    }

    /**
     * The record an action was asked for is no longer in the list (deleted, moved out of the view by someone else):
     * a danger toast, the dialog closed and the list read again, never an error page.
     */
    protected function recordGone(): void
    {
        Notification::make()->title(__('hata::common.actions.record_gone'))->danger()->send();

        $this->closeRowAction();
        $this->forgetList();
    }

    private function closeRowAction(): void
    {
        $this->showRowActionModal = false;
        $this->rowActionKey = null;
        $this->rowActionId = null;
        unset($this->pendingRowAction);
    }

    /**
     * Forgets the pending action when its dialog closes (Cancel included), so a stale key never outlives it.
     */
    public function updatedShowRowActionModal(bool $open): void
    {
        if (! $open) {
            $this->closeRowAction();
        }
    }

    /**
     * The registered bulk actions this list shows in its tab, for the signed-in user. When there are none, the list
     * draws no checkboxes and no bar of its own.
     *
     * @return list<BulkAction>
     */
    #[Computed]
    public function listBulkActions(): array
    {
        return app(BulkActions::class)->for(Auth::user(), $this->listContext());
    }

    /**
     * The bulk action the confirmation dialog is open for.
     */
    #[Computed]
    public function pendingBulkAction(): ?BulkAction
    {
        foreach ($this->listBulkActions as $action) {
            if ($action->key === $this->bulkActionKey) {
                return $action;
            }
        }

        return null;
    }

    /**
     * Opens the shared dialog when the action asks first (`requiresConfirmation()` or `danger`), else runs it.
     */
    public function confirmBulkAction(string $key): void
    {
        $this->authorizeList();
        $action = $this->bulkActionNamed($key);

        if (! $action->isConfirmationRequired()) {
            $this->runBulkAction($key);

            return;
        }

        $this->bulkActionKey = $key;
        $this->showBulkActionModal = true;
    }

    /**
     * Runs what the dialog was opened for.
     */
    public function runPendingBulkAction(): void
    {
        abort_if($this->bulkActionKey === null, 404);

        $this->runBulkAction($this->bulkActionKey);
    }

    /**
     * Runs a bulk action once, on the selected records: the action must be visible in this list for this user (404),
     * and the records are loaded through `recordQuery()`, so an id outside the view is dropped, never handed over.
     */
    public function runBulkAction(string $key): void
    {
        $this->authorizeList();
        $action = $this->bulkActionNamed($key);
        $user = $this->rowActionUser();
        $ids = $this->selectedIds();

        $records = $ids === [] ? $this->recordQuery()->getModel()->newCollection() : $this->recordQuery()->whereKey($ids)->get();

        $this->closeBulkAction();
        $this->selected = [];

        if ($records->isEmpty()) {
            return;
        }

        $context = $this->listContext();
        $closure = $action->action;

        $this->runHandler($closure !== null
            ? fn (): mixed => $closure($records, $user, $context)
            : fn (): mixed => app((string) $action->handler)($records, $user, $context));

        $this->forgetList();
    }

    /**
     * Forgets the pending bulk action when its dialog closes (Cancel included).
     */
    public function updatedShowBulkActionModal(bool $open): void
    {
        if (! $open) {
            $this->closeBulkAction();
        }
    }

    /**
     * The selected keys as the model keys them: positive integers for an integer key, else non-empty strings (a ULID,
     * a UUID); anything else the browser sent is dropped.
     *
     * @return list<int|string>
     */
    protected function selectedIds(): array
    {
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
     * Calls a row or bulk handler: the text it returns is a success toast, a `RedirectResponse` is followed (with
     * `wire:navigate`); a refusal (`ProtectedActionException`) or a `ValidationException` it throws is a danger toast
     * with its message, as Hata's own list actions show one.
     *
     * @param  Closure(): mixed  $handler
     */
    private function runHandler(Closure $handler): void
    {
        try {
            $message = $handler();
        } catch (ProtectedActionException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        } catch (ValidationException $exception) {
            $first = collect($exception->errors())->flatten()->first();

            Notification::make()->title(is_string($first) ? $first : $exception->getMessage())->danger()->send();

            return;
        }

        if ($message instanceof RedirectResponse) {
            $this->redirect($message->getTargetUrl(), navigate: true);

            return;
        }

        if (is_string($message) && $message !== '') {
            Notification::make()->title($message)->success()->send();
        }
    }

    private function closeBulkAction(): void
    {
        $this->showBulkActionModal = false;
        $this->bulkActionKey = null;
        unset($this->pendingBulkAction);
    }

    private function bulkActionNamed(string $key): BulkAction
    {
        foreach ($this->listBulkActions as $action) {
            if ($action->key === $key) {
                return $action;
            }
        }

        abort(404);
    }

    private function rowActionNamed(string $key): RowAction
    {
        foreach ($this->listRowActions as $action) {
            if ($action->key === $key && ! $action->isLink()) {
                return $action;
            }
        }

        abort(404);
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
     * The record an action runs on, checked: null (after `recordGone()`) when it is not in the list, 403 when the
     * action does not allow it.
     */
    private function recordFor(RowAction $action, int|string $id): ?Model
    {
        $record = $this->findListRecord($id);

        // on a group's list a record whose member left (a type switched off since the page was drawn) is gone too
        if ($record === null || ! $this->ownedInList($record)) {
            $this->recordGone();

            return null;
        }

        abort_unless($action->allows($this->rowActionUser(), $record, $this->listContext(), $this), 403);

        return $record;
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

    private function rowActionUser(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }
}
