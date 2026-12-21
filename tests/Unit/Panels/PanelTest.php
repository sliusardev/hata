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

it('keeps the panel\'s own look', function () {
    $panel = (new Panel)
        ->viteTheme('resources/css/panels/partners.css')
        ->font('IBM Plex Sans')
        ->favicon('/partners.svg')
        ->darkMode(false);

    expect($panel->getViteTheme())->toBe(['entries' => ['resources/css/panels/partners.css'], 'buildDirectory' => 'build'])
        ->and($panel->getFontFamily())->toBe('IBM Plex Sans')
        ->and($panel->getFontUrl())->toBe('https://fonts.bunny.net/css?family=ibm-plex-sans:400,500,600')
        ->and($panel->hasBunnyFont())->toBeTrue()
        ->and($panel->getFavicon())->toBe('/partners.svg')
        ->and($panel->hasDarkMode())->toBeFalse();

    $panel->viteTheme(['resources/css/a.css', 'resources/js/a.js'], 'partners-build')->font('Inter', '/fonts/inter.css');

    expect($panel->getViteTheme())->toBe(['entries' => ['resources/css/a.css', 'resources/js/a.js'], 'buildDirectory' => 'partners-build'])
        ->and($panel->getFontUrl())->toBe('/fonts/inter.css')
        ->and($panel->hasBunnyFont())->toBeFalse()
        ->and($panel->font(null)->getFontUrl())->toBeNull();

    $defaults = new Panel;

    expect($defaults->getViteTheme())->toBeNull()
        ->and($defaults->getFontFamily())->toBeNull()
        ->and($defaults->getFontUrl())->toBeNull()
        ->and($defaults->getFavicon())->toBeNull()
        ->and($defaults->hasDarkMode())->toBeTrue();
});

it('refuses a font family that could break out of the stylesheet', function (string $family) {
    expect(fn () => (new Panel)->font($family))->toThrow(InvalidArgumentException::class, "The font family [{$family}]");
})->with(["Inter'; }", 'Inter</style>', '', ' Inter']);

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
