<?php

use Hata\Panels\Panel;
use Hata\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;

it('builds addresses and route names through the panel', function () {
    $panel = (new Panel)->id('partners')->path('partners');

    expect($panel->getId())->toBe('partners')
        ->and($panel->getPath())->toBe('partners')
        ->and($panel->routeName('dashboard'))->toBe('partners.dashboard')
        ->and($panel->resourcePrefix())->toBe('')
        ->and($panel->isAdmin())->toBeFalse();

    $admin = (new Panel)->id('admin')->path('admin');

    expect($admin->resourcePrefix())->toBe('resources')
        ->and($admin->routeName('resources.index'))->toBe('admin.resources.index')
        ->and($admin->isAdmin())->toBeTrue();
});

it('keeps what the provider configures', function () {
    $panel = (new Panel)
        ->id('partners')
        ->path('partners')
        ->brandName('Partners')
        ->brandLogo('/logo.svg')
        ->colors(['accent' => 'emerald'])
        ->topNavigation()
        ->maxContentWidth('7xl')
        ->contentAlignment('center')
        ->middleware(['throttle:60,1'])
        ->authMiddleware(['password.confirm']);

    expect($panel->getBrandName())->toBe('Partners')
        ->and($panel->getBrandLogo())->toBe('/logo.svg')
        ->and($panel->getColors())->toBe(['accent' => 'emerald'])
        ->and($panel->hasTopNavigation())->toBeTrue()
        ->and($panel->getMaxContentWidth())->toBe('7xl')
        ->and($panel->getContentAlignment())->toBe('center')
        ->and($panel->getMiddleware())->toBe(['throttle:60,1'])
        ->and($panel->getAuthMiddleware())->toBe(['password.confirm'])
        ->and($panel->getAuthGuard())->toBeNull()
        ->and($panel->getResources())->toBe([])
        ->and($panel->getPages())->toBe([])
        ->and($panel->getWidgets())->toBe([]);

    $defaults = new Panel;

    expect($defaults->getBrandName())->toBeNull()
        ->and($defaults->getBrandLogo())->toBeNull()
        ->and($defaults->getColors())->toBeNull()
        ->and($defaults->hasTopNavigation())->toBeFalse()
        ->and($defaults->getMaxContentWidth())->toBeNull()
        ->and($defaults->getContentAlignment())->toBeNull();
});

it('refuses what is not supported yet', function (Closure $call) {
    expect(fn () => $call(new Panel))->toThrow(LogicException::class, 'not supported yet');
})->with([
    'login' => [fn (Panel $panel) => $panel->login()],
    'authGuard' => [fn (Panel $panel) => $panel->authGuard('x')],
    'tenant' => [fn (Panel $panel) => $panel->tenant(stdClass::class)],
]);

it('leaves record queries untouched', function () {
    $query = Mockery::mock(Builder::class);
    $owner = new class extends Resource
    {
        public function form(): array
        {
            return [];
        }

        public function table(): array
        {
            return [];
        }
    };

    expect((new Panel)->id('partners')->scopeRecordQuery($query, $owner))->toBe($query);
});

it('has no provider until the registry gives it one', function () {
    expect(fn () => (new Panel)->id('partners')->provider())->toThrow(LogicException::class);
});
