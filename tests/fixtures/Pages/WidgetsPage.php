<?php

namespace Tests\Fixtures\Pages;

use Hata\Pages\Page;
use Tests\Fixtures\Widgets\EchoWidget;
use Tests\Fixtures\Widgets\FooterNoteWidget;

/**
 * A site's page with a header and a footer widget and no table, open to every admin user.
 */
class WidgetsPage extends Page
{
    public function title(): string
    {
        return 'Widgets-Page';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function getHeaderWidgets(): array
    {
        return [EchoWidget::class];
    }

    public function getFooterWidgets(): array
    {
        return [FooterNoteWidget::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 3;
    }
}
