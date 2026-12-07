<?php

use App\Models\User;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Resources\Resources;
use Illuminate\Http\Request;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * @param  list<string>  $permissions
 */
function actingAsMakersUser(array $permissions): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * The route that answers a GET of the admin address.
 */
function routeAnswering(string $uri): Route
{
    return Router::getRoutes()->match(Request::create($uri));
}

test('a resource\'s replaced list is its own component at the same address', function () {
    actingAsMakersUser(['makers.view']);
    Maker::query()->forceCreate(['name' => 'Bosch']);

    expect(route('admin.resources.index', 'makers'))->toEndWith('/admin/resources/makers');

    $this->get(route('admin.resources.index', 'makers'))
        ->assertOk()
        ->assertSeeHtml('data-test="custom-makers-index"')
        ->assertSee('1 makers');
});

test('the replaced list is checked like Hata\'s: the admin middleware, then the resource\'s permissions', function () {
    $this->get('/admin/resources/makers')->assertRedirect(route('login'));

    actingAsMakersUser([]);
    $this->get('/admin/resources/makers')->assertForbidden();

    $route = routeAnswering('/admin/resources/makers');

    expect($route->getName())->toBeNull()
        ->and($route->getAction('livewire_component'))->toBe('fixtures.makers-index')
        ->and($route->gatherMiddleware())->toContain('web', 'auth', 'verified', 'can:admin.access');
});

test('the pages a resource does not replace stay Hata\'s, and other resources keep theirs', function () {
    actingAsMakersUser(['makers.view', 'makers.create', 'makers.edit', 'machines.view']);
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);

    $this->get(route('admin.resources.create', 'makers'))->assertOk()->assertSeeHtml('data-test="record-form"');
    $this->get(route('admin.resources.edit', ['resource' => 'makers', 'record' => $maker->id]))->assertOk()->assertSeeHtml('data-test="record-form"');
    $this->get(route('admin.resources.index', 'machines'))->assertOk()->assertDontSeeHtml('data-test="custom-makers-index"');

    expect(routeAnswering('/admin/resources/makers/create')->getName())->toBe('admin.resources.create')
        ->and(routeAnswering('/admin/resources/machines')->getName())->toBe('admin.resources.index');
});

test('the replaced list and Hata\'s pages keep their order in a cached route list', function () {
    // as `route:cache` writes the list and a request with cached routes reads it
    $routes = Router::getRoutes();
    $routes->refreshNameLookups();

    foreach ($routes as $route) {
        $route->prepareForSerialization();
    }

    ['compiled' => $compiled, 'attributes' => $attributes] = $routes->compile();
    $cached = (new CompiledRouteCollection($compiled, $attributes))->setRouter(app('router'))->setContainer(app());

    $replaced = $cached->match(Request::create('/admin/resources/makers'));
    $generic = $cached->match(Request::create('/admin/resources/machines'));

    expect($replaced->getAction('livewire_component'))->toBe('fixtures.makers-index')
        ->and($replaced->parameter('resource'))->toBe('makers')
        ->and($generic->getName())->toBe('admin.resources.index')
        ->and($cached->getByName('admin.resources.index')?->uri())->toBe('admin/resources/{resource}');
});

test('hata:admin names the pages a resource replaces', function () {
    $this->artisan('hata:admin')
        ->expectsOutputToContain('makers: the index page is replaced by [fixtures.makers-index]')
        ->doesntExpectOutputToContain('machines: the index page')
        ->assertSuccessful();
});

test('a resource names only the pages it can replace', function (array $pages) {
    $resource = new class extends MakerResource
    {
        /** @var array<mixed> */
        public array $replaced = [];

        public function key(): string
        {
            return 'brands';
        }

        public function pages(): array
        {
            /** @var array{index?: string, create?: string, edit?: string} */
            return $this->replaced;
        }
    };
    $resource->replaced = $pages;

    expect(fn () => app(Resources::class)->register($resource))
        ->toThrow(ResourceRegistrationException::class, '[brands]');
})->with([
    'an unknown page' => [['show' => 'brands.show']],
    'an empty name' => [['index' => '']],
]);
