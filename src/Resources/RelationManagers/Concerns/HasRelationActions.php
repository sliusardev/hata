<?php

namespace Hata\Resources\RelationManagers\Concerns;

use Closure;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Panels\CurrentPanel;
use Hata\Resources\RelationManagers\AutomaticActions;
use Hata\Resources\RelationManagers\RelationManagerMode;
use Hata\Resources\ResourceGroup;
use Hata\Support\Admin\Lists\BulkAction as ListBulkAction;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Resources\RecordTrash;
use Hata\Tables\Actions\Action;
use Hata\Tables\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * A relation manager's actions: the automatic ones of its relation (`AutomaticActions`), changed by its `actions()`
 * map, then those it adds; the header ones drawn over its table (`runHeaderAction()`), the record and bulk ones
 * compiled under its target with the related resource's own. The work they do (delete, restore, delete for good,
 * detach, dissociate) and the permissions they check live here too.
 *
 * @internal part of `RelationManager`
 */
trait HasRelationActions
{
    /**
     * The header action asking for confirmation in the manager's dialog; null when none.
     */
    #[Locked]
    public ?string $headerActionKey = null;

    public bool $showHeaderActionModal = false;

    /**
     * The manager's actions after its map, once per instance.
     *
     * @var array{header: list<RowAction>, record: list<RowAction>, bulk: list<ListBulkAction>}|null
     */
    private ?array $actionSet = null;

    private ?RelationManagerMode $modeInstance = null;

    /**
     * Where the manager creates and edits its records (`RelationManagerMode::decide()`, or `$mode`), once per instance.
     */
    final public function mode(): RelationManagerMode
    {
        if ($this->modeInstance !== null) {
            return $this->modeInstance;
        }

        return $this->modeInstance = static::forcedMode() ?? RelationManagerMode::decide($this->relatedResource(), static::declaresForm());
    }

    /**
     * The header actions the user may run on the parent, in order.
     *
     * @return list<RowAction>
     */
    public function headerActions(): array
    {
        $user = $this->listUser();
        $owner = $this->ownerRecord();
        $context = $this->listContext();

        return array_values(array_filter(
            $this->actionSet()['header'],
            fn (RowAction $action): bool => ($action->visibleIn === null ? ! $context->trash : (bool) ($action->visibleIn)($context)) && $action->allows($user, $owner, $context),
        ));
    }

    /**
     * Asks before a header action that requires confirmation: opens the manager's dialog for it.
     */
    public function confirmHeaderAction(string $key): void
    {
        $this->headerActionNamed($key);
        $this->headerActionKey = $key;
        $this->showHeaderActionModal = true;
    }

    /**
     * Runs the confirmed header action.
     */
    public function runPendingHeaderAction(): void
    {
        abort_if($this->headerActionKey === null, 404);

        $this->runHeaderAction($this->headerActionKey);
    }

    /**
     * Runs a header action on the parent: it must be one the user sees here (404) and may run (403); a link is never
     * run. Its closure gets the parent record, the user and the list's context.
     */
    public function runHeaderAction(string $key): void
    {
        $this->authorizeList();
        $action = $this->headerActionNamed($key);
        $owner = $this->ownerRecord();
        $user = $this->listUser();
        $context = $this->listContext();
        $closure = $action->action ?? abort(404);

        $this->showHeaderActionModal = false;
        $this->headerActionKey = null;
        $this->runHandler(fn (): mixed => $closure($owner, $user, $context));
        $this->forgetList();
    }

    /**
     * The header action asked for in the dialog, for its texts; null when none.
     */
    public function pendingHeaderAction(): ?RowAction
    {
        if ($this->headerActionKey === null) {
            return null;
        }

        foreach ($this->headerActions() as $action) {
            if ($action->key === $this->headerActionKey) {
                return $action;
            }
        }

        return null;
    }

    /**
     * Whether the user may do this on the parent record (`view`, `edit`).
     *
     * @internal
     */
    public function mayOnParent(string $ability, HataUser $user): bool
    {
        return ! $this->isReadOnly() && $this->owner()->allows($ability, $user, $this->ownerRecord());
    }

    /**
     * Whether the user may do this to the related records (one of them when given): the related resource's ability,
     * else `edit` on the parent.
     *
     * @internal
     */
    public function mayOnRelated(string $ability, HataUser $user, ?Model $record = null): bool
    {
        if ($this->isReadOnly()) {
            return false;
        }

        $related = $this->relatedResource();

        if ($related === null) {
            return $this->mayOnParent('edit', $user);
        }

        $member = $related instanceof ResourceGroup && $record !== null ? $related->memberFor($record) : $related;

        return $member !== null && $member->allows($ability, $user, $record);
    }

