<?php

namespace Tests\Fixtures\Pages;

use Hata\Pages\Page;
use Illuminate\Contracts\View\View;
use Tests\Fixtures\Widgets\EchoWidget;
use Tests\Fixtures\Widgets\FooterNoteWidget;

/**
 * A site's page with a bare view of its own (neither the shared header nor the central area) and its own widgets.
 */
class BareViewWidgetsPage extends Page
{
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

    public function render(): View
    {
        return view()->file(dirname(__DIR__).'/views/pages/bare-view.blade.php');
    }
}
