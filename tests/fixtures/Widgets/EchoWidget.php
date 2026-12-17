<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\Widget;
use Illuminate\Contracts\View\View;

/**
 * Test-only widget rendered with the page (not lazy): it prints what the page told it (`tableFilters`, `record`,
 * `pageFilters`).
 */
class EchoWidget extends Widget
{
    protected ?string $heading = 'Echo-Heading';

    protected static bool $isLazy = false;

    /**
     * How often `canView()` was asked; a test resets it.
     */
    public static int $canViewCalls = 0;

    public static function canView(): bool
    {
        self::$canViewCalls++;

        return true;
    }

    protected function body(): View
    {
        view()->addNamespace('widget-fixtures', dirname(__DIR__, 3).'/workbench/resources/views/widgets');

        return view('widget-fixtures::echo', ['filters' => $this->tableFilters, 'record' => $this->record, 'pageFilters' => $this->pageFilters]);
    }
}
