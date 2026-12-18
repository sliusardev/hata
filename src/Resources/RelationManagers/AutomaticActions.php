<?php

namespace Hata\Resources\RelationManagers;

use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Tables\Actions\Action;
use Hata\Tables\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A relation manager's automatic actions, by the relation's kind (before its `actions()` map changes them):
 *
 * | Relation | Header | Record | Bulk | Optional (off until the map says `true`) |
 * |---|---|---|---|---|
 * | hasMany, morphMany | `create` | `edit`, `delete` | `delete` | `associate` (header), `dissociate` (record, bulk) |
 * | belongsToMany, morphToMany | `attach`, `create` | `edit`, `detach` | `detach` | `delete` (record, bulk) |
 * | hasManyThrough | none | none | none | none |
 *
 * A related model with a trash adds `restore` and `forceDelete` (record and bulk) to the manager's trash tab, where the
 * others do not show. `create` and `edit` open the manager's dialog (`RelationManagerMode::Modal`) or link to the
 * related resource's pages with `?return=` (`Pages`); without a form (`None`) there is neither, but a many-to-many's
 * pivot-only edit. Pages mode on a many-to-many has no `create`, and with a `pivotForm()` its `edit` opens the dialog
 * with the pivot form alone (`edit` on the parent); the row's link still opens the related record's page.
 *
 * Each action carries its permission (resources' abilities, see the spec's table), checked before a site's closures
 * from the map: with a related resource, `create` needs `edit` on the parent and `create` on the related, `edit`
 * `edit` on the related (a many-to-many's pivot-only edit `edit` on the parent), `delete`/`forceDelete` `delete` and
 * `restore` `edit` on the related; `attach`, `detach`, `associate` and `dissociate` need `edit` on the parent. Without a
 * related resource every action needs `edit` on the parent.
 *
 * @internal
 */
final class AutomaticActions
{
    /**
     * The actions the manager starts from, keyed by name: the optional ones too (the map turns them on), marked in
     * `optional`.
     *
     * @return array{header: array<string, Action>, record: array<string, Action>, bulk: array<string, BulkAction>, optional: list<string>}
     */
    public static function all(RelationManager $manager): array
    {
        $kind = $manager->relationKind();

        if ($kind === RelationKind::HasManyThrough) {
            return ['header' => [], 'record' => [], 'bulk' => [], 'optional' => []];
        }

        $mode = $manager->mode();
        $manyToMany = $kind->isManyToMany();
        $header = [];
        $record = [];
        $bulk = [];

        if ($manyToMany) {
            $header['attach'] = self::attach($manager);
        }

        if ($mode === RelationManagerMode::Modal || ($mode === RelationManagerMode::Pages && ! $manyToMany)) {
            $header['create'] = self::create($manager, $mode);
        }

        if (! $manyToMany) {
            $header['associate'] = self::associate($manager);
        }

        if ($mode !== RelationManagerMode::None || ($manyToMany && $manager->pivotForm() !== [])) {
            $record['edit'] = self::edit($manager, $mode);
        }

        if ($manyToMany) {
            $record['detach'] = self::detach($manager);
            $record['delete'] = self::delete($manager);
            $bulk['detach'] = self::bulkDetach($manager);
            $bulk['delete'] = self::bulkDelete($manager);
        } else {
            $record['delete'] = self::delete($manager);
            $record['dissociate'] = self::dissociate($manager);
            $bulk['delete'] = self::bulkDelete($manager);
            $bulk['dissociate'] = self::bulkDissociate($manager);
        }

        if ($manager->hasTrash()) {
            $record['restore'] = self::restore($manager);
            $record['forceDelete'] = self::forceDelete($manager);
            $bulk['restore'] = self::bulkRestore($manager);
            $bulk['forceDelete'] = self::bulkForceDelete($manager);
        }

        return [
            'header' => $header,
            'record' => $record,
            'bulk' => $bulk,
            'optional' => $manyToMany ? ['delete'] : ['associate', 'dissociate'],
        ];
    }

    /**
     * Only the actions on by default: `all()` without the optional ones.
     *
     * @return array{header: list<Action>, record: list<Action>, bulk: list<BulkAction>}
     */
    public static function for(RelationManager $manager): array
    {
        $all = self::all($manager);
        $off = array_flip($all['optional']);

        return [
            'header' => array_values(array_diff_key($all['header'], $off)),
            'record' => array_values(array_diff_key($all['record'], $off)),
            'bulk' => array_values(array_diff_key($all['bulk'], $off)),
        ];
    }

    private static function create(RelationManager $manager, RelationManagerMode $mode): Action
    {
        $action = Action::make('create')
            ->header()
            ->button()
            ->color('primary')
            ->icon('plus')
            ->label('hata::resources.relations.actions.create')
            ->guard(fn (Model $owner, HataUser $user): bool => $manager->mayOnParent('edit', $user) && $manager->mayOnRelated('create', $user));

        return $mode === RelationManagerMode::Pages
            ? $action->url(fn (): string => (string) $manager->relatedPageUrl('create'))
            : $action->action(fn () => $manager->openActionModal('create'));
    }

    private static function attach(RelationManager $manager): Action
    {
        return Action::make('attach')
            ->header()
            ->button()
            ->icon('link')
            ->label('hata::resources.relations.actions.attach')
            ->guard(fn (Model $owner, HataUser $user): bool => $manager->mayOnParent('edit', $user))
            ->action(fn () => $manager->openActionModal('attach'));
    }

    private static function associate(RelationManager $manager): Action
    {
        return Action::make('associate')
            ->header()
            ->button()
            ->icon('link')
            ->label('hata::resources.relations.actions.associate')
            ->guard(fn (Model $owner, HataUser $user): bool => $manager->mayOnParent('edit', $user))
            ->action(fn () => $manager->openActionModal('associate'));
    }

    private static function edit(RelationManager $manager, RelationManagerMode $mode): Action
    {
        $action = Action::make('edit')
            ->icon('pencil-square')
            ->label('hata::resources.actions.edit')
            ->guard(fn (Model $record, HataUser $user): bool => $manager->mayEdit($record, $user));

        return $mode === RelationManagerMode::Pages && ! $manager->editsPivotInPages()
            ? $action->url(fn (Model $record): string => (string) $manager->relatedPageUrl('edit', $record))
            : $action->action(fn (Model $record) => $manager->openActionModal('edit', $record));
    }

    private static function delete(RelationManager $manager): Action
    {
        return Action::make('delete')
            ->icon('trash')
            ->color('danger')
            ->label('hata::resources.actions.delete')
            ->requiresConfirmation()
            ->modalHeading('hata::resources.actions.delete_heading')
            ->modalDescription(fn (Model $record): string => (string) __('hata::resources.relations.confirm.delete', ['title' => $manager->recordTitle($record)]))
            ->guard(fn (Model $record, HataUser $user): bool => $manager->mayOnRelated('delete', $user, $record))
            ->action(fn (Model $record, HataUser $user, ListContext $context): string => $manager->deleteRecords($record, $user, $context));
    }

    private static function detach(RelationManager $manager): Action
    {
        return Action::make('detach')
            ->icon('link-slash')
            ->label('hata::resources.relations.actions.detach')
            ->requiresConfirmation()
            ->modalDescription(fn (Model $record): string => (string) __('hata::resources.relations.confirm.detach', ['title' => $manager->recordTitle($record)]))
            ->guard(fn (Model $record, HataUser $user): bool => $manager->mayOnParent('edit', $user))
            ->action(fn (Model $record): string => $manager->detachRecords($record));
    }

    private static function dissociate(RelationManager $manager): Action
    {
        return Action::make('dissociate')
            ->icon('link-slash')
            ->label('hata::resources.relations.actions.dissociate')
            ->requiresConfirmation()
            ->modalDescription(fn (Model $record): string => (string) __('hata::resources.relations.confirm.dissociate', ['title' => $manager->recordTitle($record)]))
            ->guard(fn (Model $record, HataUser $user): bool => $manager->mayOnParent('edit', $user))
            ->action(fn (Model $record): string => $manager->dissociateRecords($record));
    }

    private static function restore(RelationManager $manager): Action
    {
        return Action::make('restore')
            ->icon('arrow-uturn-left')
            ->label('hata::resources.actions.restore')
            ->visibleIn(fn (ListContext $context): bool => $context->trash)
            ->belongsToTrash()
            ->guard(fn (Model $record, HataUser $user): bool => $manager->mayOnRelated('edit', $user, $record))
            ->action(fn (Model $record, HataUser $user, ListContext $context): string => $manager->restoreRecords($record, $user, $context));
    }

    private static function forceDelete(RelationManager $manager): Action
    {
        return Action::make('forceDelete')
            ->icon('trash')
            ->color('danger')
            ->label('hata::resources.actions.force_delete')
            ->requiresConfirmation()
            ->modalDescription(fn (Model $record): string => (string) __('hata::resources.actions.delete_confirm', ['title' => $manager->recordTitle($record)]))
            ->visibleIn(fn (ListContext $context): bool => $context->trash)
            ->belongsToTrash()
            ->guard(fn (Model $record, HataUser $user): bool => $manager->mayOnRelated('delete', $user, $record))
            ->action(fn (Model $record, HataUser $user, ListContext $context): string => $manager->forceDeleteRecords($record, $user, $context));
    }

    private static function bulkDelete(RelationManager $manager): BulkAction
    {
        return BulkAction::make('delete')
            ->icon('trash')
            ->color('danger')
            ->label('hata::resources.actions.delete')
            ->guard(fn (HataUser $user): bool => $manager->mayOnRelated('delete', $user))
            ->action(fn (Collection $records, HataUser $user, ListContext $context): string => $manager->deleteRecords($records, $user, $context));
    }

    private static function bulkDetach(RelationManager $manager): BulkAction
    {
        return BulkAction::make('detach')
            ->icon('link-slash')
            ->label('hata::resources.relations.actions.detach')
            ->requiresConfirmation()
            ->guard(fn (HataUser $user): bool => $manager->mayOnParent('edit', $user))
            ->action(fn (Collection $records): string => $manager->detachRecords($records));
    }

    private static function bulkDissociate(RelationManager $manager): BulkAction
    {
        return BulkAction::make('dissociate')
            ->icon('link-slash')
            ->label('hata::resources.relations.actions.dissociate')
            ->requiresConfirmation()
            ->guard(fn (HataUser $user): bool => $manager->mayOnParent('edit', $user))
            ->action(fn (Collection $records): string => $manager->dissociateRecords($records));
    }

    private static function bulkRestore(RelationManager $manager): BulkAction
    {
        return BulkAction::make('restore')
            ->icon('arrow-uturn-left')
            ->label('hata::resources.actions.restore')
            ->visibleIn(fn (ListContext $context): bool => $context->trash)
            ->belongsToTrash()
            ->guard(fn (HataUser $user): bool => $manager->mayOnRelated('edit', $user))
            ->action(fn (Collection $records, HataUser $user, ListContext $context): string => $manager->restoreRecords($records, $user, $context));
    }

    private static function bulkForceDelete(RelationManager $manager): BulkAction
    {
        return BulkAction::make('forceDelete')
            ->icon('trash')
            ->color('danger')
            ->label('hata::resources.actions.force_delete')
            ->visibleIn(fn (ListContext $context): bool => $context->trash)
            ->belongsToTrash()
            ->guard(fn (HataUser $user): bool => $manager->mayOnRelated('delete', $user))
            ->action(fn (Collection $records, HataUser $user, ListContext $context): string => $manager->forceDeleteRecords($records, $user, $context));
    }
}
