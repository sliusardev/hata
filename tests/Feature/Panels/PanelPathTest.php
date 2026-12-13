<?php

use Hata\Panels\AdminPanelProvider;
use Hata\Panels\PanelPath;
use Hata\Panels\Panels;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Panels\ConfiguredPanelProvider;
use Tests\Fixtures\Panels\ImpostorAdminPanelProvider;
use Tests\Fixtures\Panels\MovedAdminPanelProvider;
use Tests\Fixtures\Panels\SecondConfiguredPanelProvider;

beforeEach(function () {
    ConfiguredPanelProvider::$id = 'extra';
    ConfiguredPanelProvider::$path = 'extra';
    SecondConfiguredPanelProvider::$id = 'more';
    SecondConfiguredPanelProvider::$path = 'more';
});

/**
 * Validates the panels of the list, built afresh.
 *
 * @param  list<class-string>  $providers
 */
function validatePanels(array $providers): void
{
    config(['hata.panels' => $providers]);
    app()->forgetInstance(Panels::class);

    app(Panels::class)->validate();
}

it('accepts the admin and panels of their own', function () {
    validatePanels([AdminPanelProvider::class, ConfiguredPanelProvider::class, SecondConfiguredPanelProvider::class]);

    expect(array_keys(app(Panels::class)->all()))->toBe(['admin', 'extra', 'more']);
});

it('refuses a panel path or id that cannot work, naming the panel and the path', function (Closure $arrange, string $id, string $path, string $reason) {
    $arrange();

    expect(fn () => validatePanels([AdminPanelProvider::class, ConfiguredPanelProvider::class, SecondConfiguredPanelProvider::class]))
        ->toThrow(InvalidArgumentException::class, $reason)
        ->and(fn () => validatePanels([AdminPanelProvider::class, ConfiguredPanelProvider::class, SecondConfiguredPanelProvider::class]))
        ->toThrow(fn (InvalidArgumentException $e) => expect($e->getMessage())->toContain("[{$id}]")->toContain($path));
})->with([
    'the path of another panel' => [fn () => SecondConfiguredPanelProvider::$path = 'extra', 'more', 'extra', 'the panel [extra] already uses it'],
    'the admin\'s path' => [fn () => ConfiguredPanelProvider::$path = 'admin', 'extra', 'admin', 'the panel [admin] already uses it'],
    'a content language code' => [fn () => ConfiguredPanelProvider::$path = 'en', 'extra', 'en', 'it is a content language code'],
    'a language prefix variant' => [fn () => ConfiguredPanelProvider::$path = 'ua', 'extra', 'ua', 'it is a language prefix variant'],
    'settings' => [fn () => ConfiguredPanelProvider::$path = 'settings', 'extra', 'settings', 'The panel [extra] cannot use the path [settings]: another route already uses it as its first segment.'],
    'another route\'s first segment' => [function () {
        Route::get('shop/cart', fn () => 'cart');
        ConfiguredPanelProvider::$path = 'shop';
    }, 'extra', 'shop', 'another route already uses it as its first segment'],
    'more than one segment' => [fn () => ConfiguredPanelProvider::$path = 'a/b', 'extra', 'a/b', 'one segment of lowercase letters'],
    'a reserved id' => [fn () => ConfiguredPanelProvider::$id = 'account', 'account', 'extra', 'is reserved'],
    'the id of another panel' => [fn () => SecondConfiguredPanelProvider::$id = 'extra', 'extra', 'more', 'another panel already has the id'],
    'an id of other characters' => [fn () => ConfiguredPanelProvider::$id = 'Bad_Id', 'Bad_Id', 'extra', 'lowercase letters, digits and hyphens'],
]);

it('accepts a path whose segment is only one of the panel\'s own routes', function () {
    Route::get('extra/reports', fn () => 'reports')->name('extra.reports');
    Route::getRoutes()->refreshNameLookups();

    validatePanels([AdminPanelProvider::class, ConfiguredPanelProvider::class]);

    expect(app(Panels::class)->get('extra')->getPath())->toBe('extra');
});

it('refuses a list without the admin panel', function () {
    expect(fn () => validatePanels([ConfiguredPanelProvider::class]))
        ->toThrow(InvalidArgumentException::class, 'No panel has the id [admin]');
});

it('refuses an admin panel that does not come from AdminPanelProvider', function () {
    expect(fn () => validatePanels([ImpostorAdminPanelProvider::class]))
        ->toThrow(InvalidArgumentException::class, 'The panel [admin] must come from '.AdminPanelProvider::class);
});

it('refuses a class that is not a panel provider', function () {
    expect(fn () => validatePanels([AdminPanelProvider::class, stdClass::class]))
        ->toThrow(InvalidArgumentException::class, 'stdClass');
});

it('leaves the admin\'s path to routes/admin.php, so a site route under it not named admin.* still boots', function () {
    // routes/admin.php resolves HATA_PANEL_PATH while it loads (AdminPathValidationTest); validate() runs after the
    // site's routes/web.php, where a route such as /admin/export was accepted before panels existed
    Route::get('admin/export', fn () => 'export');

    validatePanels([AdminPanelProvider::class, ConfiguredPanelProvider::class]);

    expect(app(Panels::class)->admin()->getPath())->toBe('admin');
});

it('resolves a path for a panel as the admin path is resolved', function () {
    expect(PanelPath::resolve('partners', 'partners'))->toBe('partners')
        ->and(fn () => PanelPath::resolve('login', 'partners'))->toThrow(InvalidArgumentException::class, 'The panel [partners] cannot use the path [login]');
});

it('refuses an admin panel moved away from HATA_PANEL_PATH, which Hata\'s own admin routes follow', function () {
    expect(fn () => validatePanels([MovedAdminPanelProvider::class]))
        ->toThrow(InvalidArgumentException::class, 'The panel [admin] at the path [backoffice] cannot be registered: its path differs from HATA_PANEL_PATH (hata.panel.path) "admin"');
});
