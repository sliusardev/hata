<?php

namespace Hata\Pages\Concerns;

use Hata\Contracts\AdminUser;
use Hata\Pages\Page;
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
     * Every request of the page: a user without `admin.access` and the page's permission gets a 403.
     */
    public function bootGuardsPage(): void
    {
        $user = Auth::user();

        abort_unless($user instanceof AdminUser && $this->allows($user), 403);
    }

    /**
     * The layout's title is the page's label; a title the page's `render()` set stays (Livewire keeps the first one).
     */
    public function renderingGuardsPage(View $view): void
    {
        $view->title($this->label());
    }
}
