<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\Widget;
use Illuminate\Contracts\View\View;

/**
 * Test-only widget listed by its class: its sort, its span per breakpoint and who sees it (users with
 * `users.view`) are read from it.
 */
class WideWidget extends Widget
{
    protected ?string $heading = 'Wide-Title';

    protected ?string $description = 'Wide-Description';

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = ['md' => 1, 'xl' => 2];

    public static function canView(): bool
    {
        return auth()->user()?->can('users.view') ?? false;
    }

    protected function body(): View
    {
        return view('widget-fixtures::hello', ['greeting' => 'Wide-Body']);
    }

    public function shout(): string
    {
        return '';
    }
}
