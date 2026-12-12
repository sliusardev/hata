<?php

use App\Models\User;
use Hata\Hata;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use Tests\Fixtures\Pages\ArrayReportPage;
use Tests\Fixtures\Pages\CompanyPage;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    seedRolesAndPermissions();
});

function callingPageUser(): User
{
    $user = User::factory()->withPermissions(['admin.access', 'reports.view', 'company.view'])->create();
    test()->actingAs($user);

    return $user;
}

it('refuses the browser a page\'s declaration and data methods, as Livewire refuses a missing one', function (string $method) {
    callingPageUser();
    $machine = new Machine;
    $machine->forceFill(['name' => 'Lathe', 'power' => 10])->save();

    expect(fn () => Livewire::test(ReportsPage::class)->call($method))
        ->toThrow(MethodNotFoundException::class);
})->with([
    'getTableRecords', 'records', 'getEloquentQuery', 'table', 'filters', 'recordActions', 'newModel', 'recordClass',
    'form', 'declaresRecords', 'defaultSort', 'tableDefaultSort', 'contentGrid', 'cardWidth', 'recordClasses', 'perPage',
    'key', 'title', 'permission', 'navigationIcon', 'isFiltered', 'hasForm', 'editorImages', 'getPage',
    'bootGuardsPage', 'renderingGuardsPage', 'listColumns', 'render', 'tableRecords', 'cluster', 'slug',
]);

it('refuses records() on a page that declares it', function () {
    ArrayReportPage::$rows = ArrayReportPage::defaultRows();
    Hata::pages()->add(ArrayReportPage::class);
    callingPageUser();

    expect(fn () => Livewire::test(ArrayReportPage::class)->call('records'))
        ->toThrow(MethodNotFoundException::class)
        ->and(fn () => Livewire::test(ArrayReportPage::class)->call('getTableRecords'))
        ->toThrow(MethodNotFoundException::class);
});

it('still lets the browser sort, filter, page and run the table\'s actions', function () {
    callingPageUser();

    Livewire::test(ReportsPage::class)
        ->call('sortBy', 'power')->assertOk()
        ->call('clearFilters')->assertOk()
        ->call('gotoPage', 1)->assertOk()
        ->call('nextPage')->assertOk()
        ->call('previousPage')->assertOk()
        ->call('$refresh')->assertOk();
});

it('still lets the browser call a site page\'s own public action', function () {
    callingPageUser();

    Livewire::test(CompanyPage::class)
        ->set('data.name', 'Hata LLC')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored.name', 'Hata LLC');
});