    /**
     * Whether the user may open a related record's edit: `edit` on the related, or on a many-to-many with pivot fields
     * edited in the dialog, `edit` on the parent (the pivot alone).
     *
     * @internal
     */
    public function mayEdit(Model $record, HataUser $user): bool
    {
        if ($this->editsPivotInPages()) {
            return $this->editsPivotOnly($record, $user);
        }

        if ($this->mode() === RelationManagerMode::Pages) {
            return $this->mayOnRelated('edit', $user, $record) && $this->relatedPageUrl('edit', $record) !== null;
        }

        $related = $this->mode() !== RelationManagerMode::None && $this->mayOnRelated('edit', $user, $record);

        return $related || $this->editsPivotOnly($record, $user);
    }

    /**
     * Whether the user edits the record's pivot alone: a many-to-many with `pivotForm()`, `edit` on the parent, and no
     * `edit` of the related record itself, or no form for it in the dialog (no mode, or pages mode, where the record
     * itself is edited on its page, through the row's link).
     *
     * @internal
     */
    public function editsPivotOnly(Model $record, HataUser $user): bool
    {
        if (! $this->relationKind()->isManyToMany() || $this->pivotForm() === [] || ! $this->mayOnParent('edit', $user)) {
            return false;
        }

        return $this->mode() !== RelationManagerMode::Modal || ! $this->mayOnRelated('edit', $user, $record);
    }

    /**
     * Whether the record action `edit` opens the dialog with the pivot form alone although the manager is in pages
     * mode: a many-to-many with `pivotForm()`.
     *
     * @internal
     */
    public function editsPivotInPages(): bool
    {
        return $this->mode() === RelationManagerMode::Pages && $this->relationKind()->isManyToMany() && $this->pivotForm() !== [];
    }

    /**
     * The related resource's create or edit page in the current panel, with `?return=` to this tab (and a new record
     * in the parent's language when both follow one); null when the panel has no such page.
     *
     * @internal
     */
    public function relatedPageUrl(string $page, ?Model $record = null): ?string
    {
        $related = $this->relatedResource();
        $resource = $related instanceof ResourceGroup && $record !== null ? $related->memberFor($record) : $related;
        $panel = app(CurrentPanel::class)->get();

        if ($resource === null || $resource->isGroup() || ! $resource->hasPage($page, $panel)) {
            return null;
        }

        $back = parse_url($this->owner()->getUrl('edit', ['record' => $this->ownerRecord()->getKey(), 'relation' => static::$relationship], $panel));
        $return = ($back['path'] ?? '/').(isset($back['query']) ? '?'.$back['query'] : '');
        $parameters = ['return' => $return];

        if ($record !== null) {
            $parameters = ['record' => $record->getKey(), ...$parameters];
        } elseif ($this->owner()->isTranslatable() && $resource->isTranslatable() && is_string($locale = $this->ownerRecord()->getAttribute('locale'))) {
            $parameters['locale'] = $locale;
        }

        return $resource->getUrl($page, $parameters, $panel);
    }

    /**
     * A related record's name in the manager (dialog texts).
     *
     * @internal
     */
    public function recordTitle(Model $record): string
    {
        return $this->listRecordTitle($record);
    }

    /**
     * Whether the related records have a trash the manager shows (a tab with restore and delete for good).
     *
     * @internal
     */
    public function hasTrash(): bool
    {
        if ($this->isReadOnly()) {
            return false;
        }

        $related = $this->relatedResource();

        return $related !== null ? $related->trashes() : in_array(SoftDeletes::class, class_uses_recursive($this->relationModel()), true);
    }

    /**
     * Deletes the records (to the trash when they have one): through the related resource's `DeleteRecord` (its hooks,
     * its refusals), else the model's `delete()`.
     *
     * @internal
     *
     * @param  Model|Collection<int, Model>  $records
     */
    public function deleteRecords(Model|Collection $records, HataUser $user, ListContext $context): string
    {
        if ($this->relatedResource() !== null) {
            return $this->changed(app(DeleteRecord::class)($records, $user, $context));
        }

        $records = $records instanceof Model ? [$records] : $records->all();

        // all or none: a record still in use rolls the others back
        DB::transaction(function () use ($records): void {
            foreach ($records as $record) {
                $this->refusedWhenInUse(fn () => $record->delete(), $record);
            }
        });

        return $this->changed(trans_choice('hata::resources.relations.messages.deleted', count($records), ['count' => count($records)]));
    }

