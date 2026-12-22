<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * The test host's own provider. It sets none of the starter kit's defaults (`Date::use(CarbonImmutable)`,
 * `Password::defaults()`, `DB::prohibitDestructiveCommands()`): they are a site's decisions, and the suite runs with
 * Laravel's untouched ones to prove Hata does not depend on them.
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    /**
     * The suite migrates once per process, with the first application, so the tables of the test package
     * (`workbench/packages/reviews`, whose own provider only its tests boot) are created with the host's.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/packages/reviews/database/migrations');
    }
}
