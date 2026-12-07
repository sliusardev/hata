<?php

use Hata\Http\Controllers\Admin\MaintenanceLogChunkController;
use Hata\Http\Controllers\Admin\MaintenanceRunController;
use Hata\Http\Controllers\Admin\MediaDirectCheckController;
use Hata\Http\Controllers\Admin\ThemePreviewController;
use Hata\Http\Controllers\MediaSourcePreviewController;
use Hata\Http\Controllers\MediaZipController;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminPath;
use Hata\Support\Content\ContentTypes;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
|
| Prefixed with the admin path (hata.admin.path, `admin` by default), named admin.*, and closed to users without the
| admin.access permission. Each page also authorizes its own permission.
|
*/

Route::middleware(['auth', 'verified', 'can:admin.access'])
    ->prefix(AdminPath::resolve())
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

        // the site's own models (config/hata.php → resources); each page checks the resource's permissions
        $resources = app(Resources::class);

        if ($resources->all() !== []) {
            Route::livewire('resources/{resource}', 'hata::admin.resources.index')->where('resource', $resources->pattern())->name('resources.index');
            Route::livewire('resources/{resource}/create', 'hata::admin.resources.create')->where('resource', $resources->pattern())->name('resources.create');
            Route::livewire('resources/{resource}/{record}/edit', 'hata::admin.resources.edit')->where('resource', $resources->pattern())->whereNumber('record')->name('resources.edit');
        }

        Route::livewire('media', 'hata::admin.media.index')->name('media.index');
        Route::get('media/zip', MediaZipController::class)->middleware('can:media.view')->name('media.zip');
        Route::livewire('media/optimize', 'hata::admin.media.optimize')->middleware('can:media.edit')->name('media.optimize');
        Route::livewire('media/move', 'hata::admin.media.move')->middleware('can:media.edit')->name('media.move');
        Route::post('media/direct-check', MediaDirectCheckController::class)->middleware('can:settings.edit')->name('media.direct-check');
        Route::livewire('media/{media}/crop', 'hata::admin.media.crop')->middleware('can:update,media')->name('media.crop');
        Route::get('media/{media}/source', MediaSourcePreviewController::class)->middleware('can:update,media')->name('media.source');

        Route::livewire('users', 'hata::admin.users.index')->name('users.index');
        Route::livewire('users/create', 'hata::admin.users.create')->name('users.create');
        Route::livewire('users/{user}/edit', 'hata::admin.users.edit')->name('users.edit');

        Route::livewire('roles', 'hata::admin.roles.index')->name('roles.index');
        Route::livewire('roles/create', 'hata::admin.roles.create')->name('roles.create');
        Route::livewire('roles/{role}/edit', 'hata::admin.roles.edit')->name('roles.edit');

        Route::livewire('settings', 'hata::admin.settings.edit')->name('settings.edit');
        Route::livewire('themes', 'hata::admin.themes.index')->middleware('can:themes.manage')->name('themes.index');
        Route::post('themes/preview', [ThemePreviewController::class, 'store'])->middleware('can:themes.manage')->name('themes.preview.start');
        Route::delete('themes/preview', [ThemePreviewController::class, 'destroy'])->middleware('can:themes.manage')->name('themes.preview.stop');
        // the key is the theme's folder name; anything else never reaches the page
        Route::livewire('themes/{key}', 'hata::admin.themes.settings')->where('key', '[a-z0-9]+(-[a-z0-9]+)*')->middleware('can:themes.manage')->name('themes.settings');
        Route::livewire('maintenance', 'hata::admin.maintenance.index')->middleware('can:maintenance.run')->name('maintenance');
        Route::post('maintenance/run', MaintenanceRunController::class)->middleware('can:maintenance.run')->name('maintenance.run');
        Route::get('maintenance/logs/{key}', MaintenanceLogChunkController::class)->where('key', '[a-f0-9]{32}')->middleware('can:maintenance.run')->name('maintenance.logs.chunk');
    });
