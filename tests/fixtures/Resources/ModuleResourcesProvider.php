<?php

namespace Tests\Fixtures\Resources;

use Hata\Hata;
use Illuminate\Support\ServiceProvider;

/**
 * A module's provider that adds its resource in `boot()`, as a module does (`ModuleMachineResource`, key `module-machines`).
 */
class ModuleResourcesProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::resources()->register(new ModuleMachineResource);
    }
}
