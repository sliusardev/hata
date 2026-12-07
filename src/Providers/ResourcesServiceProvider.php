<?php

namespace Hata\Providers;

use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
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
     * Builds the registry, so the resources have registered their permissions, columns and filters before anything
     * (such as `permissions:sync` or a list) reads them. It runs after `ContentServiceProvider`'s boot, so a
     * resource key equal to a content type's is refused; the list registries replay their calls when a list opens,
     * so a site's `remove()` or `modify()` of a resource's column applies whichever provider booted first.
     *
     * `$table->searchable()` in a migration adds the `search_index` column the `Searchable` trait fills.
     */
    public function boot(): void
    {
        Blueprint::macro('searchable', function (): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->text('search_index')->nullable();
        });

        $this->app->make(Resources::class);
    }
}
