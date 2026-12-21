<?php

namespace Hata\Actions;

use Closure;
use Hata\Actions\Registry\ActionEntry;
use Hata\Actions\Registry\ActionMap;
use Hata\Actions\Registry\ActionRegistries;
use InvalidArgumentException;

/**
 * The actions of one placement of one owner (a resource's rows, a page's header, a manager's selection bar …), in
 * order, built by one pipeline for every placement and owner:
 *
 * 1. the **base list**: the owner's built-ins for that placement (Hata's Edit, Delete, …), keyed by name; the optional
 *    ones (`$optional`) start off;
 * 2. the **owner's map** (`recordActions()`, `getHeaderActions()`, …): `'delete' => false` drops a built-in,
 *    `'replicate' => true` turns an optional one on, `'delete' => fn (Action $action) => …` changes it (in place, or
 *    returning another of the same class and name, which keeps the built-in's guard), an unkeyed `Action::make('stamp')`
 *    (or `ActionGroup`) adds one after them; a name with no built-in, or an action of the wrong kind for the
 *    placement, is refused naming the owner;
 * 3. the **registries** of the targets (`Hata::recordActions('resources.*')` …): adds, then changes, then removals, each
 *    from the widest target to the narrowest; a change or removal that matches nothing is skipped quietly.
 *
 * Orders: the built-ins 10, 20, …; a module's add 100 by default; the owner's own from 200. Every action is a copy (a
 * registry's own is never changed by a request), labelled by the owner's lines (`$lines.<name>`) unless it has
 * `label()`. Code only, no query: built once per request and placement (`InteractsWithActions`).
 */
final class ActionList
{
    /**
     * @param  list<Action|ActionGroup>  $items
     */
    private function __construct(private readonly array $items) {}

    /**
     * @param  array<string, Action>  $base  the owner's built-ins for the placement, keyed by name
     * @param  array<array-key, mixed>  $map  the owner's override map
     * @param  string  $placement  an `ActionPlace` value (`record`, `bulk`, `toolbar`, `header`, `form`, …)
     * @param  list<string>  $targets  the targets whose registries apply (each with its wider ones); none for none
     * @param  string  $owner  the owner as messages name it (`the resource [notes]`)
     * @param  string|null  $lines  the owner's translation lines of its actions (`hata_resources.notes.actions`)
     * @param  list<string>  $optional  the built-ins that are off until the map turns them on
     * @param  string|null  $page  a header placement's page (`index`, `create`, `edit`)
     * @param  bool  $expanded  `$targets` are the exact targets to read, widest first, not each widened by its chain (a
     *                          relation manager's: the related resource's own and its own, never `resources.*`)
     * @param  list<string>  $known  built-ins the owner may have that this base does not hold (a resource without a
     *                               trash has no `restore`): the map may name them, and they are skipped
     *
     * @throws InvalidArgumentException when the map names an action the owner has not, holds something else, or an
     *                                  action does not fit the placement (`Action::problemIn()`)
     */
    public static function compile(array $base, array $map, string $placement, array $targets, string $owner, ?string $lines = null, array $optional = [], ?string $page = null, bool $expanded = false, array $known = []): self
    {
        $place = ActionPlace::tryFrom($placement) ?? throw new InvalidArgumentException("There is no action placement [{$placement}].");
        $where = ucfirst($owner).'\'s '.$placement.' actions';
        $on = array_diff_key($base, array_flip($optional));
        $added = [];

        foreach ($map as $key => $value) {
            if (is_int($key)) {
                $added[] = $value instanceof Action || $value instanceof ActionGroup ? $value : throw self::notAnAction($where, $key, $value);

                continue;
            }

            if (! isset($base[$key]) && in_array($key, $known, true)) {
                continue;
            }

            if (! isset($base[$key])) {
                throw self::unknownBuiltIn($where, $key, array_keys($base));
            }

            match (true) {
                $value === false => $on = array_diff_key($on, [$key => true]),
                $value === true => $on[$key] = $on[$key] ?? $base[$key],
                $value instanceof Closure => $on[$key] = ActionMap::apply($value, $on[$key] ?? $base[$key], $where),
                default => throw self::badOverride($where, $key, $value),
            };
        }

        // the built-ins in their own order, whatever order the map turned them on in
        $on = array_intersect_key(array_replace($base, $on), $on);
        $entries = [];
        $groups = [];
        $names = [];
        $index = 0;

        foreach ($on as $action) {
            $entries[] = new ActionEntry(self::checked(clone $action, $place, $where, $names), (++$index) * 10, $page);
        }

        foreach ($added as $position => $item) {
            $order = 200 + $position * 10;

            if ($item instanceof ActionGroup) {
                $groups[] = [$item->withActions(array_map(fn (Action $action): Action => self::checked(clone $action, $place, $where, $names), $item->getActions())), $order];
            } else {
                $entries[] = new ActionEntry(self::checked(clone $item, $place, $where, $names), $order, $page);
            }
        }

        $resolved = $entries;

        if ($targets !== [] && in_array($place, ActionRegistries::PLACES, true)) {
            $registry = app(ActionRegistries::class)->for($place);

            if (! $registry->isEmpty()) {
                $links = $expanded ? array_values(array_unique($targets)) : array_values(array_unique(array_merge(...array_map($registry->chain(...), $targets))));
                $resolved = array_values(array_filter(
                    $registry->resolveLinks($links, $entries)->all(),
                    fn (ActionEntry $entry): bool => $entry->page === null || $entry->page === $page,
                ));
            } else {
                usort($resolved, fn (ActionEntry $a, ActionEntry $b): int => $a->order <=> $b->order);
            }
        }

        $items = [];

        foreach ($resolved as $entry) {
            $items[] = [clone $entry->action, $entry->order];
        }

        foreach ($groups as $group) {
            $items[] = $group;
        }

        // stable: equal orders keep the order they came in
        $positions = array_keys($items);
        array_multisort(array_column($items, 1), SORT_ASC, $positions, SORT_ASC, $items);

        $list = array_map(fn (array $item): Action|ActionGroup => $item[0], $items);

        if ($lines !== null) {
            foreach (self::flatten($list) as $action) {
                $action->labelKeys(["{$lines}.{$action->getName()}"]);
            }
        }

        return new self($list);
    }

