<?php

namespace Hata\Actions\Registry;

use Hata\Actions\Action;
use Hata\Actions\ActionPlace;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;

/**
 * The actions modules add to one placement of the admin's lists and pages (`Hata::recordActions()`,
 * `bulkActions()`, `toolbarActions()`, `headerActions()`, `formActions()`), aimed at targets as the other list
 * registries are (`resources.*`, `resources.<key>`, `content.*`, `content.<type>`, `pages.<key>`, `relations.*`,
 * `relations.<resource>.<relationship>`, `widgets.<key>`). `add()` an `Action` (with an order: 100 by default, after
 * the owner's built-ins and before its own), `modify()` one by name, `remove()` one by name; a call that matches
 * nothing is skipped quietly (a site that dropped the built-in left it nothing to change). Read by
 * `Hata\Actions\ActionList::compile()` after the owner's base list and override map.
 *
 * @extends TargetedRegistry<ActionEntries>
 */
final class ActionRegistry extends TargetedRegistry
{
    public function __construct(public readonly ActionPlace $place) {}

    public function name(): string
    {
        return $this->place->value.' action';
    }

    /**
     * Starts a call aimed at one or several targets; a header action may be for one page of a resource (`index`,
     * `create`, `edit`; null for every page).
     *
     * @param  string|list<string>  $targets
     */
    public function scope(string|array $targets, ?string $page = null): ActionScope
    {
        // the same validation as on(), whose scope takes registry entries
        $this->on($targets);

        return new ActionScope($this, array_values(array_filter((array) $targets, fn (string $target): bool => $this->targetProblem($target) === null)), $page);
    }

    /**
     * Every placement's actions may be aimed at a table widget's target (its record and toolbar actions).
     */
    protected function readsWidgetTargets(): bool
    {
        return $this->place !== ActionPlace::Form && $this->place !== ActionPlace::Bulk;
    }

    protected function widgetTargetProblem(): string
    {
        return 'a table widget reads only its columns, record actions and toolbar actions.';
    }

    /**
     * A Hata page's table selects no rows: `pages.*` and `pages.<key>` take no bulk action.
     */
    protected function validTarget(string $target): bool
    {
        return ! ($this->place === ActionPlace::Bulk && str_starts_with($target, 'pages.')) && parent::validTarget($target);
    }

    protected function newRegistry(): Registry
    {
        return new ActionEntries($this->place);
    }

    /**
     * The changes a module's `modify()` makes, as the shared base applies them: to a copy of the entry's action.
     *
     * @param  \Closure(never): mixed  $change
     * @return \Closure(ActionEntry): ?ActionEntry
     *
     * @internal
     */
    public function entryChange(string $name, \Closure $change): \Closure
    {
        return fn (ActionEntry $entry): ?ActionEntry => $entry->changedBy($change, "The {$this->name()} registry's modify('{$name}')");
    }
}
