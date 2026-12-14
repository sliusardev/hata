<?php

use Hata\Http\Controllers\Admin\MaintenanceLogChunkController;
use Hata\Http\Controllers\Admin\MaintenanceRunController;
use Hata\Http\Controllers\Admin\MediaDirectCheckController;
use Hata\Http\Controllers\Admin\ThemePreviewController;
use Hata\Http\Controllers\MediaSourcePreviewController;
use Hata\Http\Controllers\MediaZipController;
use Hata\Http\Middleware\ServePanel;
use Hata\Panels\PanelPath;
use Hata\Panels\PanelRoutes;
use Hata\Panels\Panels;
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

$adminPath = PanelPath::resolve(PanelPath::configured(), 'admin');

// The group's middleware; once the panels are built (below), the admin panel's middleware() and authMiddleware() join
// it in the order of every other admin route (`PanelRoutes::middleware()`).
$builtInMiddleware = ['auth', 'verified', 'can:admin.access', ServePanel::class.':admin'];
$routesBefore = count(Route::getRoutes()->getRoutes());

Route::middleware($builtInMiddleware)
    ->prefix($adminPath)
    ->name('admin.')
    ->group(function () {
        Route::view('/', 'hata::dashboard')->name('dashboard');

        $contentTypes = app(ContentTypes::class)->pattern();
        // a content type is a resource: its forms are the resource forms (its list is content's own until it moves)
        Route::livewire('content/{resource}', 'hata::admin.content.index')->where('resource', $contentTypes)->name('content.index');
        Route::livewire('content/{resource}/create', 'hata::admin.resources.create')->where('resource', $contentTypes)->name('content.create');
        Route::livewire('content/{resource}/{record}/edit', 'hata::admin.resources.edit')->where('resource', $contentTypes)->whereNumber('record')->name('content.edit');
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

$builtInRoutes = array_slice(Route::getRoutes()->getRoutes(), $routesBefore);

/*
| The panels' routes (`Hata\Panels\PanelRoutes`): every panel of config/hata.php → panels, the admin first, each with
| its pages, clusters and resources (the admin's at `<admin>/<key>`, `<admin>/resources/<key>`, named `admin.pages.*`,
| `admin.clusters.*`, `admin.resources.*`, and the core resources' `admin.<key>.*`); then the clusters with a path of
| their own, outside every panel. Registered once every provider has booted, so a page or a resource a module adds in
| its boot() gets its routes whatever the provider order; the panels are checked first (`Panels::validate()`). A cached
| route list holds them all and runs none of this.
*/
app()->booted(function () use ($builtInRoutes, $builtInMiddleware): void {
    $panels = app(Panels::class);
    $panels->validate();

    PanelRoutes::applyAdminMiddleware($panels->admin(), $builtInRoutes, ['web', ...$builtInMiddleware]);

    $routes = app(PanelRoutes::class);

    foreach ($panels->all() as $panel) {
        $routes->register($panel);
    }

    $routes->registerOwnPathClusters();
});
