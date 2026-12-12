<?php

use Hata\Http\Controllers\Admin\ClusterController;
use Hata\Http\Controllers\Admin\MaintenanceLogChunkController;
use Hata\Http\Controllers\Admin\MaintenanceRunController;
use Hata\Http\Controllers\Admin\MediaDirectCheckController;
use Hata\Http\Controllers\Admin\ThemePreviewController;
use Hata\Http\Controllers\MediaSourcePreviewController;
use Hata\Http\Controllers\MediaZipController;
use Hata\Http\Middleware\AuthorizeResourcePage;
use Hata\Pages\Pages;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminPath;
use Hata\Support\Content\ContentTypes;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
|
| Prefixed with the admin path (hata.panel.path, `admin` by default), named admin.*, and closed to users without the
| admin.access permission. Each page also authorizes its own permission.
|
*/

$adminPath = AdminPath::resolve();

Route::middleware(['auth', 'verified', 'can:admin.access'])
    ->prefix($adminPath)
    ->name('admin.')
    ->group(function () {
        Route::view('/', 'hata::dashboard')->name('dashboard');

        $contentTypes = app(ContentTypes::class)->pattern();
        Route::livewire('content/{type}', 'hata::admin.content.index')->where('type', $contentTypes)->name('content.index');
        Route::livewire('content/{type}/create', 'hata::admin.content.create')->where('type', $contentTypes)->name('content.create');
        Route::livewire('content/{type}/{entry}/edit', 'hata::admin.content.edit')->where('type', $contentTypes)->whereNumber('entry')->withTrashed()->name('content.edit');
        // the Blocks page's two tabs (every block, and what is placed where); each page checks that the user may list
        // an active block type
        Route::livewire('blocks', 'hata::admin.blocks.index')->name('blocks');
        Route::livewire('blocks/positions', 'hata::admin.blocks.positions')->name('blocks.positions');

        Route::livewire('media', 'hata::admin.media.index')->name('media.index');
        Route::get('media/zip', MediaZipController::class)->middleware('can:media.view')->name('media.zip');
        Route::livewire('media/optimize', 'hata::admin.media.optimize')->middleware('can:media.edit')->name('media.optimize');
        Route::livewire('media/move', 'hata::admin.media.move')->middleware('can:media.edit')->name('media.move');
        Route::post('media/direct-check', MediaDirectCheckController::class)->middleware('can:settings.edit')->name('media.direct-check');
        Route::livewire('media/{media}/crop', 'hata::admin.media.crop')->middleware('can:update,media')->name('media.crop');
        Route::get('media/{media}/source', MediaSourcePreviewController::class)->middleware('can:update,media')->name('media.source');

        Route::livewire('roles', 'hata::admin.roles.index')->name('roles.index');
        Route::livewire('roles/create', 'hata::admin.roles.create')->name('roles.create');
        Route::livewire('roles/{role}/edit', 'hata::admin.roles.edit')->name('roles.edit');

        Route::livewire('settings', 'hata::admin.settings.edit')->name('settings.edit');
        // The Themes page itself is Hata's own page (`Hata\Livewire\Admin\ThemesPage`, `admin.pages.themes`, registered with
        // the pages below); these are its routes under it, named `admin.pages.themes.*` so its menu item stays current on
        // them. They stay when a site removes the page: the public preview strip posts Stop here.
        Route::delete('themes/preview', ThemePreviewController::class)->middleware('can:themes.manage')->name('pages.themes.preview.stop');
        // the key is the theme's folder name; anything else never reaches the page
        Route::livewire('themes/{key}', 'hata::admin.themes.settings')->where('key', '[a-z0-9]+(-[a-z0-9]+)*')->middleware('can:themes.manage')->name('pages.themes.settings');
        // Maintenance is Hata's own cluster of three pages (`Hata\Livewire\Admin\Maintenance\*`, `admin.clusters.maintenance`,
        // `admin.pages.maintenance-actions|journal|logs`); the run and log routes are named under the pages they belong to
        // and stay when a site removes them.
        Route::post('maintenance/run', MaintenanceRunController::class)->middleware('can:maintenance.run')->name('pages.maintenance-actions.run');
        Route::get('maintenance/logs/{key}', MaintenanceLogChunkController::class)->where('key', '[a-f0-9]{32}')->middleware('can:maintenance.run')->name('pages.maintenance-logs.chunk');
    });

