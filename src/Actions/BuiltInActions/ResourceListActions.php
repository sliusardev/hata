<?php

namespace Hata\Actions\BuiltInActions;

use Closure;
use Hata\Actions\Action;
use Hata\Actions\ActionList;
use Hata\Actions\BulkAction;
use Hata\Actions\CreateAction;
use Hata\Actions\DeleteAction;
use Hata\Actions\DeleteBulkAction;
use Hata\Actions\EditAction;
use Hata\Actions\ForceDeleteAction;
use Hata\Actions\ForceDeleteBulkAction;
use Hata\Actions\PublishAction;
use Hata\Actions\PublishBulkAction;
use Hata\Actions\RestoreAction;
use Hata\Actions\RestoreBulkAction;
use Hata\Actions\UnpublishAction;
use Hata\Actions\UnpublishBulkAction;
use Hata\Actions\ViewAction;
use Hata\Actions\ViewOnSiteAction;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Support\Resources\ViewOnSite;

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
        'form' => ['save', 'cancel'],
    ];

    /**
     * The built-ins of each of the resource's pages' title rows (`getHeaderActions($page)`): a page's map may name
     * only its own.
     */
    public const array HEADER_NAMES = [
        'index' => ['create'],
        'create' => [],
        'edit' => ['viewOnSite', 'delete', 'restore', 'forceDelete'],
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
        foreach (['record' => $resource->recordActions(), 'bulk' => $resource->bulkActions(), 'toolbar' => $resource->toolbarActions(), 'form' => $resource->getFormActions()] as $placement => $map) {
            self::checkMap($resource, $placement, self::NAMES[$placement], $map);
        }

        foreach (self::HEADER_NAMES as $page => $names) {
            self::checkMap($resource, 'header', $names, $resource->getHeaderActions($page), $page);
        }
    }

    /**
     * @param  list<string>  $names
     * @param  array<array-key, mixed>  $map
     */
    private static function checkMap(Resource $resource, string $placement, array $names, array $map, ?string $page = null): void
    {
        $base = [];

        foreach ($names as $name) {
            $base[$name] = ($placement === 'bulk' ? BulkAction::make($name) : Action::make($name))->action(static fn (): null => null);
        }

        ActionList::compile($base, array_map(static fn (mixed $value): mixed => $value instanceof Closure ? true : $value, $map), $placement, [], "the resource [{$resource->key()}]", page: $page);
    }

    /**
     * The built-ins of one of the resource's pages' title row: `index` `create` (not on a group's list, which draws
     * its members' own control); `edit` is the record page's (`ResourceFormPage`).
     *
     * @return array<string, Action>
     */
    public static function indexHeader(Resource $resource): array
    {
        return $resource->isGroup() ? [] : ['create' => CreateAction::make()->resource($resource)];
    }

    /**
     * @return array<string, Action>
     */
    public static function record(Resource $resource): array
    {
        $offersPublic = $resource instanceof ResourceGroup
            ? array_any($resource->members(), ViewOnSite::offeredBy(...))
            : ViewOnSite::offeredBy($resource);
        $actions = [];

        if ($resource->isGroup() || $resource->hasPage('edit')) {
            $actions['edit'] = EditAction::make()->resource($resource);
            // a record the user may view but not edit (a stronger user, the super-admin role) opens read-only
            $actions['view'] = ViewAction::make()->resource($resource);
        }

        if ($offersPublic) {
            $actions['viewOnSite'] = ViewOnSiteAction::make()->resource($resource);
        }

        if ($resource->publishes() && $resource->publishesInForm()) {
            $actions['publish'] = PublishAction::make()->resource($resource);
            $actions['unpublish'] = UnpublishAction::make()->resource($resource);
        }

        $actions['delete'] = DeleteAction::make()->resource($resource);

        if ($resource->trashes()) {
            $actions['restore'] = RestoreAction::make()->resource($resource);
            $actions['forceDelete'] = ForceDeleteAction::make()->resource($resource);
        }

        return $actions;
    }

    /**
     * @return array<string, BulkAction>
     */
    public static function bulk(Resource $resource): array
    {
        $actions = ['delete' => DeleteBulkAction::make()->resource($resource)];

        if ($resource->publishes() && $resource->publishesInForm()) {
            $actions['publish'] = PublishBulkAction::make()->resource($resource);
            $actions['unpublish'] = UnpublishBulkAction::make()->resource($resource);
        }

        if ($resource->trashes()) {
            $actions['restore'] = RestoreBulkAction::make()->resource($resource);
            $actions['forceDelete'] = ForceDeleteBulkAction::make()->resource($resource);
        }

        return $actions;
    }
}
