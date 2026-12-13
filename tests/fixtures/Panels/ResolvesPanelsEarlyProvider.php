<?php

namespace Tests\Fixtures\Panels;

use Hata\Panels\Panels;
use Illuminate\Support\ServiceProvider;

/**
 * A module's provider that resolves `Panels` in its `register()`, before Hata's providers boot.
 */
class ResolvesPanelsEarlyProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->make(Panels::class);
    }
}
