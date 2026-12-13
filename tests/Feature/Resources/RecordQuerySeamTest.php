<?php

use App\Models\User;
use Hata\Hata;
use Hata\Resources\Resources;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $this->maker = Maker::query()->forceCreate(['name' => 'Hidden maker']);
    $this->machine = Machine::query()->forceCreate(['name' => 'Hidden machine', 'maker_id' => $this->maker->id]);

    // the seam tenancy will use: every record query of the engine in the admin finds nothing
    Hata::panel('admin')->modifyRecordQueryUsing(fn ($query) => $query->whereRaw('1 = 0'));
});

afterEach(function () {
    Hata::panel('admin')->modifyRecordQueryUsing(null);
});

it('hides the records from the list', function () {
    $this->get('/admin/resources/machines')->assertOk()->assertDontSee('Hidden machine');
});

it('hides a record from its edit page', function () {
    $this->get("/admin/resources/machines/{$this->machine->id}/edit")->assertNotFound();
});

it('hides a record from a delete', function () {
    Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])
        ->call('runRowAction', 'delete', $this->machine->id);

    expect(Machine::query()->whereKey($this->machine->id)->exists())->toBeTrue();
});

it('hides the related records from a relation\'s options', function () {
    Livewire::test('hata::admin.resources.create', ['resource' => 'machines'])
        ->assertOk()
        ->assertDontSee('Hidden maker');
});

it('leaves the queries as they are outside the panels', function () {
    expect(app(Resources::class)->get('machines')->recordQuery()->count())->toBe(1);
});
