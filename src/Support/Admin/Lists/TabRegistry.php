<?php

namespace Hata\Support\Admin\Lists;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Tables\Tab;

/**
 * What one list reads from `TableTabs`: its tabs (the list's own, then a module's calls on its target). Each tab is
 * kept as a copy, so a module's `modify()` changes the copy of this read, never the tab it registered.
 *
 * @extends Registry<Tab>
 */
final class TabRegistry extends Registry
{
    public function name(): string
    {
        return 'list tab';
    }

    public function describe(Entry $entry): string
    {
        return ($entry->isTrash() ? 'trash' : ($entry->narrows() ? 'narrows the query' : 'every record'))
            .($entry->countsAsBadge() ? ', counted' : '');
    }

    public function add(Entry $entry): static
    {
        return parent::add(clone $entry);
    }

    /**
     * Tab keys are the `?tab=` values: lowercase letters and digits joined by hyphens, underscores or dots.
     */
    protected function keyPattern(): string
    {
        return '/^[a-z0-9]+([._-][a-z0-9]+)*\z/';
    }

    protected function keyProblem(): string
    {
        return 'its key is not lowercase letters and digits joined by hyphens, underscores or dots';
    }
}
