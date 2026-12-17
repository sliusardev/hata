<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\Widget;
use Illuminate\Contracts\View\View;

/**
 * Test-only widget no one may see (`canView()` false).
 */
class HiddenWidget extends Widget
{
    protected ?string $heading = 'Hidden-Title';

    public static function canView(): bool
    {
        return false;
    }

    protected function body(): View
    {
        return view('widget-fixtures::hello', ['greeting' => 'Hidden-Body']);
    }

    public function shout(): string
    {
        return '';
    }
}
