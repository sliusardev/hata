<?php

use Hata\Panels\Panels;
use Hata\Resources\RelationManagers\ReturnAddress;
use Hata\Resources\Resources;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Maker;

beforeEach(function () {
    seedRolesAndPermissions();
    rmUser(['makers.view', 'makers.edit', 'machines.view', 'machines.create', 'machines.edit', 'machines.delete']);
});

function returnMaker(string $name = 'Bosch'): Maker
{
    $maker = new Maker;
    $maker->forceFill(['name' => $name])->save();

    return $maker;
}

function returnParse(string $return): ?ReturnAddress
{
    return ReturnAddress::parse($return, app(Panels::class)->admin(), app(Resources::class)->get('machines'));
}

it('accepts the parent\'s edit page of a relation over the child\'s model', function () {
    $bosch = returnMaker();
    $address = returnParse("/admin/resources/makers/{$bosch->id}/edit?relation=machines");

    expect($address)->not->toBeNull()
        ->and($address?->owner->is($bosch))->toBeTrue()
        ->and($address?->relationship)->toBe('machines')
        ->and($address?->title())->toBe('Bosch')
        ->and($address?->fixed())->toBe(['maker_id' => $bosch->id])
        ->and($address?->url())->toBe(route('admin.resources.edit', ['resource' => 'makers', 'record' => $bosch->id, 'relation' => 'machines']));
});

it('refuses another resource over the same model as the child: only the manager\'s related resource is tied', function () {
    $bosch = returnMaker();
    $sibling = new class extends MachineResource
    {
        public function key(): string
        {
            return 'other-machines';
        }
    };
    app(Resources::class)->register($sibling);
    $return = "/admin/resources/makers/{$bosch->id}/edit?relation=machines";

    expect(ReturnAddress::parse($return, app(Panels::class)->admin(), app(Resources::class)->get('other-machines')))->toBeNull()
        ->and(returnParse($return))->not->toBeNull();
});

it('ignores any other address', function (Closure $return) {
    $bosch = returnMaker();

    expect(returnParse($return($bosch)))->toBeNull();

    Livewire::withQueryParams(['return' => $return($bosch)])
        ->test('hata::admin.resources.create', ['resource' => 'machines'])
        ->assertSet('returnTo', '')
        ->assertDontSeeHtml('data-test="return-tie"');
})->with([
    'another site' => fn (Maker $maker) => "https://evil.test/admin/resources/makers/{$maker->id}/edit?relation=machines",
    'a scheme-relative address' => fn (Maker $maker) => "//evil.test/admin/resources/makers/{$maker->id}/edit?relation=machines",
    'a backslash' => fn (Maker $maker) => "/\\evil.test/admin/resources/makers/{$maker->id}/edit?relation=machines",
    'the parent\'s list' => fn (Maker $maker) => '/admin/resources/makers?relation=machines',
    'a prefix of the edit page' => fn (Maker $maker) => "/admin/resources/makers/{$maker->id}/edit/more?relation=machines",
    'no relation' => fn (Maker $maker) => "/admin/resources/makers/{$maker->id}/edit",
    'an unknown relation' => fn (Maker $maker) => "/admin/resources/makers/{$maker->id}/edit?relation=parent",
    'a relation of another resource' => fn (Maker $maker) => "/admin/resources/machines/{$maker->id}/edit?relation=machines",
    'a parent that is not there' => fn (Maker $maker) => '/admin/resources/makers/999999/edit?relation=machines',
]);

it('ignores a parent the user may not open', function () {
    rmUser(['machines.view', 'machines.create']);
    $bosch = returnMaker();

    expect(returnParse("/admin/resources/makers/{$bosch->id}/edit?relation=machines"))->toBeNull();
});

it('names the parent in the back link, and goes back after creating or deleting, but stays after saving', function () {
    $bosch = returnMaker();
    $return = "/admin/resources/makers/{$bosch->id}/edit?relation=machines";
    $back = route('admin.resources.edit', ['resource' => 'makers', 'record' => $bosch->id, 'relation' => 'machines']);

    Livewire::withQueryParams(['return' => $return])
        ->test('hata::admin.resources.create', ['resource' => 'machines'])
        ->assertSeeHtml('href="'.e($back).'"')
        ->set('data.name', 'Drill')
        ->call('save')
        ->assertRedirect($back);

    $drill = Machine::query()->where('name', 'Drill')->sole();

    Livewire::withQueryParams(['return' => $return])
        ->test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $drill->id])
        ->assertSeeHtml('href="'.e($back).'"')
        ->assertDontSeeHtml('data-test="return-tie"')
        ->set('data.name', 'Hammer drill')
        ->call('save')
        ->assertNoRedirect()
        ->callAction('delete')
        ->assertRedirect($back);

    expect(Machine::query()->find($drill->id))->toBeNull();
});

it('gives the back link for a parent the user may only view, but refuses to tie a new record to it', function () {
    rmUser(['makers.view', 'machines.view', 'machines.create', 'machines.edit']);
    $bosch = returnMaker();
    $return = "/admin/resources/makers/{$bosch->id}/edit?relation=machines";
    $drill = new Machine;
    $drill->forceFill(['name' => 'Drill', 'maker_id' => $bosch->id])->save();

    expect(returnParse($return))->not->toBeNull()
        ->and(returnParse($return)?->allowsCreating(auth()->user()))->toBeFalse();

    Livewire::withQueryParams(['return' => $return])
        ->test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $drill->id])
        ->assertSeeHtml('href="'.e(route('admin.resources.edit', ['resource' => 'makers', 'record' => $bosch->id, 'relation' => 'machines'])).'"');

    Livewire::withQueryParams(['return' => $return])
        ->test('hata::admin.resources.create', ['resource' => 'machines'])
        ->assertForbidden();

    expect(Machine::query()->count())->toBe(1);
});

it('matches the address on a copy of the route, leaving the page\'s own route as it was', function () {
    $bosch = returnMaker();
    // the makers' edit page is the page's own route here: the address names the same route for another record
    $route = app('router')->getRoutes()->getByName('admin.resources.pages.makers.edit');
    assert($route instanceof Route);
    $request = Request::create('/admin/resources/makers/7/edit');
    $route->bind($request);
    $request->setRouteResolver(fn () => $route);
    app()->instance('request', $request);

    expect(returnParse("/admin/resources/makers/{$bosch->id}/edit?relation=machines"))->not->toBeNull()
        ->and($route->parameter('record'))->toBe('7');
});
