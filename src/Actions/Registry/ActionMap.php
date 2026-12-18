<?php

namespace Hata\Actions\Registry;

use Closure;
use Hata\Actions\Action;
use Hata\Support\Evaluator;
use InvalidArgumentException;

/**
 * How a closure changes an action, in an owner's override map (`'delete' => fn (Action $action) => …`) and in a
 * module's `modify()`: the closure gets the action by its parameter's type or name (`$action`), changes it in place
 * (returning nothing or the action) or returns another of the same class and name, which keeps the built-in's guard.
 * A closure typed for another kind of action, or one returning something else, is refused naming the owner.
 *
 * @internal
 */
final class ActionMap
{
    /**
     * The action the closure leaves; with `$quiet`, null (instead of an exception) when the closure is typed for
     * another kind of action (a module's `modify()` on a target whose actions of that name differ). A closure that
     * returns something else is always refused.
     *
     * @throws InvalidArgumentException when the closure returns something else, or is typed for another kind and
     *                                  `$quiet` is false
     */
    public static function apply(Closure $change, Action $action, string $owner, bool $quiet = false): ?Action
    {
        $type = Evaluator::firstParameterClass($change);
        $name = $action->getName();

        if ($type !== null && ! $action instanceof $type) {
            return $quiet ? null : throw new InvalidArgumentException("{$owner} changes the action [{$name}] with a closure for [{$type}], but the action is a [".$action::class.']: type the closure for the action\'s class.');
        }

        $result = Evaluator::evaluate($change, ['action' => $action], [Action::class => $action]);

        if ($result === null || $result === $action) {
            return $action;
        }

        if ($result instanceof Action && $result::class === $action::class && $result->getName() === $name) {
            return $result->guardLike($action);
        }

        throw new InvalidArgumentException("{$owner} changes the action [{$name}] into ".($result instanceof Action ? 'the ['.$result::class.'] ['.$result->getName().']' : get_debug_type($result)).': return the same kind of action with the same name, or change it in place.');
    }
}
