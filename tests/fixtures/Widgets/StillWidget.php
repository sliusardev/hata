<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\Widget;
use Illuminate\Contracts\View\View;

/**
 * Test-only lazy widget that ignores the page's and the list's filters.
 */
class StillWidget extends Widget
{
    protected static bool $reactsToFilters = false;

    protected ?string $heading = 'Still-Title';

    protected function body(): View
    {
        return view('widget-fixtures::hello', ['greeting' => 'Still-Body']);
    }
}
