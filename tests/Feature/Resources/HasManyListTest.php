<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\MachineSpec;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * @param  list<string>  $permissions
 */
function actingAsListUser(array $permissions): User
{
    $user = User::factory()->withPermissions(['admin.access', 'makers.view', 'makers.edit', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

function listMaker(string $name): Maker
{
    $maker = new Maker;
    $maker->forceFill(['name' => $name])->save();

    return $maker;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function listMachine(string $name, ?Maker $maker, array $attributes = []): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, 'maker_id' => $maker?->id, ...$attributes])->save();

    return $machine;
}

function makerEditForm(Maker $maker): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'makers', 'record' => $maker->id]);
}

/**
 * The queries of rendering the maker's edit page: all of them, and those reading the machines.
 *
 * @return array{list<string>, list<string>}
 */
function makerEditQueries(Maker $maker): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    makerEditForm($maker)->html();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return [$queries, array_values(array_filter($queries, fn (string $query): bool => str_contains($query, 'fixture_machines')))];
}

it('lists the maker\'s machines on its edit page, with the machines\' first three columns, each linked to its form', function () {
    actingAsListUser(['machines.view']);
    $bosch = listMaker('Bosch');
    $makita = listMaker('Makita');
    $drill = listMachine('Drill', $bosch, ['featured' => true]);
    listMachine('Saw', $makita);

    makerEditForm($bosch)
        ->assertSeeHtml('data-test="related-machines"')
        ->assertSee('Machines')
        ->assertSeeHtml('data-test="related-machines-row-'.$drill->id.'"')
        ->assertSeeHtml('href="'.route('admin.resources.edit', ['resource' => 'machines', 'record' => $drill->id]).'"')
        ->assertSee('Drill')
        ->assertSee('Maker')
        ->assertSee('Featured')
        ->assertDontSee('Updated')
        ->assertDontSee('Saw');
});

it('says when the maker has no machines yet', function () {
    actingAsListUser(['machines.view']);

    makerEditForm(listMaker('Bosch'))
        ->assertSeeHtml('data-test="related-machines-empty"')
        ->assertSee(__('hata::resources.related.empty'));
});

it('lists only the machines the machines resource reaches', function () {
    actingAsListUser(['machines.view']);
    $bosch = listMaker('Bosch');
    $drill = listMachine('Drill', $bosch);
    $saw = listMachine('Saw', $bosch);

    // A registry of its own: the makers listing their machines, and the machines' resource narrowed by its query.
    $resources = new Resources(new PermissionRegistry);
    $resources->register(new class extends MakerResource
    {
        public function key(): string
        {
            return 'scoped-makers';
        }

        public function table(): array
        {
            return [];
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    });
    $resources->register(new class extends MachineResource
    {
        public function key(): string
        {
            return 'scoped-machines';
        }

        public function getEloquentQuery(): Builder
        {
            return parent::getEloquentQuery()->where('name', '!=', 'Saw');
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    });
    app()->instance(Resources::class, $resources);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'scoped-makers', 'record' => $bosch->id])
        ->assertSeeHtml('data-test="related-machines-row-'.$drill->id.'"')
        ->assertDontSeeHtml('data-test="related-machines-row-'.$saw->id.'"');
});

it('shows no card to a user who may not view the machines', function () {
    actingAsListUser(['machines.create']);
    $bosch = listMaker('Bosch');
    listMachine('Drill', $bosch);

    makerEditForm($bosch)
        ->assertDontSeeHtml('data-test="related-machines"')
        ->assertDontSee('Drill');
});

it('offers Add only with machines.create, its link carrying the maker', function () {
    $bosch = listMaker('Bosch');
    $add = route('admin.resources.create', ['resource' => 'machines', 'maker_id' => $bosch->id]);

    actingAsListUser(['machines.view']);
    makerEditForm($bosch)
        ->assertSeeHtml('data-test="related-machines"')
        ->assertDontSeeHtml('data-test="related-machines-add"');

    actingAsListUser(['machines.view', 'machines.create']);
    makerEditForm($bosch)
        ->assertSeeHtml('data-test="related-machines-add"')
        ->assertSeeHtml('href="'.e($add).'"');

    Livewire::withQueryParams(['maker_id' => (string) $bosch->id])
        ->test('hata::admin.resources.create', ['resource' => 'machines'])
        ->assertSet('data.maker_id', (string) $bosch->id);
});

