<?php

use App\Models\User;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Resources\RelationManagers\RelationContext;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Content\ContentTypes;
use Hata\Tables\Actions\Action;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Tab;
use Hata\Testing\AssertsListQueries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Content\TeasersBlockType;
use Tests\Fixtures\Resources\AuthorResource;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\PromoBlocksResource;
use Tests\Fixtures\Resources\RelationManagers\AuthorPagesRelationManager;
use Tests\Fixtures\Resources\RelationManagers\AuthorPromosRelationManager;
use Tests\Fixtures\Resources\RelationManagers\MachinesRelationManager;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * @param  list<string>  $permissions
 */
function tableManagerUser(array $permissions = ['machines.view']): User
{
    $user = User::factory()->withPermissions(['admin.access', 'makers.view', 'makers.edit', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

function tableMaker(string $name = 'Bosch'): Maker
{
    $maker = new Maker;
    $maker->forceFill(['name' => $name])->save();

    return $maker;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function tableMachine(string $name, ?Maker $maker, array $attributes = []): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, 'maker_id' => $maker?->id, 'search_index' => mb_strtolower($name), ...$attributes])->save();

    return $machine;
}

/**
 * @param  class-string<RelationManager>  $manager
 */
function tableManager(Maker|Model $owner, string $manager = MachinesRelationManager::class, string $resource = 'makers'): Testable
{
    return Livewire::test($manager, ['ownerResource' => $resource, 'ownerKey' => $owner->getKey()]);
}

/**
 * Registers a makers resource of its own key with the manager.
 *
 * @param  class-string<RelationManager>  $manager
 */
function tableMakers(string $manager, string $key = 'table-makers'): string
{
    app(Resources::class)->register(new class($manager, $key) extends MakerResource
    {
        public function __construct(private string $manager, private string $ownKey) {}

        public function key(): string
        {
            return $this->ownKey;
        }

        public function getPages(): array
        {
            return [];
        }

        public function getRelations(): array
        {
            return [$this->manager];
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    });

    return $manager;
}

it('draws the related resource\'s columns and filters over the relation\'s records, each linked to its edit page, without those pointing back to the parent', function () {
    tableManagerUser();
    $bosch = tableMaker();
    $drill = tableMachine('Drill', $bosch, ['featured' => true]);
    tableMachine('Saw', tableMaker('Makita'));

    $manager = tableManager($bosch)
        ->assertSeeHtml('data-test="relation-manager"')
        ->assertSee('Drill')
        ->assertDontSee('Saw')
        ->assertSeeHtml('href="'.route('admin.resources.edit', ['resource' => 'machines', 'record' => $drill->id]).'?return=');

    $instance = $manager->instance();

    expect(array_map(fn (TableColumn $column): string => $column->key, $instance->listColumns))->toBe(['name', 'featured', 'updated_at'])
        ->and(array_map(fn (TableFilter $filter): string => $filter->key, $instance->listFilters))->toBe(['featured'])
        ->and($instance->target())->toBe('relations.makers.machines');
});

it('keeps the column and the filter of the inverse relation when the manager asks for them', function () {
    tableManagerUser();
    $class = tableMakers(get_class(new class extends RelationManager
    {
        protected static string $relationship = 'machines';

        protected static bool $hidesInverseRelation = false;
    }));
    $bosch = tableMaker();
    tableMachine('Drill', $bosch);

    $instance = tableManager($bosch, $class, 'table-makers')->assertSee('Drill')->instance();

    expect(array_map(fn (TableColumn $column): string => $column->key, $instance->listColumns))->toBe(['name', 'maker.name', 'featured', 'updated_at'])
        ->and(array_map(fn (TableFilter $filter): string => $filter->key, $instance->listFilters))->toBe(['maker', 'featured']);
});

it('takes a module\'s entries on the related resource and on relations.*, never Hata\'s generic list entries', function () {
    tableManagerUser();
    $bosch = tableMaker();
    tableMachine('Drill', $bosch);

    Hata::columns('resources.machines')->add(new TableColumn('power-note', 'Power note', fn (): string => 'kW'));
    Hata::columns('resources.*')->add(new TableColumn('everywhere', 'Everywhere', fn (): string => '*'));
    Hata::rowActions('relations.*')->add(new RowAction('audit', 'Audit', 'eye', url: fn (Model $record): string => '/audit/'.$record->getKey()));

    $instance = tableManager($bosch)->assertSee('kW')->instance();
    $columns = array_map(fn (TableColumn $column): string => $column->key, $instance->listColumns);

    expect($columns)->toContain('name', 'power-note')->not->toContain('status', 'removal', 'everywhere')
        ->and(array_map(fn (RowAction $action): string => $action->key, $instance->listRowActions))->toBe(['edit', 'delete', 'audit']);
});

it('takes the related resource\'s record actions, and runs one on a record of the relation', function () {
    tableManagerUser();
    app(Resources::class)->register(new class extends MachineResource
    {
        public function key(): string
        {
            return 'acting-machines';
        }

        public function recordActions(): array
        {
            return [Action::make('ping')->label('Ping')->action(fn (Machine $machine) => 'Pinged '.$machine->name)];
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    });
    $class = tableMakers(get_class(new class extends RelationManager
    {
        protected static string $relationship = 'machines';

        public function relatedResource(): ?\Hata\Resources\Resource
        {
            return app(Resources::class)->get('acting-machines');
        }
    }));
    $bosch = tableMaker();
    $drill = tableMachine('Drill', $bosch);

    $manager = tableManager($bosch, $class, 'table-makers');
    $actions = array_map(fn (RowAction $action): string => $action->key, $manager->instance()->listRowActions);

    expect($actions)->toBe(['edit', 'delete', 'ping']);

    $manager->call('runRowAction', 'ping', $drill->id)->assertDispatched('toast-show');
});

it('tells a column it is drawn in a manager: the related resource, the parent and the relationship', function () {
    tableManagerUser();
    $bosch = tableMaker();
    tableMachine('Drill', $bosch);
    $seen = null;

    Hata::columns('relations.makers.machines')->add(new TableColumn('where', 'Where', function (Model $record, ListContext $context) use (&$seen): string {
        $seen = $context;

        return 'here';
    }));

    tableManager($bosch)->assertSee('here');

    expect($seen)->toBeInstanceOf(ListContext::class)
        ->and($seen->target)->toBe('relations.makers.machines')
        ->and($seen->resource?->key())->toBe('machines')
        ->and($seen->relation)->toBeInstanceOf(RelationContext::class)
        ->and($seen->relation?->relationship)->toBe('machines')
        ->and($seen->relation?->ownerResource->key())->toBe('makers')
        ->and($seen->relation?->owner->getKey())->toBe($bosch->id);
});

it('replaces the related resource\'s columns with its own table()', function () {
    tableManagerUser();
    $class = tableMakers(get_class(new class extends RelationManager
    {
        protected static string $relationship = 'machines';

        public function table(): array
        {
            return [TextColumn::make('name'), TextColumn::make('model')];
        }
    }));
    $bosch = tableMaker();
    tableMachine('Drill', $bosch, ['model' => 'GSB 18']);

    $manager = tableManager($bosch, $class, 'table-makers')->assertSee('GSB 18');

    expect(array_map(fn (TableColumn $column): string => $column->key, $manager->instance()->listColumns))->toBe(['name', 'model']);
});

it('searches, sorts and pages in its own state, out of the page\'s address', function () {
    tableManagerUser();
    $bosch = tableMaker();
    $machines = array_map(fn (int $i): Machine => tableMachine(sprintf('Machine %02d', $i), $bosch), range(1, 12));

    $manager = tableManager($bosch)
        ->assertSee('Machine 12')
        ->assertDontSee('Machine 02');

    expect($manager->effects['url'] ?? [])->toBe([]);

    $manager->call('sortBy', 'name')
        ->assertSet('tableSortColumn', 'name')
        ->assertSee('Machine 01')
        ->assertDontSee('Machine 12')
        ->call('nextPage')
        ->assertSee('Machine 12')
        ->set('search', 'Machine 05')
        ->assertSee('Machine 05')
        ->assertDontSee('Machine 12');

    expect($manager->effects['url'] ?? [])->toBe([]);
});

it('draws its tabs, the open one in its own state', function () {
    tableManagerUser();
    $class = tableMakers(get_class(new class extends RelationManager
    {
        protected static string $relationship = 'machines';

        public function getTabs(): array
        {
            return ['featured' => Tab::make('Featured')->modifyQueryUsing(fn (Builder $query) => $query->where('featured', true))->badge()];
        }
    }));
    $bosch = tableMaker();
    tableMachine('Drill', $bosch, ['featured' => true]);
    tableMachine('Saw', $bosch);

    $manager = tableManager($bosch, $class, 'table-makers')
        ->assertSeeHtml('data-test="tab-all"')
        ->assertSeeHtml('data-test="tab-badge-featured">1<')
        ->assertSee('Saw')
        ->set('activeTab', 'featured')
        ->assertSee('Drill')
        ->assertDontSee('Saw');

    expect($manager->effects['url'] ?? [])->toBe([])
        ->and($manager->instance()->target())->toBe('relations.table-makers.machines');
});

it('lists a content type\'s records only, named in $relatedResource, each linked to the type\'s edit page', function () {
    app(Resources::class)->register(new class extends AuthorResource
    {
        public function getRelations(): array
        {
            return [AuthorPagesRelationManager::class];
        }
    });
    $author = User::factory()->withPermissions(['admin.access', 'pages.view', 'pages.edit'])->create();
    $this->actingAs($author);
    $page = Entry::factory()->create(['type' => 'pages', 'title' => 'About us', 'author_id' => $author->id]);
    Entry::factory()->create(['type' => 'posts', 'title' => 'A post', 'author_id' => $author->id]);

    tableManager($author, AuthorPagesRelationManager::class, 'authors')
        ->assertSee('About us')
        ->assertDontSee('A post')
        ->assertSeeHtml('href="'.app(Resources::class)->get('pages')->getUrl('edit', ['record' => $page->id]).'?return=');
});

it('links each row of a group named in $relatedResource to its own member', function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    app(ContentTypes::class)->register(new TeasersBlockType);
    app(Resources::class)->register(new PromoBlocksResource);
    app(Resources::class)->register(new AuthorResource);
    $author = User::factory()->withPermissions(['admin.access', 'banners.view', 'teasers.view'])->create();
    $this->actingAs($author);
    $banner = Entry::factory()->create(['type' => 'banners', 'title' => 'Big sale', 'author_id' => $author->id]);
    $teaser = Entry::factory()->create(['type' => 'teasers', 'title' => 'New in', 'author_id' => $author->id]);
    Entry::factory()->create(['type' => 'pages', 'title' => 'About us', 'author_id' => $author->id]);

    tableManager($author, AuthorPromosRelationManager::class, 'authors')
        ->assertSee('Big sale')
        ->assertSee('New in')
        ->assertDontSee('About us')
        ->assertSeeHtml('href="'.app(Resources::class)->get('banners')->getUrl('edit', ['record' => $banner->id]).'?return=')
        ->assertSeeHtml('href="'.app(Resources::class)->get('teasers')->getUrl('edit', ['record' => $teaser->id]).'?return=');
});

it('says when the relation holds no record yet', function () {
    tableManagerUser();

    tableManager(tableMaker())
        ->assertSeeHtml('data-test="list-table"')
        ->assertSee(__('hata::resources.relations.empty.title'));
});

it('reads the same queries whatever the number of related records', function () {
    tableManagerUser();
    $bosch = tableMaker();
    $seed = function (int $count) use ($bosch) {
        foreach (range(1, $count) as $i) {
            tableMachine('Machine '.uniqid(), $bosch);
        }
    };

    $this->assertListQueriesStable($seed, fn () => tableManager($bosch)->html());
});
