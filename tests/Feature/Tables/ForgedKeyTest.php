<?php

use App\Models\User;
use Hata\Hata;
use Hata\Support\Admin\Lists\RowAction;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Resources\Machine;

/*
 * A key the browser sends for a list of integer keys that is not an integer (forged, or a stale page) answers as a
 * record that is gone, on every database: PostgreSQL refuses a text compared with a bigint with an error.
 */

beforeEach(function () {
    seedRolesAndPermissions();
});

it('answers a forged text key on an integer list as a gone record', function (string $key) {
    Hata::rowActions('resources.users')->add(new RowAction(key: 'wave', label: 'Wave', icon: 'hand-raised', action: fn (Model $record): string => 'Waved'));
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());

    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])
        ->call('runRowAction', 'wave', $key)->assertOk()->assertDispatched('toast-show', recordGoneToast())
        ->call('confirmRowAction', 'wave', $key)->assertOk()->assertDispatched('toast-show', recordGoneToast());
})->with(['abc', '1abc', '1.5', '99999999999999999999']);

it('answers a forged text key on a page of a model\'s records as a gone record', function () {
    Hata::rowActions('pages.reports')->add(new RowAction(key: 'wave', label: 'Wave', icon: 'hand-raised', action: fn (Model $record): string => 'Waved'));
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'reports.view'])->create());
    $machine = new Machine;
    $machine->forceFill(['name' => 'Lathe', 'power' => 10])->save();

    Livewire::test(ReportsPage::class)
        ->call('runRowAction', 'wave', 'abc')->assertOk()->assertDispatched('toast-show', recordGoneToast())
        ->call('runRowAction', 'wave', (string) $machine->id)->assertOk()->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === 'Waved');
});
