<?php

use App\Models\User;
use Hata\Hata;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Testing\AssertsListQueries;
use Illuminate\Support\Str;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * A machine saved with its search index filled, as SaveRecord fills it.
 *
 * @param  array<string, mixed>  $attributes
 */
function listedMachine(string $name, array $attributes = []): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, ...$attributes]);
    $machine->fillSearchIndex([$name]);
    $machine->save();

    return $machine;
}

function listedMaker(string $name): Maker
{
    $maker = new Maker;
    $maker->forceFill(['name' => $name]);
    $maker->fillSearchIndex([$name]);
    $maker->save();

    return $maker;
}

/**
 * @param  list<string>  $permissions
 */
function actingAsResourceUser(array $permissions): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

function machineList(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => 'machines']);
}

it('opens for a user who may view, edit or create, and for nobody else', function () {
    actingAsResourceUser(['machines.view']);
    $this->get(route('admin.resources.index', ['resource' => 'machines']))->assertOk()->assertSee('Machines');

    actingAsResourceUser(['machines.create']);
    $this->get(route('admin.resources.index', ['resource' => 'machines']))->assertOk();

    actingAsResourceUser(['makers.view']);
    $this->get(route('admin.resources.index', ['resource' => 'machines']))->assertForbidden();
});

it('links a record to its edit page only for a user that page opens for', function () {
    $machine = listedMachine('Extruder');
    $edit = route('admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id], false);

    actingAsResourceUser(['machines.view']);
    machineList()->assertSee('Extruder')->assertSeeHtml('href="'.url($edit).'"');
    $this->get($edit)->assertOk();

    actingAsResourceUser(['machines.create']);
    machineList()->assertSee('Extruder')->assertDontSeeHtml($edit.'"');
    $this->get($edit)->assertForbidden();
});

it('offers the Edit row action only to a user who may both view and edit, as its page asks', function () {
    $machine = listedMachine('Extruder');
    $edit = route('admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id]);

    actingAsResourceUser(['machines.edit']);
    machineList()->assertSee('Extruder')->assertDontSeeHtml('data-test="row-action-edit-'.$machine->id.'"');
    $this->get($edit)->assertForbidden();

    actingAsResourceUser(['machines.view', 'machines.edit']);
    machineList()->assertSeeHtml('data-test="row-action-edit-'.$machine->id.'"');
    $this->get($edit)->assertOk();
});

it('answers 404 for a key that is not a resource', function () {
    actingAsResourceUser(['machines.view']);

    $this->get('/admin/resources/nothing')->assertNotFound();
});

it('shows the column labels, the values, a related value and a dash where the relation is missing', function () {
    actingAsResourceUser(['machines.view']);
    $maker = listedMaker('Siemens');
    $made = listedMachine('Extruder', ['maker_id' => $maker->id, 'featured' => true]);
    $loose = listedMachine('Lathe');

    machineList()
        ->assertSeeInOrder(['Name', 'Maker', 'Featured', 'Updated'])
        ->assertSee('Extruder')
        ->assertSee('Lathe')
        ->assertSeeHtml('data-test="list-row-'.$made->id.'"')
        ->assertSee('Siemens')
        ->assertSeeHtml('<span class="text-zinc-400 dark:text-zinc-500">—</span>');

    expect(machineList()->html())->toContain('data-test="list-row-'.$loose->id.'"');
});

it('opens a resource whose every nullable column is null', function () {
    actingAsResourceUser(['machines.view']);
    $machine = new Machine;
    $machine->forceFill(['name' => 'Bare'])->save();

    machineList()->assertOk()->assertSee('Bare');
});

it('shows the empty state while the resource has no record', function () {
    actingAsResourceUser(['machines.view']);

    machineList()
        ->assertSee(__('hata::resources.list.empty.title'))
        ->assertDontSeeHtml('data-test="list-row-');
});

it('searches the index, ignoring case in Cyrillic', function () {
    actingAsResourceUser(['machines.view']);
    listedMachine('Екструдер');
    listedMachine('Токарний верстат');

    machineList(['q' => 'екс'])
        ->assertSee('Екструдер')
        ->assertDontSee('Токарний верстат');

    machineList()
        ->set('search', 'НЕМАЄ')
        ->assertSee(__('hata::resources.list.no_results.title'))
        ->assertSee(__('hata::resources.list.no_results.clear'));
});

it('sorts by a sortable column both ways and ignores a forged sort', function () {
    actingAsResourceUser(['machines.view']);
    listedMachine('Beta');
    listedMachine('Alpha');
    listedMachine('Gamma');

    machineList()
        ->call('sortBy', 'name')
        ->assertSet('sort', 'name')
        ->assertSet('dir', 'asc')
        ->assertSeeInOrder(['Alpha', 'Beta', 'Gamma'])
        ->call('sortBy', 'name')
        ->assertSet('dir', 'desc')
        ->assertSeeInOrder(['Gamma', 'Beta', 'Alpha']);

    // the default: newest first
    machineList(['sort' => 'password', 'dir' => 'asc'])->assertSeeInOrder(['Gamma', 'Alpha', 'Beta']);

    machineList()->call('sortBy', 'password')->assertSet('sort', '');
});

it('narrows by a filter', function () {
    actingAsResourceUser(['machines.view']);
    listedMachine('Shown', ['featured' => true]);
    listedMachine('Hidden');

    machineList()
        ->set('filters.featured', '1')
        ->assertSee('Shown')
        ->assertDontSee('Hidden');
});

it('pages after the resource\'s page size', function () {
    actingAsResourceUser(['machines.view']);

    foreach (range(1, 26) as $number) {
        listedMachine('Machine '.Str::padLeft((string) $number, 2, '0'));
    }

    machineList()
        ->assertSee('Machine 26')
        ->assertDontSee('Machine 01')
        ->call('gotoPage', 2)
        ->assertSee('Machine 01')
        ->assertDontSee('Machine 26');
});

it('costs the same queries whatever the number of rows', function () {
    actingAsResourceUser(['machines.view', 'machines.edit', 'machines.delete']);
    $maker = listedMaker('Siemens');

    $this->assertListQueriesStable(
        function (int $count) use ($maker) {
            foreach (range(1, $count) as $ignored) {
                listedMachine('Machine '.Str::random(6), ['maker_id' => $maker->id]);
            }
        },
        fn () => machineList()->html(),
    );

    $this->assertListQueriesStable(
        function (int $count) {
            foreach (range(1, $count) as $ignored) {
                listedMaker('Maker '.Str::random(6));
            }
        },
        fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'makers'])->html(),
    );
});

