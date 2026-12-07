<?php

namespace Hata\Providers;

use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\ServiceProvider;

class ResourcesServiceProvider extends ServiceProvider
{
    /**
     * Binds the registry with the resources listed in `config/hata.php` → `resources`, in that order. A config cache
     * built before the list existed has no such key; the site then has no resources.
     */
    public function register(): void
    {
        $this->app->singleton(Resources::class, function (): Resources {
            $resources = new Resources($this->app->make(PermissionRegistry::class));

            /** @var list<class-string<\Hata\Resources\Resource>> $classes */
            $classes = config('hata.resources') ?? [];

            foreach ($classes as $class) {
                $resources->register($this->app->make($class));
            }

            return $resources;
        });
    }

    /**
     * Builds the registry, so the resources have registered their permissions before anything (such as
     * `permissions:sync`) reads them. It runs after `ContentServiceProvider`'s boot, so a resource key equal to a
     * content type's is refused.
     */
    public function boot(): void
    {
        $this->app->make(Resources::class);
    }
}
