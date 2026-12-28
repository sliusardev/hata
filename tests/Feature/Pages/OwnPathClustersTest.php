<?php

use App\Models\User;
use Hata\Hata;
use Hata\Pages\Cluster;
use Hata\Pages\Page;
use Hata\Pages\Pages;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminMenuItem;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * A cluster outside the admin, at `/my-area`, open to every signed-in user.
 */
class OwnPathAreaCluster extends Cluster
{
    public function key(): string
    {
        return 'area';
    }

    public function title(): string
    {
        return 'Area';
    }

    public function path(): ?string
    {
        return 'my-area';
    }

    public function requiresAdminAccess(): bool
    {
        return false;
    }
}

class OwnPathAreaProfilePage extends Page
{
    public function title(): string
    {
        return 'Area profile';
    }

    public function cluster(): ?string
    {
        return OwnPathAreaCluster::class;
    }

    public function slug(): string
    {
        return 'profile';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function navigationSort(): int
    {
        return 10;
    }
}

/**
 * Keeps its default permission, `own-path-area-secret.view`.
 */
class OwnPathAreaSecretPage extends Page
{
    public function title(): string
    {
        return 'Area secret';
    }

    public function cluster(): ?string
    {
        return OwnPathAreaCluster::class;
    }

    public function slug(): string
    {
        return 'secret';
    }

    public function navigationSort(): int
    {
        return 5;
    }
}

class OwnPathAreaConfirmPage extends Page
{
    public function title(): string
    {
        return 'Area confirm';
    }

    public function cluster(): ?string
    {
        return OwnPathAreaCluster::class;
    }

    public function slug(): string
    {
        return 'confirm';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function routeMiddleware(): array
    {
        return ['password.confirm'];
    }
}

class OwnPathAreaProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->add(OwnPathAreaSecretPage::class)->add(OwnPathAreaProfilePage::class)->add(OwnPathAreaConfirmPage::class);
    }
}

/**
 * A cluster with its own path that still requires admin access.
 */
class OwnPathStaffCluster extends Cluster
{
    public function key(): string
    {
        return 'staff';
    }

    public function title(): string
    {
        return 'Staff';
    }

    public function path(): ?string
    {
        return 'staff-area/tools';
    }
}

class OwnPathStaffPage extends Page
{
    public function title(): string
    {
        return 'Staff tools';
    }

    public function cluster(): ?string
    {
        return OwnPathStaffCluster::class;
    }

    public function slug(): string
    {
        return 'board';
    }

    public function permission(): ?string
    {
        return null;
    }
}

class OwnPathStaffProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->add(OwnPathStaffPage::class);
    }
}

/**
 * Under the admin, yet open without admin access: a mistake.
 */
class OwnPathOpenAdminCluster extends Cluster
{
    public function title(): string
    {
        return 'Open';
    }

    public function requiresAdminAccess(): bool
    {
        return false;
    }
}

class OwnPathOpenAdminPage extends Page
{
    public function cluster(): ?string
    {
        return OwnPathOpenAdminCluster::class;
    }
}

class OwnPathBadPathCluster extends Cluster
{
    public static string $path = 'My Area';

    public function title(): string
    {
        return 'Bad';
    }

    public function path(): ?string
    {
        return self::$path;
    }
}

class OwnPathBadPathPage extends Page
{
    public function cluster(): ?string
    {
        return OwnPathBadPathCluster::class;
    }
}

/**
 * At `/login/extra`: Fortify's `login` holds the first segment.
 */
class OwnPathTakenCluster extends Cluster
{
    public function key(): string
    {
        return 'taken';
    }

    public function title(): string
    {
        return 'Taken';
    }

    public function path(): ?string
    {
        return 'login/extra';
    }
}

class OwnPathTakenPage extends Page
{
    public function cluster(): ?string
    {
        return OwnPathTakenCluster::class;
    }

    public function permission(): ?string
    {
        return null;
    }
}

class OwnPathTakenProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->add(OwnPathTakenPage::class);
    }
}

/**
 * Its key, `dashboard`, would make its redirect the route name `dashboard`, which Hata's dashboard redirect has.
 */
class OwnPathNamedCluster extends Cluster
{
    public function key(): string
    {
        return 'home';
    }

    public function title(): string
    {
        return 'Named';
    }

    public function path(): ?string
    {
        return 'named-area';
    }
}

class OwnPathNamedPage extends Page
{
    public function cluster(): ?string
    {
        return OwnPathNamedCluster::class;
    }

    public function permission(): ?string
    {
        return null;
    }
}

class OwnPathNamedProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->add(OwnPathNamedPage::class);
    }
}

