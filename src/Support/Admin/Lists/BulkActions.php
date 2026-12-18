<?php

namespace Hata\Support\Admin\Lists;

use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;

/**
 * The bulk bar buttons of the admin lists, aimed with `Hata::bulkActions('resources.users')` (or `content.*`, `content.posts`, …).
 *
 * @extends TargetedRegistry<BulkActionRegistry>
 */
final class BulkActions extends TargetedRegistry
{
    public function name(): string
    {
        return 'bulk action';
    }

    /**
     * The actions this list shows the user, in order: those they have the permission for and that are visible in the
     * list's tab (by default every tab but the trash). `$own` are the list's own, which the target's calls change (a
     * relation manager's, `TargetedRegistry::resolve()`).
     *
     * @param  list<BulkAction>  $own
     * @return list<BulkAction>
     */
    public function for(HataUser $user, ListContext $context, array $own = []): array
    {
        return array_values(array_filter(
            $this->resolve($context->target, $own)->entriesFor($user, $context),
            fn (BulkAction $action): bool => $action->visibleIn !== null ? (bool) ($action->visibleIn)($context) : ! $context->isTrash(),
        ));
    }

    /**
     * A Hata page's table selects no rows, so `pages.*` and `pages.<page key>` take no bulk action.
     */
    protected function validTarget(string $target): bool
    {
        return ! str_starts_with($target, 'pages.') && parent::validTarget($target);
    }

    protected function validTargets(): string
    {
        return implode(', ', [...self::PLAIN_TARGETS, 'content.*', 'content.@records', 'content.@taxonomies', 'content.@blocks', 'content.<type key>', 'resources.*', 'resources.<resource key>', 'relations.*', 'relations.<resource key>.<relationship>'])
            .' (a Hata page\'s table selects no rows, so pages.* and pages.<page key> take no bulk action)';
    }

    protected function newRegistry(): Registry
    {
        return new BulkActionRegistry;
    }

    /**
     * A table widget's table has no filters or bulk actions of a module's: only its columns and row actions.
     */
    protected function widgetTargetProblem(): string
    {
        return 'a table widget reads only its columns and row actions.';
    }
}
