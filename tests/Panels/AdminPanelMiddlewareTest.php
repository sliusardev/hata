<?php

use App\Hata\Panels\PartnerPanelProvider;
use App\Models\User;
use Hata\Http\Middleware\ServePanel;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Panels\MarkPanelRequest;
use Tests\Fixtures\Panels\MiddlewareAdminPanelProvider;

beforeEach(function () {
    seedRolesAndPermissions();
});

it('runs the admin panel\'s middleware on Hata\'s own admin routes too, after its access checks', function () {
    withBootConfig($this, ['hata.panels' => [MiddlewareAdminPanelProvider::class, PartnerPanelProvider::class]], function () {
        test()->actingAs(User::factory()->withRole('super-admin')->create());

        foreach (['/admin', '/admin/media', '/admin/content/pages', '/admin/users'] as $url) {
            test()->get($url)->assertOk()->assertHeader('X-Panel-Middleware', 'admin');
        }

        expect(Route::getRoutes()->getByName('admin.media.zip')->middleware())->toBe([
            'web', 'auth', 'verified', 'can:admin.access', ServePanel::class.':admin', MarkPanelRequest::class.':admin', 'can:media.view',
        ]);
    });
});

it('leaves Hata\'s own admin routes as they were when the admin panel adds no middleware', function () {
    expect(Route::getRoutes()->getByName('admin.media.zip')->middleware())->toBe([
        'web', 'auth', 'verified', 'can:admin.access', ServePanel::class.':admin', 'can:media.view',
    ]);

    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $this->get('/admin/media')->assertOk()->assertHeaderMissing('X-Panel-Middleware');
});
