<?php

namespace Hata\Widgets\Concerns;

use Hata\Widgets\Widget;
use Hata\Widgets\WidgetVisibility;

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
     * refused with a 403 when `canView()` says no; on the page's own request it is the answer the page's grid had
     * (`WidgetVisibility`, once per request).
     */
    public function bootAuthorizesWidget(): void
    {
        abort_unless(app(WidgetVisibility::class)->canView(static::class), 403);
    }
}