it('asks before deleting a row, then deletes it and says so', function () {
    actingAsResourceUser(['machines.view', 'machines.delete']);
    $machine = listedMachine('Extruder');
    $media = Media::factory()->create();
    MediaUsage::sync($machine, 'photo_id', [$media->id]);

    machineList()
        ->assertSeeHtml('data-test="row-action-delete-'.$machine->id.'"')
        ->call('confirmRowAction', 'delete', $machine->id)
        ->assertSet('showDeleteModal', true)
        ->assertSee('“Extruder” will be deleted for good.', false)
        ->call('deleteRecord', $machine->id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) === 'success'
            && $params['slots']['text'] === __('hata::resources.messages.deleted', ['title' => 'Extruder']))
        ->assertSet('showDeleteModal', false);

    $this->assertModelMissing($machine);
    expect(MediaUsage::query()->where('usable_id', $machine->id)->exists())->toBeFalse();
});

it('offers no delete and no bulk bar to a user who may only view, and refuses a forged one', function () {
    actingAsResourceUser(['machines.view']);
    $machine = listedMachine('Extruder');

    machineList()
        ->assertDontSeeHtml('data-test="row-action-delete-')
        ->assertDontSeeHtml('data-test="bulk-bar"')
        ->assertDontSeeHtml('data-test="select-all"')
        ->call('deleteRecord', $machine->id)
        ->assertForbidden();

    machineList()->call('runRowAction', 'delete', $machine->id)->assertForbidden();
    // the browser reaches a bulk delete only through runBulkAction: the method itself is not callable
    expect(fn () => machineList()->set('selected', [(string) $machine->id])->call('deleteSelected'))->toThrow(MethodNotFoundException::class);

    $this->assertModelExists($machine);
});

it('refuses deleteRecord once a site removed the delete row action', function () {
    actingAsResourceUser(['machines.view', 'machines.delete']);
    $machine = listedMachine('Extruder');

    Hata::rowActions('resources.machines')->remove('delete');

    machineList()
        ->assertDontSeeHtml('data-test="row-action-delete-')
        ->call('deleteRecord', $machine->id)
        ->assertNotFound();

    $this->assertModelExists($machine);
});

it('refuses deleteRecord when a site gave the delete row action a stricter permission', function () {
    actingAsResourceUser(['machines.view', 'machines.delete']);
    $machine = listedMachine('Extruder');

    Hata::rowActions('resources.machines')->modify('delete', fn (RowAction $action): RowAction => $action->with(permission: fn (): bool => false));

    machineList()
        ->assertDontSeeHtml('data-test="row-action-delete-'.$machine->id.'"')
        ->call('deleteRecord', $machine->id)
        ->assertForbidden();

    $this->assertModelExists($machine);
});

it('deletes the selected records and nothing else', function () {
    actingAsResourceUser(['machines.view', 'machines.delete']);
    $first = listedMachine('First');
    $second = listedMachine('Second');
    $kept = listedMachine('Kept');

    machineList()
        ->assertSeeHtml('data-test="bulk-bar"')
        ->set('selected', [(string) $first->id, (string) $second->id])
        ->call('confirmBulkAction', 'delete')
        ->assertSet('showBulkActionModal', true)
        ->call('runPendingBulkAction')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === trans_choice('hata::resources.messages.deleted_many', 2))
        ->assertSet('selected', []);

    $this->assertModelMissing($first);
    $this->assertModelMissing($second);
    $this->assertModelExists($kept);
});