    /**
     * Restores the records from the trash: through the related resource's `RestoreRecord`, else the model's.
     *
     * @internal
     *
     * @param  Model|Collection<int, Model>  $records
     */
    public function restoreRecords(Model|Collection $records, HataUser $user, ListContext $context): string
    {
        if ($this->relatedResource() !== null) {
            return $this->changed(app(RestoreRecord::class)($records, $user, $context));
        }

        $records = $records instanceof Model ? [$records] : $records->all();

        $restored = 0;

        foreach ($records as $record) {
            if (RecordTrash::isTrashed($record) && method_exists($record, 'restore')) {
                $record->restore();
                $restored++;
            }
        }

        return $this->changed(trans_choice('hata::resources.relations.messages.restored', $restored, ['count' => $restored]));
    }

    /**
     * Deletes the records in the trash for good: through the related resource's `ForceDeleteRecord`, else the model's.
     *
     * @internal
     *
     * @param  Model|Collection<int, Model>  $records
     */
    public function forceDeleteRecords(Model|Collection $records, HataUser $user, ListContext $context): string
    {
        if ($this->relatedResource() !== null) {
            return $this->changed(app(ForceDeleteRecord::class)($records, $user, $context));
        }

        $records = $records instanceof Model ? [$records] : $records->all();

        // only the records in the trash are deleted, and counted: a record restored meanwhile is left
        $deleted = DB::transaction(function () use ($records): int {
            $deleted = 0;

            foreach ($records as $record) {
                if (RecordTrash::isTrashed($record)) {
                    $this->refusedWhenInUse(fn () => $record->forceDelete(), $record);
                    $deleted++;
                }
            }

            return $deleted;
        });

        return $this->changed(trans_choice('hata::resources.relations.messages.deleted', $deleted, ['count' => $deleted]));
    }

    /**
     * Detaches the records from the parent (the pivot rows go; the records stay).
     *
     * @internal
     *
     * @param  Model|Collection<int, Model>  $records
     */
    public function detachRecords(Model|Collection $records): string
    {
        $relation = $this->ownerRecord()->{static::$relationship}();
        assert($relation instanceof BelongsToMany);
        $keys = $records instanceof Model ? [$records->getKey()] : $records->modelKeys();
        $relation->detach($keys);

        return $this->changed($records instanceof Model
            ? (string) __('hata::resources.relations.messages.detached', ['title' => $this->recordTitle($records)])
            : trans_choice('hata::resources.relations.messages.detached_many', count($keys), ['count' => count($keys)]));
    }

    /**
     * Dissociates the records from the parent (their foreign key, and morph type, set to null; the records stay).
     *
     * @internal
     *
     * @param  Model|Collection<int, Model>  $records
     */
    public function dissociateRecords(Model|Collection $records): string
    {
        $relation = $this->ownerRecord()->{static::$relationship}();
        assert($relation instanceof HasOneOrMany);
        $empty = [$relation->getForeignKeyName() => null, ...($relation instanceof MorphOneOrMany ? [$relation->getMorphType() => null] : [])];
        $list = $records instanceof Model ? [$records] : $records->all();

        DB::transaction(function () use ($list, $empty): void {
            foreach ($list as $record) {
                try {
                    $record->forceFill($empty)->save();
                } catch (QueryException $exception) {
                    // the key cannot be null (or a constraint keeps it): the record cannot be without a parent
                    throw ForceDeleteRecord::refusedByForeignKey($exception)
                        ? new ProtectedActionException((string) __('hata::resources.relations.messages.not_dissociable', ['title' => $this->recordTitle($record)]))
                        : $exception;
                }
            }
        });

        return $this->changed($records instanceof Model
            ? (string) __('hata::resources.relations.messages.dissociated', ['title' => $this->recordTitle($records)])
            : trans_choice('hata::resources.relations.messages.dissociated_many', count($list), ['count' => count($list)]));
    }

