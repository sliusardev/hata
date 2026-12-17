<?php

namespace Hata\Support\Admin\Lists;

use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;

/**
 * The "⋮" menu items of the admin lists, aimed with `Hata::rowActions('resources.users')` (or `content.*`, `content.posts`, …).
 *
 * @extends TargetedRegistry<RowActionRegistry>
 */
final class RowActions extends TargetedRegistry
{
    public function name(): string
    {
        return 'row action';
    }

    /**
     * The actions this list shows, in order: those visible in its tab (by default every tab but the trash). Whether
     * a user may take one on a given record is `RowAction::allows()`. `$own` are the list's own, which the target's
     * calls change (a table widget's, `TargetedRegistry::resolve()`).
     *
     * @param  list<RowAction>  $own
     * @return list<RowAction>
     */
    public function for(HataUser $user, ListContext $context, array $own = []): array
    {
        return array_values(array_filter(
            $this->resolve($context->target, $own)->entriesFor($user),
            fn (RowAction $action): bool => $action->visibleIn !== null ? (bool) ($action->visibleIn)($context) : ! $context->isTrash(),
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
        return new RowActionRegistry;
    }
}