    /**
     * Checks an owner's override map when the owner registers, as `compile()` would refuse it, without building a list:
     * a key naming none of `$names`, a value that is not true, false or a closure, something unkeyed that is not an
     * action, an unkeyed action that does not fit the placement (`Action::problemIn()`) or whose name another holds
     * (a built-in left on, or another added one). Its closures are not run (they change the built-ins per request), and
     * no action is built or copied: a few microseconds a map.
     *
     * @param  list<string>  $names  every built-in the owner may have in the placement, all taken as on
     * @param  array<array-key, mixed>  $map
     *
     * @throws InvalidArgumentException naming the owner
     */
    public static function check(array $names, array $map, string $placement, string $owner): void
    {
        $place = ActionPlace::tryFrom($placement) ?? throw new InvalidArgumentException("There is no action placement [{$placement}].");
        $where = ucfirst($owner).'\'s '.$placement.' actions';
        $taken = array_fill_keys($names, true);
        $added = [];

        foreach ($map as $key => $value) {
            if (is_int($key)) {
                $added[] = $value instanceof Action || $value instanceof ActionGroup ? $value : throw self::notAnAction($where, $key, $value);

                continue;
            }

            if (! in_array($key, $names, true)) {
                throw self::unknownBuiltIn($where, $key, $names);
            }

            match (true) {
                $value === false => $taken = array_diff_key($taken, [$key => true]),
                $value === true, $value instanceof Closure => null,
                default => throw self::badOverride($where, $key, $value),
            };
        }

        foreach ($added as $item) {
            foreach ($item instanceof ActionGroup ? $item->getActions() : [$item] as $action) {
                self::checked($action, $place, $where, $taken);
            }
        }
    }

    /**
     * A list of actions as they are, for an owner whose actions need no pipeline (a modal's footer).
     *
     * @param  list<Action|ActionGroup>  $items
     */
    public static function of(array $items): self
    {
        return new self($items);
    }

    /**
     * The actions and groups, in order.
     *
     * @return list<Action|ActionGroup>
     */
    public function all(): array
    {
        return $this->items;
    }

    /**
     * Every action, a group's in its place.
     *
     * @return list<Action>
     */
    public function actions(): array
    {
        return self::flatten($this->items);
    }

    /**
     * The action of this name (a group's too), or null.
     */
    public function find(string $name): ?Action
    {
        foreach ($this->actions() as $action) {
            if ($action->getName() === $name) {
                return $action;
            }
        }

        return null;
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * @param  list<Action|ActionGroup>  $items
     * @return list<Action>
     */
    private static function flatten(array $items): array
    {
        $actions = [];

        foreach ($items as $item) {
            array_push($actions, ...($item instanceof ActionGroup ? $item->getActions() : [$item]));
        }

        return $actions;
    }

    private static function notAnAction(string $where, int $key, mixed $value): InvalidArgumentException
    {
        return new InvalidArgumentException("{$where} hold ".get_debug_type($value)." at [{$key}]: add an Action (or an ActionGroup), or key a built-in action by its name (true, false or a closure).");
    }

    /**
     * @param  list<string>  $builtIns
     */
    private static function unknownBuiltIn(string $where, string $key, array $builtIns): InvalidArgumentException
    {
        $known = $builtIns === [] ? 'it has none here' : 'they are ['.implode(', ', $builtIns).']';

        return new InvalidArgumentException("{$where} name the action [{$key}], which is none of the built-in ones: {$known}. Add your own unkeyed (Action::make('{$key}')).");
    }

    private static function badOverride(string $where, string $key, mixed $value): InvalidArgumentException
    {
        return new InvalidArgumentException("{$where} give the action [{$key}] ".get_debug_type($value).': give true (turn it on), false (drop it) or a closure that changes it.');
    }

    /**
     * The action when it fits the placement and its name is new in the list.
     *
     * @param  array<string, true>  $names
     *
     * @throws InvalidArgumentException naming the owner
     */
    private static function checked(Action $action, ActionPlace $place, string $where, array &$names): Action
    {
        $name = $action->getName();
        $problem = $action->problemIn($place) ?? $action->footerProblem();

        if ($problem !== null) {
            throw new InvalidArgumentException("{$where}: the action [{$name}] {$problem}");
        }

        if (isset($names[$name])) {
            throw new InvalidArgumentException("{$where} hold two actions named [{$name}]: the runner finds an action by its name. Rename one.");
        }

        $names[$name] = true;

        return $action;
    }
}