    /**
     * The manager's actions after its `actions()` map: the automatic ones it keeps (each with its permission), changed
     * by its closures, then the ones it adds; once per instance.
     *
     * @return array{header: list<RowAction>, record: list<RowAction>, bulk: list<ListBulkAction>}
     *
     * @throws InvalidArgumentException when the map names an action the manager does not have, or holds something else
     */
    protected function actionSet(): array
    {
        if ($this->actionSet !== null) {
            return $this->actionSet;
        }

        $all = static::$automaticActions ? AutomaticActions::all($this) : ['header' => [], 'record' => [], 'bulk' => [], 'optional' => []];
        $off = array_flip($all['optional']);
        $on = ['header' => array_diff_key($all['header'], $off), 'record' => array_diff_key($all['record'], $off), 'bulk' => array_diff_key($all['bulk'], $off)];
        $added = ['header' => [], 'record' => [], 'bulk' => []];
        $where = 'The actions() of the relation manager ['.static::class.']';

        foreach ($this->actions() as $name => $value) {
            if (is_int($name)) {
                match (true) {
                    $value instanceof Action => $added[$value->isHeader() ? 'header' : 'record'][] = $value,
                    $value instanceof BulkAction => $added['bulk'][] = $value,
                    default => throw new InvalidArgumentException("{$where} holds ".get_debug_type($value)." at [{$name}]: add an Action or a BulkAction, or key an automatic action by its name (true, false or a closure)."),
                };

                continue;
            }

            $lists = array_keys(array_filter(['header' => isset($all['header'][$name]), 'record' => isset($all['record'][$name]), 'bulk' => isset($all['bulk'][$name])]));

            if ($lists === []) {
                $known = array_unique([...array_keys($all['header']), ...array_keys($all['record']), ...array_keys($all['bulk'])]);

                throw new InvalidArgumentException("{$where} names the action [{$name}], which the manager does not have: its automatic actions are [".implode(', ', $known).'].');
            }

            foreach ($lists as $list) {
                if ($value === false) {
                    unset($on[$list][$name]);
                } elseif ($value === true) {
                    $on[$list][$name] = $all[$list][$name];
                } elseif ($value instanceof Closure) {
                    // a closure turns an optional action on in every list it is in (its record and its bulk twin),
                    // and changes the ones its parameter's type names
                    $current = $on[$list][$name] ?? $all[$list][$name];
                    $on[$list][$name] = $this->changeAction($value, $current) ?? $current;
                } else {
                    throw new InvalidArgumentException("{$where} gives the action [{$name}] ".get_debug_type($value).': give true (turn it on), false (drop it) or a closure that changes it.');
                }
            }
        }

        $compile = fn (array $actions, int $from): array => array_map(
            fn (Action|BulkAction $action, int $index): RowAction|ListBulkAction => $action instanceof BulkAction ? $action->toListBulkAction($this, $from + $index * 10) : $action->toRowAction($this, $from + $index * 10),
            array_values($actions),
            array_keys(array_values($actions)),
        );

        /** @var array{header: list<RowAction>, record: list<RowAction>, bulk: list<ListBulkAction>} $set */
        $set = [
            'header' => [...$compile($on['header'], 10), ...$compile($added['header'], 500)],
            'record' => [...$compile($on['record'], 10), ...$compile($added['record'], 500)],
            'bulk' => [...$compile($on['bulk'], 10), ...$compile($added['bulk'], 500)],
        ];

        return $this->actionSet = $set;
    }

    /**
     * A map's closure applied to the automatic action whose type its parameter names (any when untyped): it changes
     * the action in place, or returns the one to use instead, which keeps the automatic action's permission (its
     * guard); null when the action is of another type.
     */
    private function changeAction(Closure $change, Action|BulkAction $action): Action|BulkAction|null
    {
        $type = (new ReflectionFunction($change))->getParameters()[0] ?? null;
        $type = $type?->getType();

        if ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && ! $action instanceof ($type->getName())) {
            return null;
        }

        $result = $change($action);

        if ($result instanceof Action && $action instanceof Action) {
            return $result->guardLike($action);
        }

        if ($result instanceof BulkAction && $action instanceof BulkAction) {
            return $result->guardLike($action);
        }

        if ($result instanceof Action || $result instanceof BulkAction) {
            throw new InvalidArgumentException('The actions() of the relation manager ['.static::class.'] changes the '.($action instanceof Action ? 'record or header' : 'bulk').' action ['.$action->name.'] into a '.class_basename($result).': return the same kind of action, or change it in place.');
        }

        return $action;
    }

    private function headerActionNamed(string $key): RowAction
    {
        foreach ($this->headerActions() as $action) {
            if ($action->key === $key && ! $action->isLink()) {
                return $action;
            }
        }

        abort(404);
    }

    /**
     * A delete the database refuses for a row other rows still point at (an integrity constraint) as a refusal the
     * toast shows; any other database error stays one.
     *
     * @param  Closure(): mixed  $write
     */
    private function refusedWhenInUse(Closure $write, Model $record): void
    {
        try {
            $write();
        } catch (QueryException $exception) {
            if (! ForceDeleteRecord::refusedByForeignKey($exception)) {
                throw $exception;
            }

            throw new ProtectedActionException((string) __('hata::resources.messages.in_use', ['title' => $this->recordTitle($record)]));
        }
    }

    /**
     * After a change of the related records: the edit page's tab badges are read again.
     */
    private function changed(string $message): string
    {
        $this->dispatch('hata-relations-changed');

        return $message;
    }

    private function relationModel(): Model
    {
        return $this->newModel();
    }
}
