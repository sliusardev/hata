<?php

namespace Hata\Widgets\Concerns;

use Hata\Widgets\Widget;

/**
 * The guard of `Hata\Widgets\Widget`, as a trait hook (`boot<Trait>`) that Livewire calls besides a widget's own
 * `boot()`, so a subclass's `boot()` neither skips nor replaces it.
 *
 * @phpstan-require-extends Widget
 */
trait AuthorizesWidget
{
    /**
     * Every request of the widget: its first render and each Livewire update (a request can name any component) is
     * refused with a 403 when `canView()` says no.
     */
    public function bootAuthorizesWidget(): void
    {
        abort_unless(static::canView(), 403);
    }
}