it('declares a cluster under the admin by default', function () {
    $cluster = new OwnPathOpenAdminCluster;

    expect((new OwnPathStaffCluster)->requiresAdminAccess())->toBeTrue()
        ->and($cluster->path())->toBeNull()
        ->and((new OwnPathStaffCluster)->routeName())->toBe('staff')
        ->and((new OwnPathOpenAdminPage)->routeMiddleware())->toBe([]);
});

it('serves the pages of a cluster with its own path outside the admin, under its own names, with no admin menu entry', function () {
    withClusterModules($this, [OwnPathAreaProvider::class], function () {
        $pages = app(Pages::class);
        $profile = $pages->find('own-path-area-profile');

        expect($profile?->path())->toBe('my-area/profile')
            ->and($profile?->route())->toBe('area.profile')
            ->and($profile?->underAdmin())->toBeFalse()
            ->and(route('area.profile', absolute: false))->toBe('/my-area/profile')
            ->and(route('area.secret', absolute: false))->toBe('/my-area/secret')
            ->and(route('area', absolute: false))->toBe('/my-area')
            ->and(Route::has('admin.pages.own-path-area-profile'))->toBeFalse()
            ->and(Route::has('admin.clusters.area'))->toBeFalse()
            ->and(Route::getRoutes()->getByName('area.profile')?->gatherMiddleware())->toBe(['web', 'auth', 'verified'])
            ->and(collect(app(AdminMenu::class)->all())->contains(fn (AdminMenuItem $item): bool => $item->key === 'area'))->toBeFalse();
    });
});

it('sends a guest to the login, and lets a signed-in user without admin access in, the page permission still checked', function () {
    withClusterModules($this, [OwnPathAreaProvider::class], function () {
        test()->get('/my-area/profile')->assertRedirect(route('login'));
        test()->get('/my-area')->assertRedirect(route('login'));

        test()->actingAs(User::factory()->create());

        test()->get('/my-area/profile')->assertOk()->assertSee('Area profile');
        test()->get('/my-area/secret')->assertForbidden();
        // the first page by order is the secret one: the redirect skips it
        test()->get('/my-area')->assertRedirect('/my-area/profile');

        Livewire::test(OwnPathAreaProfilePage::class)->assertOk();

        test()->actingAs(User::factory()->withPermissions(['own-path-area-secret.view'])->create());

        test()->get('/my-area/secret')->assertOk()->assertSee('Area secret');
        test()->get('/my-area')->assertRedirect('/my-area/secret');
    });
});

it('applies a page\'s route middleware', function () {
    withClusterModules($this, [OwnPathAreaProvider::class], function () {
        expect(Route::getRoutes()->getByName('area.confirm')?->gatherMiddleware())->toBe(['web', 'auth', 'verified', 'password.confirm']);

        test()->actingAs(User::factory()->create());

        test()->get('/my-area/confirm')->assertRedirect(route('password.confirm'));
        test()->withSession(['auth.password_confirmed_at' => time()])->get('/my-area/confirm')->assertOk()->assertSee('Area confirm');
    });
});

it('keeps admin access on a cluster with its own path that requires it', function () {
    withClusterModules($this, [OwnPathStaffProvider::class], function () {
        expect(route('staff.board', absolute: false))->toBe('/staff-area/tools/board')
            ->and(route('staff', absolute: false))->toBe('/staff-area/tools');

        test()->actingAs(User::factory()->create());
        test()->get('/staff-area/tools/board')->assertForbidden();

        test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
        test()->get('/staff-area/tools/board')->assertOk()->assertSee('Staff tools');
        test()->get('/staff-area/tools')->assertRedirect('/staff-area/tools/board');
    });
});

it('refuses a cluster under the admin that does not require admin access, and a path that is not segments', function (string $path) {
    expect(fn () => Hata::pages()->add(OwnPathOpenAdminPage::class))
        ->toThrow(InvalidArgumentException::class, 'its cluster ['.OwnPathOpenAdminCluster::class.'] is under the admin, so it cannot open its pages without admin.access');

    OwnPathBadPathCluster::$path = $path;

    expect(fn () => Hata::pages()->add(OwnPathBadPathPage::class))
        ->toThrow(InvalidArgumentException::class, "its cluster's path [{$path}] is not lowercase letters, digits and hyphens, with / between segments");
})->with(['My Area', '/area', 'area/', 'a//b', 'área', '']);

it('refuses a path whose first segment another route has, and a route name another route has', function () {
    expect(fn () => withClusterModules($this, [OwnPathTakenProvider::class], fn () => null))
        ->toThrow(InvalidArgumentException::class, 'The cluster ['.OwnPathTakenCluster::class.'] cannot have its routes: the first segment [login] of its path [login/extra] is already the route [login].')
        ->and(fn () => withClusterModules($this, [OwnPathNamedProvider::class], fn () => null))
        ->toThrow(InvalidArgumentException::class, 'The cluster ['.OwnPathNamedCluster::class.'] cannot have its routes: the route name [home] is already taken.');
});
