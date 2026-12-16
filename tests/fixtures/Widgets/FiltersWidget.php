<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\Widget;
use Illuminate\Contracts\View\View;

/**
 * Test-only widget that prints the dashboard's filters it was told.
 */
class FiltersWidget extends Widget
{
    protected ?string $heading = 'Filters-Title';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected function body(): View
    {
        return view('widget-fixtures::hello', ['greeting' => 'Filters:'.json_encode($this->pageFilters)]);
    }

    public function shout(): string
    {
        return '';
    }
}
