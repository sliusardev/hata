<?php

use App\Hata\Actions\ArchiveOrdersBulkAction;
use App\Hata\Actions\ChangeStatusAction;
use Hata\Actions\Action;
use Hata\Actions\BulkAction;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * `hata:action` writes into the site's app folder, here a temporary one.
 */
beforeEach(function () {
    $this->originalApp = $this->app->path();
    $this->root = storage_path('make-action-'.Str::random(12));

    File::ensureDirectoryExists($this->root.'/app');
    $this->app->useAppPath($this->root.'/app');
});

afterEach(function () {
    $this->app->useAppPath($this->originalApp);
    File::deleteDirectory($this->root);
});

it('writes a record action whose make() takes the name from the class', function () {
    $this->artisan('hata:action', ['name' => 'ChangeStatus'])
        ->expectsOutputToContain('Action [changeStatus] created.')
        ->expectsOutputToContain('recordActions() or getHeaderActions(): `ChangeStatusAction::make()`')
        ->assertSuccessful();

    $classFile = $this->root.'/app/Hata/Actions/ChangeStatusAction.php';

    expect(File::get($classFile))->toContain('namespace App\Hata\Actions;')
        ->toContain('class ChangeStatusAction extends Action')
        ->not->toContain('{{');

    require $classFile;

    $action = ChangeStatusAction::make();

    expect($action)->toBeInstanceOf(Action::class)
        ->not->toBeInstanceOf(BulkAction::class)
        ->and($action->getName())->toBe('changeStatus');
});

it('writes a bulk action with --bulk, the suffix given or not', function () {
    $this->artisan('hata:action', ['name' => 'archive-orders-action', '--bulk' => true])
        ->expectsOutputToContain('Action [archiveOrders] created.')
        ->expectsOutputToContain('bulkActions(): `ArchiveOrdersBulkAction::make()`')
        ->assertSuccessful();

    $classFile = $this->root.'/app/Hata/Actions/ArchiveOrdersBulkAction.php';

    expect(File::get($classFile))->toContain('class ArchiveOrdersBulkAction extends BulkAction')->not->toContain('{{');

    require $classFile;

    expect(ArchiveOrdersBulkAction::make())->toBeInstanceOf(BulkAction::class)
        ->getName()->toBe('archiveOrders');
});

it('refuses a name that is no class name, and an existing file', function () {
    $this->artisan('hata:action', ['name' => '9lives'])
        ->expectsOutputToContain('cannot be a class name')
        ->assertFailed();

    $this->artisan('hata:action', ['name' => 'Ping'])->assertSuccessful();
    File::put($this->root.'/app/Hata/Actions/PingAction.php', 'kept');

    $this->artisan('hata:action', ['name' => 'Ping'])
        ->expectsOutputToContain('already exists. Nothing was changed.')
        ->assertFailed();

    expect(File::get($this->root.'/app/Hata/Actions/PingAction.php'))->toBe('kept');
});
