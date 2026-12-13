<?php

namespace Hata\Pages\Concerns;

use Hata\Contracts\HataUser;
use Hata\Pages\ClusterNavigation;
use Hata\Pages\Page;
use Hata\Support\Admin\ContentWidth;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * The hooks of `Hata\Pages\Page`, as trait hooks (`boot<Trait>`, `rendering<Trait>`) that Livewire calls besides a
 * page's own `boot()` and `rendering()`.
 *
 * @phpstan-require-extends Page
 */
trait GuardsPage
{
    /**
     * Every request of the page: a user who may not enter the page's panel (when the page's cluster requires it) or
     * lacks the page's permission gets a 403 (`Page::allows()`).
     */
    public function bootGuardsPage(): void
    {
        // the page's panel first, whichever trait's hook Livewire calls first (`InteractsWithPanel`)
        $this->applyPanel();

        $user = Auth::user();

        abort_unless($user instanceof HataUser && $this->allows($user), 403);
    }

    /**
     * The layout's title is the page's label; a title the page's `render()` set stays (Livewire keeps the first one).
     * A page in a cluster hands its entry to `ClusterNavigation`, for the layout's tab bar and the header's cluster
     * title (one registry lookup; the bar's width is resolved only when the layout draws the bar).
     */
    public function renderingGuardsPage(View $view): void
    {
        $view->title($this->title());

        $entry = $this->registeredEntry();

        if ($entry?->cluster !== null) {
            app(ClusterNavigation::class)->use($entry, fn (): ContentWidth => $this->contentWidth($this->naturalContentWidth()));
        }
    }
}