it('keeps a maker its machines still refer to, and says it is in use', function () {
    actingAsResourceUser(['makers.view', 'makers.delete']);
    $maker = listedMaker('Siemens');
    listedMachine('Extruder', ['maker_id' => $maker->id]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'makers'])
        ->call('deleteRecord', $maker->id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger'
            && $params['slots']['text'] === __('hata::resources.messages.in_use', ['title' => 'Siemens']));

    $this->assertModelExists($maker);
});

it('deletes the free records of a bulk delete and keeps the one in use, counting both', function () {
    actingAsResourceUser(['makers.view', 'makers.delete']);
    $used = listedMaker('Siemens');
    $free = listedMaker('Bosch');
    $other = listedMaker('Makita');
    listedMachine('Extruder', ['maker_id' => $used->id]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'makers'])
        ->set('selected', [(string) $used->id, (string) $free->id, (string) $other->id])
        ->call('confirmBulkAction', 'delete')
        ->call('runPendingBulkAction')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) !== 'danger'
            && $params['slots']['text'] === trans_choice('hata::resources.messages.deleted_many', 2).' '.trans_choice('hata::resources.messages.refused_many', 1));

    $this->assertModelExists($used);
    $this->assertModelMissing($free);
    $this->assertModelMissing($other);
});

it('says nothing was deleted when every selected record is in use', function () {
    actingAsResourceUser(['makers.view', 'makers.delete']);
    $first = listedMaker('Siemens');
    $second = listedMaker('Bosch');
    listedMachine('Extruder', ['maker_id' => $first->id]);
    listedMachine('Press', ['maker_id' => $second->id]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'makers'])
        ->set('selected', [(string) $first->id, (string) $second->id])
        ->call('confirmBulkAction', 'delete')
        ->call('runPendingBulkAction')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger'
            && $params['slots']['text'] === trans_choice('hata::resources.messages.refused_many', 2));

    $this->assertModelExists($first);
    $this->assertModelExists($second);
});

it('lists the resources under Data in the sidebar for a permitted user only', function () {
    actingAsResourceUser(['machines.view']);

    $this->get(route('admin.dashboard'))
        ->assertSeeInOrder([__('hata::resources.menu.group'), 'Machines'])
        ->assertSee(route('admin.resources.index', ['resource' => 'machines'], false))
        ->assertDontSee(route('admin.resources.index', ['resource' => 'makers'], false));

    actingAsResourceUser([]);

    $this->get(route('admin.dashboard'))
        ->assertDontSee(route('admin.resources.index', ['resource' => 'machines'], false))
        ->assertDontSee('data-menu-group="data"', false);
});

it('shows a site\'s row action registered for one resource in the row menu', function () {
    actingAsResourceUser(['machines.view']);
    $machine = listedMachine('Extruder');

    Hata::rowActions('resources.machines')->add(RowAction::link('datasheet', 'Datasheet', 'document', fn ($record): string => '/datasheets/'.$record->id));

    machineList()
        ->assertSeeHtml('data-test="row-action-datasheet-'.$machine->id.'"')
        ->assertSee('/datasheets/'.$machine->id);

    Livewire::test('hata::admin.resources.index', ['resource' => 'makers'])
        ->assertDontSeeHtml('data-test="row-action-datasheet-');
});

it('refuses the browser the list\'s own helpers and records, as Livewire refuses a missing one', function (string $method) {
    actingAsResourceUser(['machines.view', 'machines.delete']);
    listedMachine('Lathe');

    expect(fn () => machineList()->call($method))
        ->toThrow(MethodNotFoundException::class);
})->with([
    'records', 'resource', 'abilities', 'counts', 'tabs', 'listColumns', 'listFilters', 'listRowActions', 'listBulkActions',
    'pendingRowAction', 'deletingRecord', 'trashCount', 'deleteSelected', 'drawHeaderWidgets', 'getPage', 'createMembers',
    'bootInteractsWithPanel', 'updatedFilters',
]);

it('refuses the browser the form\'s own helpers, and still saves', function (string $method) {
    actingAsResourceUser(['machines.view', 'machines.edit']);
    $machine = listedMachine('Lathe');
    $form = fn () => Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id]);

    expect(fn () => $form()->call($method))
        ->toThrow(MethodNotFoundException::class);

    $form()->set('data.name', 'Press')->call('save')->assertHasNoErrors();
    expect($machine->fresh()->name)->toBe('Press');
})->with([
    'resource', 'record', 'relatedOptions', 'authorOptions', 'formGroups', 'formCards', 'editorImages',
    'readOnly', 'linkResources', 'translationSlots', 'addressCard', 'menuDepthLimit', 'canDelete',
    'relationTabs', 'openRelation', 'openRelationTab', 'relationManagerClass', 'hasRelationManagers', 'combinesRelationTabs',
]);
