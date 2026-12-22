<?php

use App\Hata\Panels\PartnerPanelProvider;
use App\Models\User;
use Hata\Hata;
use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Panels\PluggedAdminPanelProvider;
use Tests\Fixtures\Panels\PluggedPartnerPanelProvider;
use Tests\Fixtures\Panels\RecordingPlugin;

beforeEach(function () {
    RecordingPlugin::$log = [];
    PluggedAdminPanelProvider::$removesLink = false;
});

it('shows a plugin\'s screens in the panel that lists it and nowhere else', function () {
    withBootConfig($this, ['hata.panels' => [PluggedAdminPanelProvider::class, PartnerPanelProvider::class]], function () {
        seedRolesAndPermissions();
        $this->actingAs(User::factory()->withRole('super-admin')->create());

        $this->get('/admin')->assertOk()->assertSee('data-widget="plugin-hello"', false)->assertSee('Recording link');
        $this->get('/admin/resources/notes')->assertOk();

        $this->get('/partners')->assertOk()->assertDontSee('data-widget="plugin-hello"', false)->assertDontSee('Recording link');
        $this->get('/partners/notes')->assertNotFound();

        expect(Route::has('admin.pages.tool'))->toBeTrue()
            ->and(Route::has('partners.pages.tool'))->toBeFalse();
    });
});

it('leaves nothing of a plugin when its line is removed', function () {
    withBootConfig($this, ['hata.panels' => [AdminPanelProvider::class, PartnerPanelProvider::class]], function () {
        seedRolesAndPermissions();
        $this->actingAs(User::factory()->withRole('super-admin')->create());

        $this->get('/admin')->assertOk()->assertDontSee('data-widget="plugin-hello"', false)->assertDontSee('Recording link');
        $this->get('/admin/resources/notes')->assertNotFound();

        expect(RecordingPlugin::$log)->toBe([]);
    });
});

it('serves one plugin in two panels, each with what it was given', function () {
    withBootConfig($this, ['hata.panels' => [PluggedAdminPanelProvider::class, PluggedPartnerPanelProvider::class]], function () {
        seedRolesAndPermissions();
        $this->actingAs(User::factory()->withRole('super-admin')->create());

        $this->get('/admin/resources/notes')->assertOk();
        $this->get('/partners/notes')->assertOk();

        expect(Route::has('partners.pages.tool'))->toBeFalse()
            ->and(Hata::panel('admin')->getPlugin('recording'))->not->toBe(Hata::panel('partners')->getPlugin('recording'));
    });
});

it('boots a plugin once, only for a panel in use, before the provider\'s boot(), which may change what it added', function () {
    PluggedAdminPanelProvider::$removesLink = true;

    withBootConfig($this, ['hata.panels' => [PluggedAdminPanelProvider::class, PluggedPartnerPanelProvider::class]], function () {
        seedRolesAndPermissions();
        $this->actingAs(User::factory()->withRole('super-admin')->create());

        expect(RecordingPlugin::$log)->toBe(['recording:register:admin', 'recording:register:partners']);

        $this->get('/admin')->assertOk()->assertDontSee('Recording link');
        $this->get('/admin')->assertOk();

        expect(array_slice(RecordingPlugin::$log, 2))->toBe(['recording:boot:admin', 'provider:boot:admin']);
    });
});

it('runs no query to register or boot a plugin', function () {
    withBootConfig($this, ['hata.panels' => [PluggedAdminPanelProvider::class]], function () {
        app()->forgetInstance(Panels::class);
        DB::enableQueryLog();

        $panels = app(Panels::class);
        $panels->boot($panels->admin());

        expect(DB::getQueryLog())->toBe([])
            ->and(RecordingPlugin::$log)->toContain('recording:boot:admin');
    });
});

it('refuses a menu asked for in register(), and builds the panels once the mistake is gone', function () {
    config(['hata.panels' => [PluggedAdminPanelProvider::class]]);
    app()->forgetInstance(Panels::class);
    RecordingPlugin::$usesMenuInRegister = true;

    try {
        expect(fn () => app(Panels::class)->all())->toThrow(LogicException::class, 'to boot()');
    } finally {
        RecordingPlugin::$usesMenuInRegister = false;
    }

    expect(app(Panels::class)->admin()->hasPlugin('recording'))->toBeTrue();
});

it('refuses a plugin given after the panels were built', function () {
    expect(fn () => Hata::panel('admin')->plugin(new RecordingPlugin))->toThrow(LogicException::class, 'came too late')
        ->and(RecordingPlugin::$log)->toBe([]);
});
