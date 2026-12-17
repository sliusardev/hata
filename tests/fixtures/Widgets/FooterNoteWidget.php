<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\Widget;
use Illuminate\Contracts\View\View;

/**
 * Test-only widget for the footer of a page, rendered with the page.
 */
class FooterNoteWidget extends Widget
{
    protected ?string $heading = 'Footer-Note';

    protected static bool $isLazy = false;

    protected function body(): View
    {
        view()->addNamespace('widget-fixtures', dirname(__DIR__, 3).'/workbench/resources/views/widgets');

        return view('widget-fixtures::footer');
    }
}
