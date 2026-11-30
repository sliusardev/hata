<?php

namespace Tests\Feature\Package;

use Hata\Models\Role;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * A fresh host has no config/permission.php: its config holds only the one value the host sets (the cache lifetime)
 * before any provider registers, and spatie's defaults must come from Hata. A class of its own, because the
 * configuration is loaded before any Pest closure runs.
 */
class PermissionConfigTest extends TestCase
{
    /**
     * A host's config files are loaded before every provider registers. Testbench calls this right after it loads
     * the configuration and before the providers register, so the order of the providers (which differs between a
     * fresh install and a long-lived checkout) does not matter.
     *
     * @param  Application  $app
     */
    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('permission', ['cache' => ['expiration_time' => 1234]]);
    }

    #[Test]
    public function it_boots_without_a_published_permission_config_and_gives_spatie_its_defaults(): void
    {
        $this->assertInstanceOf(PermissionRegistrar::class, app(PermissionRegistrar::class));
        $this->assertSame(Permission::class, config('permission.models.permission'));
        $this->assertSame(Role::class, config('permission.models.role'));
        $this->assertSame('roles', config('permission.table_names.roles'));
    }

    #[Test]
    public function it_keeps_what_the_host_sets_and_fills_the_rest_of_the_same_group(): void
    {
        $this->assertSame(1234, config('permission.cache.expiration_time'));
        $this->assertSame('spatie.permission.cache', config('permission.cache.key'));
    }
}
