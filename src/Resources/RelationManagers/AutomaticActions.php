<?php

namespace Hata\Resources\RelationManagers;

use Hata\Actions\Action;
use Hata\Actions\AssociateAction;
use Hata\Actions\AttachAction;
use Hata\Actions\BulkAction;
use Hata\Actions\CreateAction;
use Hata\Actions\DeleteAction;
use Hata\Actions\DeleteBulkAction;
use Hata\Actions\DetachAction;
use Hata\Actions\DetachBulkAction;
use Hata\Actions\DissociateAction;
use Hata\Actions\DissociateBulkAction;
use Hata\Actions\EditAction;
use Hata\Actions\ForceDeleteAction;
use Hata\Actions\ForceDeleteBulkAction;
use Hata\Actions\RestoreAction;
use Hata\Actions\RestoreBulkAction;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A relation manager's built-in actions (its base lists), Hata's ready actions set up for the manager, by the
 * relation's kind, before its `getHeaderActions()`, `recordActions()` and `bulkActions()` maps change them:
 *
 * | Relation | Header | Record | Bulk | Optional (off until the map says `true`) |
 * |---|---|---|---|---|
 * | hasMany, morphMany | `create` | `edit`, `delete` | `delete` | `associate` (header), `dissociate` (record, bulk) |
 * | belongsToMany, morphToMany | `attach`, `create` | `edit`, `detach` | `detach` | `delete` (record, bulk) |
 * | hasManyThrough | none | none | none | none |
 *
 * A related model with a trash adds `restore` and `forceDelete` (record and bulk) to the manager's trash tab, where the
 * others do not show. `create` and `edit` open the manager's slide-over (`RelationManagerMode::Modal`,
 * `relationDialog()`) or link to the related resource's pages with `?return=` (`Pages`); without a form (`None`) there
 * is neither, but a many-to-many's pivot-only edit. Pages mode on a many-to-many has no `create`, and with a
 * `pivotForm()` its `edit` opens the slide-over with the pivot form alone (`edit` on the parent); the row's link still
 * opens the related record's page.
 *
 * Each action carries its permission in its guard (resources' abilities, see the spec's table), which a site's
 * `authorize()` narrows: with a related resource, `create` needs `edit` on the parent and `create` on the related,
 * `edit` `edit` on the related (a many-to-many's pivot-only edit `edit` on the parent), `delete`/`forceDelete` `delete`
 * and `restore` `edit` on the related; `attach`, `detach`, `associate` and `dissociate` need `edit` on the parent.
 * Without a related resource every action needs `edit` on the parent.
 *
 * @internal
 */
final class AutomaticActions
{
    /**
     * The base lists of a manager that has none (`$automaticActions = false`, a `hasManyThrough`).
     */
    public const array NONE = ['header' => [], 'record' => [], 'bulk' => [], 'optional' => ['header' => [], 'record' => [], 'bulk' => []]];

    /**
     * The manager's built-ins per placement, keyed by name, the optional ones too (the maps turn them on), named in
     * `optional`.
     *
     * @return array{header: array<string, Action>, record: array<string, Action>, bulk: array<string, BulkAction>, optional: array{header: list<string>, record: list<string>, bulk: list<string>}}
     */
    public static function for(RelationManager $manager): array
    {
        $kind = $manager->relationKind();

        if ($kind === RelationKind::HasManyThrough) {
            return self::NONE;
        }

        $mode = $manager->mode();
        $manyToMany = $kind->isManyToMany();
        $header = [];
        $record = [];
        $bulk = [];

        if ($manyToMany) {
            $header['attach'] = AttachAction::make();
        }

        if ($mode === RelationManagerMode::Modal || ($mode === RelationManagerMode::Pages && ! $manyToMany)) {
            $header['create'] = self::create($manager, $mode);
        }

        if (! $manyToMany) {
            $header['associate'] = AssociateAction::make();
        }

        if ($mode !== RelationManagerMode::None || ($manyToMany && $manager->pivotForm() !== [])) {
            $record['edit'] = self::edit($manager, $mode);
        }

        if ($manyToMany) {
            $record['detach'] = DetachAction::make();
            $record['delete'] = self::delete($manager);
            $bulk['detach'] = DetachBulkAction::make();
            $bulk['delete'] = self::bulkDelete($manager);
        } else {
            $record['delete'] = self::delete($manager);
            $record['dissociate'] = DissociateAction::make();
            $bulk['delete'] = self::bulkDelete($manager);
            $bulk['dissociate'] = DissociateBulkAction::make();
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
            'optional' => [
                'header' => $manyToMany ? [] : ['associate'],
                'record' => $manyToMany ? ['delete'] : ['dissociate'],
                'bulk' => $manyToMany ? ['delete'] : ['dissociate'],
            ],
        ];
    }

    private static function create(RelationManager $manager, RelationManagerMode $mode): CreateAction
    {
        $action = CreateAction::make()
            ->label('hata::actions.create')
            ->guard(static fn (HataUser $user): bool => $manager->mayOnParent('edit', $user) && $manager->mayOnRelated('create', $user));

        return $mode === RelationManagerMode::Pages
            ? $action->url(static fn (): string => (string) $manager->relatedPageUrl('create'))
            : $action->relationDialog();
    }

    private static function edit(RelationManager $manager, RelationManagerMode $mode): EditAction
    {
        $action = EditAction::make()
            ->label(null)
            ->icon('pencil-square')
            ->guard(static fn (Model $record, HataUser $user): bool => $manager->mayEdit($record, $user));

        return $mode === RelationManagerMode::Pages && ! $manager->editsPivotInPages()
            ? $action->url(static fn (Model $record): string => (string) $manager->relatedPageUrl('edit', $record))
            : $action->relationDialog();
    }

    private static function delete(RelationManager $manager): DeleteAction
    {
        return DeleteAction::make()
            ->modalHeading('hata::resources.actions.delete_heading')
            ->modalDescription(static fn (Model $record): string => (string) __('hata::resources.relations.confirm.delete', ['title' => $manager->recordTitle($record)]))
            // a record the related resource refuses is refused when the delete runs (a toast)
            ->modalSubmitAction(true)
            ->guard(static fn (Model $record, HataUser $user): bool => $manager->mayOnRelated('delete', $user, $record))
            ->action(static fn (Model $record, HataUser $user, ListContext $context): string => $manager->deleteRecords($record, $user, $context));
    }

    private static function restore(RelationManager $manager): RestoreAction
    {
        return RestoreAction::make()
            ->visible(static fn (?ListContext $context): bool => $context?->isTrash() ?? false)
            ->guard(static fn (Model $record, HataUser $user): bool => $manager->mayOnRelated('edit', $user, $record))
            ->action(static fn (Model $record, HataUser $user, ListContext $context): string => $manager->restoreRecords($record, $user, $context));
    }

    private static function forceDelete(RelationManager $manager): ForceDeleteAction
    {
        return ForceDeleteAction::make()
            ->modalHeading('hata::resources.trash.delete_heading')
            ->modalDescription(static fn (Model $record): string => (string) __('hata::resources.actions.delete_confirm', ['title' => $manager->recordTitle($record)]))
            ->visible(static fn (?ListContext $context): bool => $context?->isTrash() ?? false)
            ->guard(static fn (Model $record, HataUser $user): bool => $manager->mayOnRelated('delete', $user, $record))
            ->action(static fn (Model $record, HataUser $user, ListContext $context): string => $manager->forceDeleteRecords($record, $user, $context));
    }

    private static function bulkDelete(RelationManager $manager): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->guard(static fn (HataUser $user): bool => $manager->mayOnRelated('delete', $user))
            ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => $manager->deleteRecords($records, $user, $context));
    }

    private static function bulkRestore(RelationManager $manager): RestoreBulkAction
    {
        return RestoreBulkAction::make()
            ->visible(static fn (?ListContext $context): bool => $context?->isTrash() ?? false)
            ->guard(static fn (HataUser $user): bool => $manager->mayOnRelated('edit', $user))
            ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => $manager->restoreRecords($records, $user, $context));
    }

    private static function bulkForceDelete(RelationManager $manager): ForceDeleteBulkAction
    {
        return ForceDeleteBulkAction::make()
            ->visible(static fn (?ListContext $context): bool => $context?->isTrash() ?? false)
            ->guard(static fn (HataUser $user): bool => $manager->mayOnRelated('delete', $user))
            ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => $manager->forceDeleteRecords($records, $user, $context));
    }
}
