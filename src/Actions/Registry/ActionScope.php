<?php

namespace Hata\Actions\Registry;

use Closure;
use Hata\Actions\Action;

/**
 * The calls of `Hata::recordActions()` and the other action registries: each is recorded for every target of the
 * scope, in call order.
 */
final class ActionScope
{
    /**
     * @param  list<string>  $targets
     */
    public function __construct(private readonly ActionRegistry $registry, private readonly array $targets, private readonly ?string $page = null) {}

    /**
     * Adds an action at an order: the owner's built-ins are below 100, its own from 200, so a module's sits between by
     * default. An action of the same name as one already there replaces it.
     */
    public function add(Action $action, int $order = 100): static
    {
        return $this->record('add', new ActionEntry($action, $order, $this->page));
    }

    /**
     * Changes the action of this name wherever the targets list it (Hata's built-in or another module's): the closure
     * gets a copy, by its parameter's type or as `$action`, and changes it in place or returns another of the same
     * class and name.
     *
     * @param  Closure(never): mixed  $change
     */
    public function modify(string $name, Closure $change): static
    {
        return $this->record('modify', [$name, $this->registry->entryChange($name, $change)]);
    }

    public function remove(string $name): static
    {
        return $this->record('remove', $name);
    }

    private function record(string $operation, mixed $payload): static
    {
        foreach ($this->targets as $target) {
            $this->registry->record($target, $operation, $payload);
        }

        return $this;
    }
}
