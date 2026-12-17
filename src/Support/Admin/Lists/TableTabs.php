<?php

namespace Hata\Support\Admin\Lists;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;
use Hata\Tables\Tab;

/**
 * The tabs of the admin lists, aimed with `Hata::tabs('resources.machines')` (or `content.*`, `content.posts`,
 * `pages.reports`, …): `add('vip', fn (): Tab => Tab::make(...))`, `modify('published', fn (Tab $tab): Tab => ...)`,
 * `remove('scheduled')`, by key, applied after the list's own `getTabs()` (`TabSet`).
 *
 * @extends TargetedRegistry<TabRegistry>
 */
final class TableTabs extends TargetedRegistry
{
    public function name(): string
    {
        return 'list tab';
    }

    /**
     * A tab is added by its key and a closure that makes it: `add('vip', fn (): Tab => Tab::make('Vip'))`.
     */
    public function entryFrom(string $key, ?Closure $callback): ?Entry
    {
        $tab = $callback === null ? null : $callback();

        if (! $tab instanceof Tab) {
            $this->report("The {$this->name()} [{$key}] is left out: add() takes the tab's key and a closure that returns a ".Tab::class.'.');

            return null;
        }

        return $tab->keyed($key);
    }

    protected function newRegistry(): Registry
    {
        return new TabRegistry;
    }
}
