<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\Widget;
use Illuminate\Contracts\View\View;

/**
 * Test-only widget that re-renders itself every ten seconds.
 */
class PollingWidget extends Widget
{
    protected ?string $heading = 'Polling-Title';

    protected ?string $pollingInterval = '10s';

    protected function body(): View
    {
        return view('widget-fixtures::hello', ['greeting' => 'Polling-Body']);
    }

    public function shout(): string
    {
        return '';
    }
}
