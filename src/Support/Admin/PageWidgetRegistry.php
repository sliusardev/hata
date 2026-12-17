<?php

namespace Hata\Support\Admin;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Widgets\WidgetEntry;
use Hata\Widgets\WidgetGrid;
use Livewire\Livewire;

/**
 * What one page reads from `PageWidgets`: the widgets resolved for its target, its own first.
 *
 * @extends Registry<WidgetEntry>
 */
final class PageWidgetRegistry extends Registry
{
    public function name(): string
    {
        return 'page widget';
    }

    public function describe(Entry $entry): string
    {
        return "{$entry->position}, component [{$entry->component}], column span [".json_encode($entry->columnSpan).']';
    }

    protected function validate(Entry $entry): ?string
    {
        if (! in_array($entry->position, WidgetEntry::POSITIONS, true)) {
            return "its position [{$entry->position}] is not header or footer";
        }

        $problem = WidgetGrid::spanProblem($entry->columnSpan);

        if ($problem !== null) {
            return 'it '.rtrim($problem, '.');
        }

        return Livewire::exists($entry->component)
            ? null
            : "its component [{$entry->component}] cannot be resolved by Livewire";
    }
}
