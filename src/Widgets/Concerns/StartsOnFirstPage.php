<?php

namespace Hata\Widgets\Concerns;

use Hata\Widgets\TableWidget;

/**
 * The first page of a table widget, as a trait hook (`mount<Trait>`) that Livewire calls besides a widget's own
 * `mount()`: Livewire's pagination reads a component's first page from the address (`?page=`), which belongs to the
 * page the widget sits on (a list on its third page), so a widget's table always opens on its first.
 *
 * @phpstan-require-extends TableWidget
 */
trait StartsOnFirstPage
{
    public function mountStartsOnFirstPage(): void
    {
        $this->paginators['page'] = 1;
    }
}
