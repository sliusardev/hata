<?php

namespace Hata\Actions\Registry;

use Closure;
use Hata\Actions\Action;
use Hata\Support\Admin\Registry\Entry;

/**
 * How a placement's registry keeps one action (`ActionRegistry`), so the shared registry base orders, replaces,
 * modifies and removes it: the action itself, its order, and for a header action the page it is for (null: every
 * page). An action's checks are its own (`visible()`, `authorize()`), so the entry has no permission.
 *
 * @internal
 */
final readonly class ActionEntry implements Entry
{
    public string $key;

    public string|Closure|null $permission;

    public function __construct(public Action $action, public int $order = 100, public ?string $page = null)
    {
        $this->key = $action->getName();
        $this->permission = null;
    }

    /**
     * The entry with its action changed by a closure that receives a copy (the registry's own is never changed): the
     * same entry when the closure changed it in place or gave another action of the same class and name, null when the
     * closure is typed for another kind of action; a closure that gives something else is refused (naming the key).
     *
     * @param  Closure(never): mixed  $change
     */
    public function changedBy(Closure $change, string $owner): ?self
    {
        $copy = clone $this->action;
        $changed = ActionMap::apply($change, $copy, $owner, quiet: true);

        if ($changed === null) {
            return null;
        }

        return new self($changed, $this->order, $this->page);
    }
}
