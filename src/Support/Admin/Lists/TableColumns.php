<?php

namespace Hata\Support\Admin\Lists;

use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;

/**
 * The columns of the admin lists, aimed with `Hata::columns('resources.users')` (or `content.*`, `content.posts`, …).
 *
 * @extends TargetedRegistry<TableColumnRegistry>
 */
final class TableColumns extends TargetedRegistry
{
    public function name(): string
    {
        return 'list column';
    }

    /**
     * The columns this user sees on this list, in order; `$own` are the list's own, which the target's calls change
     * (a table widget's, `TargetedRegistry::resolve()`).
     *
     * @param  list<TableColumn>  $own
     * @return list<TableColumn>
     */
    public function for(HataUser $user, ListContext $context, array $own = []): array
    {
        $registry = $this->resolve($context->target, $own);

        $columns = array_filter(
            $registry->entriesFor($user, $context),
            fn (TableColumn $column): bool => $column->visibleIn === null || (bool) ($column->visibleIn)($context),
        );

        return array_values(array_map(
            fn (TableColumn $column): TableColumn => $column->heading !== null && ($heading = ($column->heading)($context)) !== null
                ? $column->with(label: $heading)
                : $column,
            $columns,
        ));
    }

    /**
     * A table widget's columns and actions are read under `widgets.<key>`.
     */
    protected function readsWidgetTargets(): bool
    {
        return true;
    }

    protected function newRegistry(): Registry
    {
        return new TableColumnRegistry;
    }
}
