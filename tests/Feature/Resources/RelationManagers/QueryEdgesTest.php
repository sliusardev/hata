<?php

use App\Models\User;
use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\MachineSpec;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\RelationManagers\TagsRelationManager;
use Tests\Fixtures\Resources\Tag;

beforeEach(function () {
    seedRolesAndPermissions();
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

/**
 * Registers an open machines resource of its own key with the given managers.
 *
 * @param  list<class-string<RelationManager>>  $relations
 */
function edgeMachines(array $relations): void
{
    app(Resources::class)->register(new class($relations) extends MachineResource
    {
        /**
         * @param  list<class-string<RelationManager>>  $relations
         */
        public function __construct(private array $relations) {}

        public function key(): string
        {
            return 'edge-machines';
        }

        public function getRelations(): array
        {
            return $this->relations;
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    });
}

function edgeMachine(string $name): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name])->save();

    return $machine;
}

function edgeTag(string $name, Machine $machine): Tag
{
    $tag = new Tag;
    $tag->forceFill(['name' => $name])->save();
    $machine->tags()->attach($tag);

    return $tag;
}

it('draws a belongsToMany manager: the attached records only, sorted by a column', function () {
    edgeMachines([TagsRelationManager::class]);
    $lathe = edgeMachine('Lathe');
    edgeTag('Heavy', $lathe);
    edgeTag('Bench', $lathe);
    edgeTag('Foreign', edgeMachine('Press'));

    Livewire::test(TagsRelationManager::class, ['ownerResource' => 'edge-machines', 'ownerKey' => $lathe->id])
        ->assertSee('Heavy')
        ->assertSee('Bench')
        ->assertDontSee('Foreign')
        ->call('sortBy', 'name')
        ->assertSeeInOrder(['Bench', 'Heavy']);
});

it('draws a manager without a related resource with its own columns and filter', function () {
    edgeMachines([EdgeSpecsRelationManager::class]);
    $lathe = edgeMachine('Lathe');

    foreach (['Weight' => '10 kg', 'Height' => '2 m'] as $name => $value) {
        $spec = new MachineSpec;
        $spec->forceFill(['machine_id' => $lathe->id, 'name' => $name, 'value' => $value])->save();
    }

    $manager = Livewire::test(EdgeSpecsRelationManager::class, ['ownerResource' => 'edge-machines', 'ownerKey' => $lathe->id])
        ->assertSee('10 kg')
        ->assertSee('2 m');

    expect(array_map(fn (TableColumn $column): string => $column->key, $manager->instance()->listColumns))->toBe(['name', 'value'])
        ->and(array_map(fn (TableFilter $filter): string => $filter->key, $manager->instance()->listFilters))->toBe(['name']);

    $manager->set('filters.name', 'Weight')
        ->assertSee('10 kg')
        ->assertDontSee('2 m');
});

it('counts a self-relation over the related resource\'s qualified constraints as it lists it', function () {
    app(Resources::class)->register(new CountryMakersResource);
    $parent = Maker::query()->forceCreate(['name' => 'Group', 'country' => 'UA']);
    Maker::query()->forceCreate(['name' => 'Home brand', 'country' => 'UA', 'parent_id' => $parent->id]);
    Maker::query()->forceCreate(['name' => 'Foreign brand', 'country' => 'PL', 'parent_id' => $parent->id]);

    Livewire::test(ChildMakersRelationManager::class, ['ownerResource' => 'country-makers', 'ownerKey' => $parent->id])
        ->assertSee('Home brand')
        ->assertDontSee('Foreign brand');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'country-makers', 'record' => $parent->id])
        ->assertSeeHtml('data-test="relation-badge-children">1<');
});

it('refuses a related resource that narrows by a join, naming it, instead of widening', function () {
    app(Resources::class)->register(new class extends MachineResource
    {
        public function key(): string
        {
            return 'joined-machines';
        }

        public function getEloquentQuery(): Builder
        {
            return parent::getEloquentQuery()->join('fixture_makers', 'fixture_makers.id', '=', 'fixture_machines.maker_id')->select('fixture_machines.*');
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    });
    app(Resources::class)->register(new JoinedOwnersResource);
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);

    expect(fn () => Livewire::test(JoinedMachinesRelationManager::class, ['ownerResource' => 'joined-owners', 'ownerKey' => $maker->id]))
        ->toThrow('the related resource [joined-machines]: its getEloquentQuery() narrows by a join');
});

class EdgeSpecsRelationManager extends RelationManager
{
    protected static string $relationship = 'specs';

    public function table(): array
    {
        return [TextColumn::make('name')->sortable(), TextColumn::make('value')];
    }

    public function filters(): array
    {
        return [SelectFilter::make('name')->options(['Weight' => 'Weight', 'Height' => 'Height'])];
    }
}

class CountryMakersResource extends MakerResource
{
    public function key(): string
    {
        return 'country-makers';
    }

    public function getPages(): array
    {
        return [];
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('fixture_makers.country', 'UA');
    }

    public function getRelations(): array
    {
        return [ChildMakersRelationManager::class];
    }

    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        return true;
    }
}

class ChildMakersRelationManager extends RelationManager
{
    protected static string $relationship = 'children';

    protected static ?string $relatedResource = CountryMakersResource::class;
}

class JoinedOwnersResource extends MakerResource
{
    public function key(): string
    {
        return 'joined-owners';
    }

    public function getRelations(): array
    {
        return [JoinedMachinesRelationManager::class];
    }

    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        return true;
    }
}

class JoinedMachinesRelationManager extends RelationManager
{
    protected static string $relationship = 'machines';

    public function relatedResource(): ?Hata\Resources\Resource
    {
        return app(Resources::class)->get('joined-machines');
    }
}
