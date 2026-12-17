<?php

namespace Hata\Support\Admin;

use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Widgets\DashboardWidget;
use Hata\Widgets\Widget;
use Hata\Widgets\WidgetGrid;
use Livewire\Livewire;

/**
 * The registry of a dashboard's widgets. Bound as a singleton for the admin (each panel has its own); a widget is
 * added as an entry or by its class (`DashboardWidget::make()` reads it). A widget whose component Livewire cannot
 * resolve or whose column span is not allowed is reported as in `Registry`.
 *
 * @extends Registry<DashboardWidget>
 */
final class DashboardWidgets extends Registry
{
    public function name(): string
    {
        return 'dashboard widget';
    }

    /**
     * Adds a widget, or replaces the one of its key.
     *
     * @param  DashboardWidget|class-string<Widget>  $entry
     */
    public function add(Entry|string $entry): static
    {
        return parent::add(is_string($entry) ? DashboardWidget::make($entry) : $entry);
    }

    public function describe(Entry $entry): string
    {
        return "component [{$entry->component}], column span [".json_encode($entry->columnSpan).']';
    }

    /**
     * The widgets this user sees, in order.
     *
     * @return list<DashboardWidget>
     */
    public function for(HataUser $user): array
    {
        return $this->entriesFor($user);
    }

    protected function validate(Entry $entry): ?string
    {
        $problem = WidgetGrid::spanProblem($entry->columnSpan);

        if ($problem !== null) {
            return 'it '.rtrim($problem, '.');
        }

        return Livewire::exists($entry->component)
            ? null
            : "its component [{$entry->component}] cannot be resolved by Livewire";
    }
}
