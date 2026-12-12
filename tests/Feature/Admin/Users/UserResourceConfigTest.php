<?php

use App\Models\User;
use Hata\Hata;
use Hata\Providers\ResourcesServiceProvider;
use Hata\Resources\Resources;
use Hata\Resources\UserResource;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Permissions\PermissionRegistry;
use Livewire\Livewire;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\SiteUserResource;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('admin')->create(['name' => 'Chief']));
});

/**
 * Builds the users resource from `hata.users.resource` as the registry does at boot, in a registry of its own.
 */
function usersResourceFromConfig(): Resources
{
    $resources = new Resources(app(PermissionRegistry::class));
    $resources->register(app(ResourcesServiceProvider::userResourceClass()));
    app()->instance(Resources::class, $resources);

    return $resources;
}

test('Hata registers its own users resource when the config names none', function () {
    config(['hata.users.resource' => null]);

    expect(ResourcesServiceProvider::userResourceClass())->toBe(UserResource::class)
        ->and(app(Resources::class)->get('users'))->toBeInstanceOf(UserResource::class)
        ->and(app(Resources::class)->get('users')::getModel())->toBe(User::class);
});

test('a subclass named in the config adds a field that is saved and a column', function () {
    config(['hata.users.resource' => SiteUserResource::class]);
    expect(usersResourceFromConfig()->get('users'))->toBeInstanceOf(SiteUserResource::class);
    $user = User::factory()->withRole('author')->create(['gender' => 'male']);

    expect(Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html())->toContain('male');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'users', 'record' => $user->id])
        ->assertSet('data.gender', 'male')
        ->set('data.gender', 'other')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->gender)->toBe('other')
        ->and($user->fresh()->roles->pluck('name')->all())->toBe(['author']);
});

test('a class in the config that is not the users resource is refused, naming the key', function (mixed $class) {
    config(['hata.users.resource' => $class]);

    expect(fn () => ResourcesServiceProvider::userResourceClass())
        ->toThrow(InvalidArgumentException::class, 'The config key [hata.users.resource] names [');
})->with([
    'another resource' => [MachineResource::class],
    'no class' => ['App\\Nothing'],
    'not a string' => [[UserResource::class]],
]);

test('extension columns on resources.users join the list', function () {
    Hata::columns('resources.users')->add(new TableColumn('initial', 'Initial', fn (User $user): string => 'init-'.mb_substr($user->name, 0, 1), order: 15));

    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html();

    expect($html)->toContain('Initial')->toContain('init-C');
});
