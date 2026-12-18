<?php

namespace Hata\Actions\BuiltInActions;

use Closure;
use Hata\Actions\Action;
use Hata\Actions\ActionList;
use Hata\Actions\BulkAction;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\PublishRecord;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Actions\Resources\UnpublishRecord;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryState;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\RecordTree;
use Hata\Support\Resources\ViewOnSite;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The base lists of a resource's list (and a content type's, a group's): Hata's built-in record, bulk and toolbar
 * actions, keyed by name, which the resource's override maps (`recordActions()`, `bulkActions()`,
 * `toolbarActions()`) and a module's registries change (`ActionList::compile()`).
 *
 * Record: `edit` (a read-only resource's reads "View"), `view` (a record the user may view, not edit: its page
 * read-only), `viewOnSite` (a new tab to its public page), `publish`, `unpublish` (a publishing resource's), `delete`
 * (asks first, into the trash on a resource with one; its modal says why a record may not be deleted, with no
 * Submit), and in the Trash tab `restore` and `forceDelete`. Bulk: `delete`, `publish`, `unpublish`, and in the trash
 * `restore`, `forceDelete`. Toolbar: `emptyTrash` (`ResourceListPage`'s own, with its counts). Each built-in shows
 * outside the trash or in it, never both, and holds Hata's permission in its guard (`Action::guard()`), which a site's
 * `authorize()` narrows. On a group's list (`ResourceGroup`) every record asks its own member
 * (`Resource::recordResource()`). Code only: the actions are value objects, their checks run per record as drawn.
 */
final class ResourceListActions
{
    /**
     * Every built-in a resource's list may have, per placement: which of them a resource has depends on it (its pages,
     * publishing, trash, public pages), so its maps may name any of these.
     */
    public const array NAMES = [
        'record' => ['edit', 'view', 'viewOnSite', 'publish', 'unpublish', 'delete', 'restore', 'forceDelete'],
        'bulk' => ['delete', 'publish', 'unpublish', 'restore', 'forceDelete'],
        'toolbar' => ['emptyTrash'],
    ];

    /**
     * Checks a resource's override maps when it registers, as a Hata page's are (`Pages::register()`): a map naming
     * no built-in, holding something else or an action that does not fit its placement refuses the resource now,
     * not when its list is first drawn. Its closures are not run here (they change the built-ins per request).
     *
     * @throws \InvalidArgumentException naming the resource
     */
    public static function check(Resource $resource): void
    {
        foreach (['record' => $resource->recordActions(), 'bulk' => $resource->bulkActions(), 'toolbar' => $resource->toolbarActions()] as $placement => $map) {
            $base = [];

            foreach (self::NAMES[$placement] as $name) {
                $base[$name] = ($placement === 'bulk' ? BulkAction::make($name) : Action::make($name))->action(static fn (): null => null);
            }

            ActionList::compile($base, array_map(static fn (mixed $value): mixed => $value instanceof Closure ? true : $value, $map), $placement, [], "the resource [{$resource->key()}]");
        }
    }

    /**
     * @return array<string, Action>
     */
    public static function record(Resource $resource): array
    {
        $readOnly = $resource->readOnly();
        $trashes = $resource->trashes();
        $publishing = $resource->publishes() && $resource->publishesInForm();
        $hasEditPage = $resource->isGroup() || $resource->hasPage('edit');
        $offersPublic = $resource instanceof ResourceGroup
            ? array_any($resource->members(), ViewOnSite::offeredBy(...))
            : ViewOnSite::offeredBy($resource);
        $outside = static fn (?ListContext $context): bool => ! ($context?->isTrash() ?? false);
        $inTrash = static fn (?ListContext $context): bool => $trashes && ($context?->isTrash() ?? false);
        $editUrl = static fn (Model $record, ?ListContext $context): string => (string) self::owner($context, $record)?->getUrl('edit', ['record' => $record->getKey()]);
        $editPageOf = static function (?ListContext $context, Model $record): ?Resource {
            $owner = self::owner($context, $record);

            return $owner !== null && ($owner === $context?->resource || $owner->hasPage('edit')) ? $owner : null;
        };
        $denials = [];
        $denial = static function (Model $record, HataUser $user, ?ListContext $context) use ($resource, &$denials): ?string {
            $key = $record::class.'|'.$record->getKey();

            return array_key_exists($key, $denials) ? $denials[$key] : $denials[$key] = app(DeleteRecord::class)->denial($user, $context->resource ?? $resource, $record);
        };
        $below = static fn (Model $record): int => count(RecordTree::for($resource)?->descendantKeys($record) ?? []);

        $actions = [];

        if ($hasEditPage) {
            $actions['edit'] = Action::make('edit')
                ->label($readOnly ? 'hata::actions.view' : null)
                ->icon($readOnly ? 'eye' : 'pencil-square')
                ->url($editUrl)
                ->visible($outside)
                ->guard(static fn (Model $record, HataUser $user, ?ListContext $context): bool => ($owner = $editPageOf($context, $record)) !== null
                    && $owner->allows('view', $user, $record)
                    && (($owner === $context?->resource && $owner->readOnly()) || $owner->allows('edit', $user, $record)));

            // a record the user may view but not edit (a stronger user, the super-admin role) opens read-only
            $actions['view'] = Action::make('view')
                ->icon('eye')
                ->url($editUrl)
                ->visible($outside)
                ->guard(static fn (Model $record, HataUser $user, ?ListContext $context): bool => ($owner = $editPageOf($context, $record)) !== null
                    && ! ($owner === $context?->resource && $owner->readOnly())
                    && $owner->allows('view', $user, $record)
                    && ! $owner->allows('edit', $user, $record));
        }

        if ($offersPublic) {
            $actions['viewOnSite'] = Action::make('viewOnSite')
                ->icon('arrow-top-right-on-square')
                ->url(static fn (Model $record, ?ListContext $context): string => (string) self::owner($context, $record)?->getPublicUrl($record), shouldOpenInNewTab: true)
                ->visible($outside)
                // in a switched-off language the item says so, and leads nowhere
                ->disabled(static fn (Model $record, ?ListContext $context): bool => ($owner = self::owner($context, $record)) !== null && ! ViewOnSite::rowLanguageOn($owner, $record))
                ->tooltip(static fn (Model $record, ?ListContext $context): ?string => ($owner = self::owner($context, $record)) !== null && ! ViewOnSite::rowLanguageOn($owner, $record) ? 'hata::content.form.language_off' : null)
                ->guard(static fn (Model $record, HataUser $user, ?ListContext $context): bool => ($owner = self::owner($context, $record)) !== null
                    && ($owner === $context?->resource || ViewOnSite::offeredBy($owner))
                    && ViewOnSite::rowAllows($owner, $record, $user)
                    && (string) $owner->getPublicUrl($record) !== '');
        }

        if ($publishing) {
            $edits = static fn (Model $record, HataUser $user, ?ListContext $context): bool => ($owner = self::owner($context, $record)) !== null
                && $owner->publishesInForm()
                && $owner->allows('edit', $user, $record);

            $actions['publish'] = Action::make('publish')
                ->icon('eye')
                ->visible($outside)
                ->guard(static fn (Model $record, HataUser $user, ?ListContext $context): bool => $edits($record, $user, $context)
                    && ! in_array(self::state($record), [null, EntryState::Published], true))
                ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(PublishRecord::class)($record, $user, $context));

            $actions['unpublish'] = Action::make('unpublish')
                ->icon('eye-slash')
                ->visible($outside)
                ->guard(static fn (Model $record, HataUser $user, ?ListContext $context): bool => $edits($record, $user, $context)
                    && in_array(self::state($record), [EntryState::Published, EntryState::Scheduled], true))
                ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(UnpublishRecord::class)($record, $user, $context));
        }

        $actions['delete'] = Action::make('delete')
            ->icon('trash')
            ->color('danger')
            ->visible($outside)
            ->guard(self::allows('delete'))
            ->requiresConfirmation()
            ->modalHeading($trashes ? 'hata::resources.trash.move_heading' : 'hata::resources.actions.delete_heading')
            ->modalDescription(static function (Model $record, HataUser $user, ?ListContext $context) use ($resource, $trashes, $denial, $below): string {
                $refusal = $denial($record, $user, $context);

                if ($refusal !== null) {
                    return $refusal;
                }

                $title = $resource->getRecordTitle($record);
                $text = $trashes
                    ? trans_choice('hata::resources.trash.move_confirm', (int) config('hata.content.trash_days'), ['title' => $title])
                    : (string) __('hata::resources.actions.delete_confirm', ['title' => $title]);
                $count = $trashes ? $below($record) : 0;

                return $count > 0 ? $text.' '.trans_choice('hata::resources.trash.with_descendants', $count) : $text;
            })
            ->modalSubmitActionLabel($trashes ? 'hata::resources.trash.move' : 'hata::actions.delete')
            // why the record may not be deleted (`Resource::deletionDenial()`): the modal says so, with no Submit
            ->modalSubmitAction(static fn (Model $record, HataUser $user, ?ListContext $context): bool => $denial($record, $user, $context) === null)
            ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(DeleteRecord::class)($record, $user, $context));

        if ($trashes) {
            $actions['restore'] = Action::make('restore')
                ->icon('arrow-uturn-left')
                ->visible($inTrash)
                ->belongsToTrash()
                ->guard(self::allows('edit'))
                ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(RestoreRecord::class)($record, $user, $context));

            $actions['forceDelete'] = Action::make('forceDelete')
                ->icon('trash')
                ->color('danger')
                ->visible($inTrash)
                ->belongsToTrash()
                ->guard(self::allows('delete'))
                ->requiresConfirmation()
                ->modalHeading('hata::resources.trash.delete_heading')
                ->modalDescription(static function (Model $record) use ($resource, $below): string {
                    $text = (string) __('hata::resources.trash.delete_record_confirm', ['title' => $resource->getRecordTitle($record)]);
                    $count = $below($record);

                    return $count > 0 ? $text.' '.trans_choice('hata::resources.trash.with_descendants', $count) : $text;
                })
                ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(ForceDeleteRecord::class)($record, $user, $context));
        }

        return $actions;
    }

    /**
     * @return array<string, BulkAction>
     */
    public static function bulk(Resource $resource): array
    {
        $trashes = $resource->trashes();
        $outside = static fn (?ListContext $context): bool => ! ($context?->isTrash() ?? false);
        $inTrash = static fn (?ListContext $context): bool => $trashes && ($context?->isTrash() ?? false);
        $may = static fn (string $ability): Closure => static fn (HataUser $user, ?ListContext $context): bool => $context?->resource?->allows($ability, $user) ?? false;
        $actions = [];

        $actions['delete'] = BulkAction::make('delete')
            ->icon('trash')
            ->color('danger')
            ->visible($outside)
            ->guard($may('delete'))
            ->requiresConfirmation()
            ->modalHeading(static fn (?Collection $records): string => $trashes ? trans_choice('hata::resources.trash.move_many_heading', $records?->count() ?? 0) : (string) __('hata::actions.delete'))
            ->modalDescription(static fn (?Collection $records): string => $trashes
                ? trans_choice('hata::resources.trash.move_many_confirm', (int) config('hata.content.trash_days'))
                : trans_choice('hata::common.bulk.confirm', $records?->count() ?? 0))
            ->modalSubmitActionLabel($trashes ? 'hata::resources.trash.move' : 'hata::actions.delete')
            ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(DeleteRecord::class)($records, $user, $context));

        if ($resource->publishes() && $resource->publishesInForm()) {
            $actions['publish'] = BulkAction::make('publish')
                ->icon('eye')
                ->visible($outside)
                ->guard($may('edit'))
                ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(PublishRecord::class)($records, $user, $context));

            $actions['unpublish'] = BulkAction::make('unpublish')
                ->icon('eye-slash')
                ->visible($outside)
                ->guard($may('edit'))
                ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(UnpublishRecord::class)($records, $user, $context));
        }

        if ($trashes) {
            $actions['restore'] = BulkAction::make('restore')
                ->icon('arrow-uturn-left')
                ->visible($inTrash)
                ->belongsToTrash()
                ->guard($may('edit'))
                ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(RestoreRecord::class)($records, $user, $context));

            $actions['forceDelete'] = BulkAction::make('forceDelete')
                ->icon('trash')
                ->color('danger')
                ->visible($inTrash)
                ->belongsToTrash()
                ->guard($may('delete'))
                ->requiresConfirmation()
                ->modalHeading('hata::resources.trash.delete_heading')
                ->modalDescription('hata::resources.trash.delete_many_confirm')
                ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(ForceDeleteRecord::class)($records, $user, $context));
        }

        return $actions;
    }

    /**
     * The resource that owns the row's record (the list's, or a group's member), or null when none does.
     */
    public static function owner(?ListContext $context, Model $record): ?Resource
    {
        try {
            return $context?->resource?->recordResource($record);
        } catch (AuthorizationException) {
            return null;
        }
    }

    /**
     * Hata's permission of a record action: the record's own resource allows it.
     */
    private static function allows(string $ability): Closure
    {
        return static fn (Model $record, HataUser $user, ?ListContext $context): bool => self::owner($context, $record)?->allows($ability, $user, $record) ?? false;
    }

    private static function state(Model $record): ?EntryState
    {
        $state = method_exists($record, 'state') ? $record->state() : null;

        return $state instanceof EntryState ? $state : null;
    }
}