/*
| The pages (config/hata.php → pages, or a module's Hata::pages()->add()), each at `<admin>/<key>`, named
| `admin.pages.<key>`; the page authorizes itself (`Hata\Pages\Page`). Registered once every provider has booted, so a page
| a module adds in its boot() gets its route, and checked once more against the admin routes registered by then (a
| module's own). A page of a cluster (`Page::cluster()`) is at `<admin>/<cluster key>/<slug>` under the same name, and
| each cluster gets `<admin>/<cluster key>` (`admin.clusters.<key>`), a redirect to the first of its pages the user may
| open. A cached route list holds them and runs none of this.
|
| The site's own models (config/hata.php → resources, or a module's Hata::resources()->register() in its boot(), never
| its register()): registered once every provider has booted, so a resource registered in any provider's boot() gets
| its pages whatever the provider order. A page a
| resource replaces (`Resource::getPages()`) is a route at its key's own address (the same address the generic route
| builds, with `resource` given as a default, as the generic route passes it), before the generic ones, named
| `admin.resources.pages.<key>.<page>` so the menu marks the resource's item as current; `route('admin.resources.index',
| $key)` still builds the address. `AuthorizeResourcePage` checks the resource's permissions on it as Hata's page does,
| whatever the component extends. Read once while the routes register: a cached route list holds them all and runs
| none of this. No query: `all()` and `getPages()` are code. A core resource (Hata's own, `Resource::isCore()`: users)
| is at `<admin>/<key>` instead, named `admin.<key>.index|create|edit`, outside the generic routes' pattern.
*/
app()->booted(function () use ($adminPath): void {
    $registry = app(Pages::class);
    $pages = $registry->all();

    if ($pages !== []) {
        $taken = Pages::takenSegments();

        Route::middleware(['web', 'auth', 'verified', 'can:admin.access'])
            ->prefix($adminPath)
            ->group(function () use ($registry, $pages, $taken) {
                $paths = [];

                foreach ($pages as $page) {
                    $path = $page->path();
                    $segment = explode('/', $path)[0];

                    if (in_array($segment, $taken, true)) {
                        throw new InvalidArgumentException("The page [{$page->class}] cannot have its route: its first segment [{$segment}] is the first segment of another admin route.");
                    }

                    // two pages at one address: a modify() moved a page into a cluster where its slug is taken
                    if (isset($paths[$path])) {
                        throw new InvalidArgumentException("The page [{$page->class}] cannot have its route: its address [{$path}] is already the page [{$paths[$path]}].");
                    }

                    $paths[$path] = $page->class;
                    Route::livewire($path, $page->class)->name($page->route());
                }

                foreach (array_keys($registry->clusters()) as $cluster) {
                    Route::get($cluster, ClusterController::class)->defaults('cluster', $cluster)->name("admin.clusters.{$cluster}");
                }
            });

        Route::getRoutes()->refreshNameLookups();
    }

    $resources = app(Resources::class);

    if ($resources->all() === []) {
        return;
    }

    Route::middleware(['web', 'auth', 'verified', 'can:admin.access'])
        ->prefix($adminPath)
        ->group(function () use ($resources) {
            foreach ($resources->all() as $key => $resource) {
                $pages = $resource->getPages();

                foreach (['index' => '', 'create' => '/create', 'edit' => '/{record}/edit'] as $page => $path) {
                    if ($resource::isCore()) {
                        // Hata's own resource at `<admin>/<key>`, named `admin.<key>.<page>`: Hata's generic page, or
                        // the one the resource (a site's subclass) puts in its place, guarded as a replaced page is.
                        $route = Route::livewire("{$key}{$path}", $pages[$page] ?? "hata::admin.resources.{$page}")
                            ->defaults('resource', $key)
                            ->whereNumber('record')
                            ->name("admin.{$key}.{$page}");

                        if (isset($pages[$page])) {
                            $route->middleware(AuthorizeResourcePage::class.':'.$page);
                        }

                        continue;
                    }

                    if (isset($pages[$page])) {
                        Route::livewire("resources/{$key}{$path}", $pages[$page])
                            ->defaults('resource', $key)
                            ->whereNumber('record')
                            ->middleware(AuthorizeResourcePage::class.':'.$page)
                            ->name("admin.resources.pages.{$key}.{$page}");
                    }
                }
            }

            Route::livewire('resources/{resource}', 'hata::admin.resources.index')->where('resource', $resources->pattern())->name('admin.resources.index');
            Route::livewire('resources/{resource}/create', 'hata::admin.resources.create')->where('resource', $resources->pattern())->name('admin.resources.create');
            Route::livewire('resources/{resource}/{record}/edit', 'hata::admin.resources.edit')->where('resource', $resources->pattern())->whereNumber('record')->name('admin.resources.edit');
        });

    // the names above are set fluently, after the routes joined the list
    Route::getRoutes()->refreshNameLookups();
});
