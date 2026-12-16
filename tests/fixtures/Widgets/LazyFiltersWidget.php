<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\Widget;
use Illuminate\Contracts\View\View;

/**
 * Test-only lazy widget that prints the dashboard's filters it was told.
 */
class LazyFiltersWidget extends Widget
{
    protected ?string $heading = 'Lazy-Filters';

    protected function body(): View
    {
        return view('widget-fixtures::filters', ['filters' => $this->pageFilters]);
    }
}
