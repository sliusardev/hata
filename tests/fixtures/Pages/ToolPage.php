<?php

namespace Tests\Fixtures\Pages;

/**
 * The page of `BaseToolPage`, adding nothing.
 */
class ToolPage extends BaseToolPage
{
    public function title(): string
    {
        return 'Tool';
    }
}
