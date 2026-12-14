<?php

namespace Hata\Support\Admin\Registry;

use Closure;

/**
 * The calls of `TargetedRegistry::on()`: each is recorded for every target of the scope, in call order.
 */
final class TargetScope
{
    /**
     * @param  TargetedRegistry<Registry<Entry>>  $registry
     * @param  list<string>  $targets
     */
    public function __construct(private readonly TargetedRegistry $registry, private readonly array $targets) {}

    /**
     * Adds an entry; a registry whose entries are a closure (the public hooks) also takes a key and the closure:
     * `add('related', fn (array $context): array => [...])`.
     */
    public function add(Entry|string $entry, ?Closure $callback = null): static
    {
        $entry = is_string($entry) ? $this->registry->entryFrom($entry, $callback) : $entry;

        return $entry === null ? $this : $this->record('add', $entry);
    }

    /**
     * Adds the entries a closure makes, when a list or form first resolves one of the targets (`DeferredEntries`):
     * no cost for a request that draws none. The entries replay as `add()` calls in this call's place.
     *
     * @param  Closure(): list<Entry>  $entries
     */
    public function addLazy(Closure $entries): static
    {
        return $this->record('add', new DeferredEntries($entries));
    }

    public function remove(string $key): static
    {
        return $this->record('remove', $key);
    }

    /**
     * `Closure(never)`: the scope serves every targeted registry, so it cannot name the entry class the closure
     * receives (a `TableColumn`, a `FormCard`, …); `never` accepts a closure typed for any of them.
     *
     * @param  Closure(never): Entry  $change
     */
    public function modify(string $key, Closure $change): static
    {
        return $this->record('modify', [$key, $change]);
    }

    private function record(string $operation, mixed $payload): static
    {
        foreach ($this->targets as $target) {
            $this->registry->record($target, $operation, $payload);
        }

        return $this;
    }
}
