<?php

namespace Hata\Actions\Concerns;

use Closure;
use Hata\Actions\Action;
use Hata\Actions\Exceptions\Halt;
use Hata\Forms\Form;

/**
 * An action's lifecycle: its hooks around the form and the call, `halt()` and `cancel()`, and the call itself.
 *
 * @mixin Action
 */
trait HasLifecycle
{
    /**
     * @var array<string, list<Closure>>
     */
    protected array $hooks = [];

    public function before(Closure $callback): static
    {
        return $this->hook('before', $callback);
    }

    public function after(Closure $callback): static
    {
        return $this->hook('after', $callback);
    }

    public function beforeFormFilled(Closure $callback): static
    {
        return $this->hook('beforeFormFilled', $callback);
    }

    public function afterFormFilled(Closure $callback): static
    {
        return $this->hook('afterFormFilled', $callback);
    }

    public function beforeFormValidated(Closure $callback): static
    {
        return $this->hook('beforeFormValidated', $callback);
    }

    public function afterFormValidated(Closure $callback): static
    {
        return $this->hook('afterFormValidated', $callback);
    }

    /**
     * Whether any hook was given (`before()`, `after()`, …).
     */
    public function hasHooks(): bool
    {
        return $this->hooks !== [];
    }

    /**
     * Stops the action: its modal stays open, with its data (Filament's).
     *
     * @throws Halt always
     */
    public function halt(): never
    {
        throw new Halt;
    }

    /**
     * Stops the action and closes its modal (Filament's).
     *
     * @throws Halt always
     */
    public function cancel(): never
    {
        throw new Halt(closesModal: true);
    }

    /**
     * Calls the hooks of one stage (`before`, `afterFormFilled`, …), in the order they were given.
     *
     * @internal the runner
     */
    public function callHooks(string $stage): void
    {
        foreach ($this->hooks[$stage] ?? [] as $hook) {
            $this->evaluate($hook);
        }
    }

    /**
     * Runs the action's closure (`before`, the action, `after`): what the closure returned.
     *
     * @internal the runner
     */
    public function call(): mixed
    {
        $this->callHooks('before');
        $result = $this->actionCallback !== null ? $this->evaluate($this->actionCallback) : null;
        $this->callHooks('after');

        return $result;
    }

    protected function hook(string $stage, Closure $callback): static
    {
        $this->hooks[$stage][] = $callback;

        return $this;
    }
}
