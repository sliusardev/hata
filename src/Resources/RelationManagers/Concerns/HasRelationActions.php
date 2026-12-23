<?php

namespace Hata\Resources\RelationManagers\Concerns;

use Closure;
use Hata\Actions\Action as HataAction;
use Hata\Actions\ActionList;
use Hata\Actions\ActionPlace;
use Hata\Actions\BulkAction as HataBulkAction;
use Hata\Actions\Registry\ActionRegistries;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\MediaUsage;
use Hata\Panels\CurrentPanel;
use Hata\Resources\RelationManagers\AutomaticActions;
use Hata\Resources\RelationManagers\RelationEntries;
use Hata\Resources\RelationManagers\RelationManagerMode;
use Hata\Resources\ResourceGroup;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\RecordTrash;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A relation manager's actions: the built-ins of its relation (`AutomaticActions`), changed by its override maps
 * (`getHeaderActions()`, `recordActions()`, `bulkActions()`), then a module's registries on the related resource's own
 * targets and the manager's (`ActionList::compile()`); the header ones drawn over its table, the record and bulk ones
 * in its rows and selection bar, all run by its runner (`InteractsWithActions`). The work they do (delete, restore,
 * delete for good, detach, dissociate) and the permissions they check live here too.
 *
 * @internal part of `RelationManager`
 */
trait HasRelationActions
{
    /**
     * The manager's built-ins (`AutomaticActions::for()`), once per instance.
     *
     * @var array{header: array<string, HataAction>, record: array<string, HataAction>, bulk: array<string, HataBulkAction>, optional: array{header: list<string>, record: list<string>, bulk: list<string>}}|null
     */
    private ?array $automatic = null;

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
     * The header actions the user may run on the parent, in order: each given the parent record, the list's context
     * and the manager. Drawn over the table and run by the manager's runner (`InteractsWithActions`, the `header`
     * placement).
     *
     * @return list<HataAction>
     */
    public function headerActions(): array
    {
        $owner = $this->ownerRecord();
        $context = $this->listContext();

        // the runner's list of this request (`actionsIn()`), compiled once
        return array_values(array_filter(
            $this->actionsIn('header')->actions(),
            fn (HataAction $action): bool => $action->livewire($this)->listContext($context)->record($owner)->isVisibleForUser(),
        ));
    }

    /**
     * One placement's actions (`header`, `record`, `bulk`): the built-ins, the manager's map for it with the related
     * resource's own additions after it, then a module's registries on the related resource's own targets and the
     * manager's (`relations.*`, `relations.<res>.<rel>`).
     *
     * @return list<HataAction>
     *
     * @throws InvalidArgumentException when a map names an action the manager does not have, or holds something else
     */
    protected function compiledActions(string $placement): array
    {
        $this->automatic ??= static::$automaticActions ? AutomaticActions::for($this) : AutomaticActions::NONE;
        [$base, $map, $optional] = match ($placement) {
            'header' => [$this->automatic['header'], $this->getHeaderActions(), $this->automatic['optional']['header']],
            'record' => [$this->automatic['record'], $this->recordActions(), $this->automatic['optional']['record']],
            default => [$this->automatic['bulk'], $this->bulkActions(), $this->automatic['optional']['bulk']],
        };
        $related = $this->relatedResource();
        $target = $this->listContext()->target;
        $links = $placement === 'header' ? [] : ($related === null ? [] : RelationEntries::linksOf($related));
        $registry = app(ActionRegistries::class)->for(ActionPlace::from($placement));

        /** @var list<HataAction> $actions */
        $actions = ActionList::compile(
            $base,
            [...$map, ...$this->relatedOwnActions($placement)],
            $placement,
            [...$links, ...$registry->chain($target)],
            'the relation manager ['.static::class.']',
            optional: $optional,
            expanded: true,
        )->actions();

        return $actions;
    }

    /**
     * The record or bulk actions the related resource adds of its own (the unkeyed entries of its `recordActions()` /
     * `bulkActions()`): a manager offers them on the related records as the resource's list does. Its keyed entries
     * change the resource list's built-ins, which a manager does not have.
     *
     * @return list<mixed>
     */
    private function relatedOwnActions(string $placement): array
    {
        $related = $this->relatedResource();

        if ($related === null || $placement === 'header') {
            return [];
        }

        $declared = $placement === 'record' ? $related->recordActions() : $related->bulkActions();

        return array_values(array_filter($declared, fn (mixed $value, int|string $key): bool => is_int($key), ARRAY_FILTER_USE_BOTH));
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
     * its refusals), else the model's `delete()`, with its media usages when that deletes the row.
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

                // a record in the trash keeps its files
                if (! RecordTrash::isTrashed($record)) {
                    MediaUsage::forgetUsable($record);
                }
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
                $stored = $record->newQueryWithoutScopes()->whereKey($record->getKey())->lockForUpdate()->first();

                if ($stored !== null && RecordTrash::isTrashed($stored)) {
                    $this->refusedWhenInUse(fn () => $record->forceDelete(), $record);
                    MediaUsage::forgetUsable($record);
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
