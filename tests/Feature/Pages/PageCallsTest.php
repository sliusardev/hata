<?php

use App\Models\User;
use Hata\Hata;
use Hata\Livewire\Admin\Media\MediaLibraryPage;
use Hata\Pages\Page;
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

it('refuses "Save and go" on a page with no form as a missing method, not an error', function () {
    $user = User::factory()->withPermissions(['admin.access', 'media.view'])->create();
    $this->actingAs($user);

    expect(fn () => Livewire::test(MediaLibraryPage::class)->call('saveAndGo', '/x'))
        ->toThrow(MethodNotFoundException::class);
});

it('gives no page a method of its own named like a public property, which $wire would read as the property', function () {
    // `$wire.sort(…)` returned the base's `$sort` string instead of calling the media library's own sort(), 2026-12-21
    foreach (Hata::pages()->all() as $entry) {
        $class = new ReflectionClass($entry->class);
        $properties = array_map(fn (ReflectionProperty $property) => $property->getName(), array_filter(
            $class->getProperties(ReflectionProperty::IS_PUBLIC),
            fn (ReflectionProperty $property) => ! $property->isStatic(),
        ));
        $ownMethods = array_filter(
            array_map(fn (ReflectionMethod $method) => $method->getName(), $class->getMethods(ReflectionMethod::IS_PUBLIC)),
            fn (string $method) => ! method_exists(Page::class, $method),
        );

        expect(array_values(array_intersect($ownMethods, $properties)))->toBe([], $entry->class);
    }
});