it('pages the machines ten at a time without touching the form\'s unsaved input', function () {
    actingAsListUser(['machines.view']);
    $bosch = listMaker('Bosch');
    $machines = array_map(fn (int $i): Machine => listMachine("Machine {$i}", $bosch), range(1, 11));

    makerEditForm($bosch)
        ->assertSeeHtml('data-test="related-machines-row-'.$machines[10]->id.'"')
        ->assertSeeHtml('data-test="related-machines-row-'.$machines[1]->id.'"')
        ->assertDontSeeHtml('data-test="related-machines-row-'.$machines[0]->id.'"')
        ->set('data.name', 'Bosch Power Tools')
        ->call('gotoPage', 2, 'machines_page')
        ->assertSet('data.name', 'Bosch Power Tools')
        ->assertSet('paginators.machines_page', 2)
        ->assertSeeHtml('data-test="related-machines-row-'.$machines[0]->id.'"')
        ->assertDontSeeHtml('data-test="related-machines-row-'.$machines[10]->id.'"');

    expect($bosch->fresh()?->name)->toBe('Bosch');
});

it('shows no card on the create page', function () {
    actingAsListUser(['makers.create', 'machines.view', 'machines.create']);

    Livewire::test('hata::admin.resources.create', ['resource' => 'makers'])
        ->assertOk()
        ->assertDontSeeHtml('data-test="related-machines"');
});

it('keeps the listed relation out of the form, its rules and SaveRecord', function () {
    $user = actingAsListUser(['machines.view', 'machines.edit']);
    $bosch = listMaker('Bosch');
    $drill = listMachine('Drill', $bosch);
    $form = ResourceForm::for(app(Resources::class)->get('makers'));

    expect($form->inlineChildren())->toBe([])
        ->and(array_map(fn (HasManyRepeater $field): string => $field->relation, $form->relatedLists()))->toBe(['machines'])
        ->and(array_filter($form->fields(), fn ($field): bool => $field instanceof HasManyRepeater))->toBe([])
        ->and(array_keys($form->rules($bosch)))->each->not->toStartWith('children')
        ->and($form->fillChildren($bosch))->toBe([]);

    app(SaveRecord::class)->handle($user, app(Resources::class)->get('makers'), $bosch, ['name' => 'Bosch'], null, [
        'machines' => [['id' => $drill->id, 'name' => 'Renamed'], ['id' => null, 'name' => 'New']],
    ]);

    expect(Machine::query()->pluck('name', 'id')->all())->toBe([$drill->id => 'Drill']);
});

it('reads the card in the same queries whatever the number of machines: the page and the count', function () {
    actingAsListUser(['machines.view', 'machines.create']);
    $bosch = listMaker('Bosch');
    listMachine('Machine 0', $bosch);
    // The first render also loads the user's permissions once.
    makerEditForm($bosch)->html();

    [$one, $oneMachines] = makerEditQueries($bosch);

    foreach (range(1, 14) as $i) {
        listMachine("Machine {$i}", $bosch);
    }

    [$many, $manyMachines] = makerEditQueries($bosch);

    expect($oneMachines)->toHaveCount(2)
        ->and($manyMachines)->toHaveCount(2)
        ->and(count($many))->toBe(count($one))
        ->and($manyMachines[0])->toContain('count(*)')
        ->and($manyMachines[1])->toContain('limit 10');
});

it('refuses a listed relation whose model has no resource, whatever the order of registration', function () {
    $specsListed = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'listed-machines';
        }

        public function form(): array
        {
            return [TextInput::make('name'), Repeater::make('specs')->relationship()->asList()];
        }

        public function table(): array
        {
            return [];
        }
    };

    DB::enableQueryLog();
    app(Resources::class)->register($specsListed);

    expect(DB::getQueryLog())->toBe([])
        ->and(fn () => app(Resources::class)->find('listed-machines'))
        ->toThrow(ResourceRegistrationException::class, 'The related list [specs] of the resource [listed-machines] needs a resource of its model ['.MachineSpec::class.']');
});

it('accepts a listed relation whose resource registers after it', function () {
    $resources = new Resources(new PermissionRegistry);
    $makers = new class extends Resource
    {
        public static string $model = Maker::class;

        public function key(): string
        {
            return 'listing-makers';
        }

        public function form(): array
        {
            return [Repeater::make('machines')->relationship()->asList()];
        }

        public function table(): array
        {
            return [];
        }
    };
    $machines = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'listed-machines-2';
        }

        public function form(): array
        {
            return [];
        }

        public function table(): array
        {
            return [];
        }
    };

    $resources->register($makers);
    $resources->register($machines);

    expect($resources->find('listing-makers'))->toBe($makers);
});

it('refuses a listed relation the model does not have', function () {
    $missing = new class extends Resource
    {
        public static string $model = Maker::class;

        public function key(): string
        {
            return 'odd-makers';
        }

        public function form(): array
        {
            return [Repeater::make('gadgets')->relationship()->asList()];
        }

        public function table(): array
        {
            return [];
        }
    };

    app(Resources::class)->register($missing);

    expect(fn () => app(Resources::class)->find('odd-makers'))
        ->toThrow(ResourceRegistrationException::class, 'The related list [gadgets] of the resource [odd-makers]');
});
