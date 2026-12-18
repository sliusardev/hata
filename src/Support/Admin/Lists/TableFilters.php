<?php

namespace Hata\Support\Admin\Lists;

use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;

/**
 * The filters of the admin lists, aimed with `Hata::filters('resources.users')` (or `content.*`, `content.posts`, …).
 *
 * @extends TargetedRegistry<TableFilterRegistry>
 */
final class TableFilters extends TargetedRegistry
{
    public function name(): string
    {
        return 'list filter';
    }

    /**
     * The filters this user sees on this list, in order; `$own` are the list's own, which the target's calls change (a
     * relation manager's, `TargetedRegistry::resolve()`).
     *
     * @param  list<TableFilter>  $own
     * @return list<TableFilter>
     */
    public function for(HataUser $user, ListContext $context, array $own = []): array
    {
        $registry = $this->resolve($context->target, $own);

        return array_values(array_filter(
            $registry->entriesFor($user, $context),
            fn (TableFilter $filter): bool => $filter->visibleIn === null || (bool) ($filter->visibleIn)($context),
        ));
    }

    protected function newRegistry(): Registry
    {
        return new TableFilterRegistry;
    }

    /**
     * A table widget's table has no filters or bulk actions of a module's: only its columns and row actions.
     */
    protected function widgetTargetProblem(): string
    {
        return 'a table widget reads only its columns, record actions and toolbar actions.';
    }
}
