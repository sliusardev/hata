<?php

use App\Models\User;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Http\Middleware\AuthorizeResourcePage;
use Hata\Resources\Resources;
use Illuminate\Http\Request;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\PagelessMakerResource;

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

    expect($route->getName())->toBe('admin.resources.pages.makers.index')
        ->and($route->getAction('livewire_component'))->toBe('fixtures.makers-index')
        ->and($route->gatherMiddleware())->toContain('web', 'auth', 'verified', 'can:admin.access', AuthorizeResourcePage::class.':index');
});

test('the replaced list opens with any of view, edit and create, as Hata\'s list does', function (string $permission) {
    actingAsMakersUser([$permission]);

    $this->get('/admin/resources/makers')->assertOk()->assertSeeHtml('data-test="custom-makers-index"');
})->with(['makers.view', 'makers.edit', 'makers.create']);

test('a replaced page that extends no Hata page still holds the resource\'s permissions', function () {
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);
    $address = route('admin.resources.edit', ['resource' => 'makers', 'record' => $maker->id]);

    expect($address)->toEndWith("/admin/resources/makers/{$maker->id}/edit");

    actingAsMakersUser(['machines.view', 'machines.edit']);
    $this->get($address)->assertForbidden();

    // as Hata's edit page: `view` opens it (read-only there), a record outside the resource's query is a 404
    actingAsMakersUser(['makers.view']);
    $this->get($address)->assertOk()->assertSeeHtml('data-test="custom-maker-edit"')->assertSee("Maker {$maker->id}");
    $this->get('/admin/resources/makers/999999/edit')->assertNotFound();

    expect(routeAnswering($address)->getName())->toBe('admin.resources.pages.makers.edit');
});

test('a replaced page that extends no Hata page checks the permissions again on its update requests', function () {
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);
    $user = actingAsMakersUser(['makers.view']);

    $page = $this->get(route('admin.resources.edit', ['resource' => 'makers', 'record' => $maker->id]))->assertOk();

    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $matches);
    $snapshot = collect($matches[1])
        ->map(fn (string $encoded): string => html_entity_decode($encoded, ENT_QUOTES))
        ->first(fn (string $decoded): bool => str_contains((string) data_get(json_decode($decoded, true), 'memo.name'), 'maker-edit'));

    expect($snapshot)->toBeString();

    $update = fn () => $this->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
        ]],
    ]);

    app('livewire')->flushState();
    $update()->assertOk();

    $user->revokePermissionTo('makers.view');
    app('livewire')->flushState();

    $update()->assertForbidden();
});

test('the pages a resource does not replace stay Hata\'s, and other resources keep theirs', function () {
    actingAsMakersUser(['makers.view', 'makers.create', 'makers.edit', 'machines.view']);

    $this->get(route('admin.resources.create', 'makers'))->assertOk()->assertSeeHtml('data-test="record-form"');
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
        ->and($replaced->getName())->toBe('admin.resources.pages.makers.index')
        ->and($generic->getName())->toBe('admin.resources.index')
        ->and($cached->getByName('admin.resources.index')?->uri())->toBe('admin/resources/{resource}');
});

test('a resource may do without its create and edit pages', function () {
    app(Resources::class)->register($resource = new PagelessMakerResource);
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);
    actingAsMakersUser(['brands.view', 'brands.create', 'brands.edit']);

    expect($resource->hasPage('index'))->toBeTrue()->and($resource->hasPage('create'))->toBeFalse()->and($resource->hasPage('edit'))->toBeFalse();
    Livewire::test('hata::admin.resources.create', ['resource' => 'brands'])->assertNotFound();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'brands', 'record' => $maker->id])->assertNotFound();
    Livewire::test('hata::admin.resources.index', ['resource' => 'brands'])->assertSee('Bosch')
        ->assertActionHidden('create', placement: 'header')->assertActionHidden('edit', record: $maker);
    $this->artisan('hata:admin')->expectsOutputToContain('brands: no edit page')->assertSuccessful();
});

test('hata:admin names the pages a resource replaces', function () {
    $this->artisan('hata:admin')
        ->expectsOutputToContain('makers: the index page is replaced by [fixtures.makers-index]')
        ->expectsOutputToContain('makers: the edit page is replaced by [fixtures.maker-edit]')
        ->doesntExpectOutputToContain('machines: the index page')
        ->assertSuccessful();
});

test('a resource names only the pages it can replace', function (array $pages, string $message) {
    $resource = new class extends MakerResource
    {
        /** @var array<mixed> */
        public array $replaced = [];

        public function key(): string
        {
            return 'brands';
        }

        public function getPages(): array
        {
            /** @var array{index?: string, create?: string|false, edit?: string|false} */
            return $this->replaced;
        }
    };
    $resource->replaced = $pages;

    expect(fn () => app(Resources::class)->register($resource))
        ->toThrow(ResourceRegistrationException::class, $message);
})->with([
    'an unknown page' => [['show' => 'brands.show'], 'The resource [brands] replaces the page [show]: getPages() names a Livewire component for index, create or edit only.'],
    'no list' => [['index' => false], 'The resource [brands] replaces its [index] page without a component'],
    'an empty name' => [['index' => ' '], 'The resource [brands] replaces its [index] page without a component'],
]);
