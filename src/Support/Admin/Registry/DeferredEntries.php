<?php

namespace Hata\Support\Admin\Registry;

use Closure;

/**
 * Entries made when a list or form first resolves its target, not when they are registered (`TargetScope::addLazy()`):
 * a resource's columns and filters compiled from its declarations, so a request that draws no list builds none. The
 * closure runs once per process.
 */
final class DeferredEntries
{
    /**
     * @var list<Entry>|null
     */
    private ?array $entries = null;

    /**
     * @param  Closure(): list<Entry>  $make
     */
    public function __construct(private readonly Closure $make) {}

    /**
     * @return list<Entry>
     */
    public function entries(): array
    {
        return $this->entries ??= ($this->make)();
    }
}
