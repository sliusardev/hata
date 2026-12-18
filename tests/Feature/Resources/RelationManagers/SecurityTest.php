<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Content\TeasersBlockType;
use Tests\Fixtures\Resources\AuthorResource;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\PromoBlocksResource;
use Tests\Fixtures\Resources\RelationManagers\AuthorPromosRelationManager;
use Tests\Fixtures\Resources\RelationManagers\MachinesRelationManager;
use Tests\Fixtures\Resources\RelationManagers\SpecsRelationManager;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * @param  list<string>  $permissions
 */
function securityUser(array $permissions = ['makers.view', 'machines.view']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

function securityMaker(string $name = 'Bosch'): Maker
{
    $maker = new Maker;
    $maker->forceFill(['name' => $name])->save();

    return $maker;
}

function securityMachine(string $name, Maker $maker): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, 'maker_id' => $maker->id])->save();

    return $machine;
}

function securityManager(int|string $ownerKey, string $resource = 'makers', string $manager = MachinesRelationManager::class): Testable
{
    return Livewire::test($manager, ['ownerResource' => $resource, 'ownerKey' => $ownerKey]);
}

it('answers 404 for a parent that is not there or outside its resource\'s query', function () {
    securityUser();
    $hidden = securityMaker('Hidden');
    securityMachine('Drill', $hidden);

    securityManager(999_999)->assertNotFound();
    securityManager('not-a-key')->assertNotFound();

    app(Resources::class)->register(new class extends MakerResource
    {
        public function key(): string
        {
            return 'narrow-makers';
        }

        public function getEloquentQuery(): Builder
        {
            return parent::getEloquentQuery()->where('name', '!=', 'Hidden');
        }

        public function getRelations(): array
        {
            return [MachinesRelationManager::class];
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return Gate::forUser($user)->allows('makers.'.$action);
        }
    });

    securityManager($hidden->id, 'narrow-makers')->assertNotFound();
    securityManager(securityMaker('Makita')->id, 'narrow-makers')->assertOk();
});

it('answers 404 for a manager the parent\'s resource does not list, or a resource that is not there', function () {
    securityUser(['makers.view', 'machines.view']);
    $bosch = securityMaker();

    securityManager($bosch->id, 'makers', SpecsRelationManager::class)->assertNotFound();
    securityManager($bosch->id, 'gadgets')->assertNotFound();
});

it('answers 403 to a user without the tab\'s permissions, and hides the tab from them', function (array $permissions, bool $sees) {
    securityUser($permissions);
    $bosch = securityMaker();

    $manager = securityManager($bosch->id);
    $sees ? $manager->assertOk() : $manager->assertForbidden();

    // the edit page itself needs makers.view
    if (in_array('makers.view', $permissions, true)) {
        $form = Livewire::test('hata::admin.resources.edit', ['resource' => 'makers', 'record' => $bosch->id]);
        $sees ? $form->assertSeeHtml('data-test="relation-managers"') : $form->assertDontSeeHtml('data-test="relation-managers"');
    }
})->with([
    'parent view and related view' => [['makers.view', 'machines.view'], true],
    'parent edit and related view' => [['makers.edit', 'machines.view'], true],
    'parent view, no related view' => [['makers.view', 'machines.create', 'machines.edit'], false],
    'related view, nothing on the parent' => [['machines.view'], false],
]);

it('checks the parent and the permission again on every request', function () {
    $user = securityUser();
    $bosch = securityMaker();
    $drill = securityMachine('Drill', $bosch);

    $manager = securityManager($bosch->id)->assertOk();

    $user->revokePermissionTo(Permission::findByName('machines.view'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user->unsetRelation('permissions');

    $manager->call('sortBy', 'name')->assertForbidden();

    $user->givePermissionTo('machines.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user->unsetRelation('permissions');
    $manager = securityManager($bosch->id)->assertOk();
    $drill->delete();
    $bosch->delete();

    $manager->call('sortBy', 'name')->assertNotFound();
});

it('neither lists, counts nor acts on related records outside the related resource\'s query', function () {
    securityUser();
    app(Resources::class)->register(new class extends MachineResource
    {
        public function key(): string
        {
            return 'narrow-machines';
        }

        public function getEloquentQuery(): Builder
        {
            return parent::getEloquentQuery()->where('name', '!=', 'Saw');
        }

        public function recordActions(): array
        {
            return [Action::make('ping')->action(fn (Machine $machine) => 'Pinged '.$machine->name)];
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    });
    $manager = get_class(new class extends RelationManager
    {
        protected static string $relationship = 'machines';

        public function relatedResource(): ?Hata\Resources\Resource
        {
            return app(Resources::class)->get('narrow-machines');
        }
    });
    app(Resources::class)->register(new class($manager) extends MakerResource
    {
        public function __construct(private string $manager) {}

        public function key(): string
        {
            return 'narrow-owners';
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
    $bosch = securityMaker();
    securityMachine('Drill', $bosch);
    $saw = securityMachine('Saw', $bosch);

    // listed
    securityManager($bosch->id, 'narrow-owners', $manager)
        ->assertSee('Drill')
        ->assertDontSee('Saw')
        // found: an action on a record outside the query runs nothing
        ->callAction('ping', record: $saw->id)
        ->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));

    // counted
    Livewire::test('hata::admin.resources.edit', ['resource' => 'narrow-owners', 'record' => $bosch->id])
        ->assertSeeHtml('data-test="relation-badge-machines">1<');
});

it('refuses the browser the manager\'s own helpers, as Livewire refuses a missing one', function (string $method) {
    securityUser();
    $bosch = securityMaker();

    expect(fn () => securityManager($bosch->id)->call($method))
        ->toThrow(MethodNotFoundException::class);
})->with([
    'ownerRecord', 'owner', 'relatedResource', 'getRelationshipQuery', 'target', 'table', 'filters', 'form', 'pivotForm',
    'actions', 'getTabs', 'getDefaultActiveTab', 'modifyQueryUsing', 'isReadOnly', 'canViewForRecord', 'getBadge',
    'getTitle', 'getIcon', 'relationKind', 'listColumns', 'listFilters', 'actionsIn', 'visibleActionsIn', 'listRecordActions', 'listHasActions', 'listActionContext', 'mountedActionModals', 'claimActionModals', 'findActionRecord', 'mountedActionStack', 'headerActions', 'compiledActions',
    'getTableRecords', 'tabs', 'tabCounts', 'placeholder', 'render', 'getPage', 'bootInteractsWithPanel', 'defaultSort',
    'perPage', 'emptyStateHeading',
]);

it('still lets the browser sort, search, filter, page and switch tabs', function () {
    securityUser();
    $bosch = securityMaker();
    securityMachine('Drill', $bosch);

    securityManager($bosch->id)
        ->call('sortBy', 'name')->assertOk()
        ->set('search', 'Dr')->assertOk()
        ->call('clearFilters')->assertOk()
        ->call('gotoPage', 1)->assertOk()
        ->call('nextPage')->assertOk()
        ->call('previousPage')->assertOk()
        ->set('activeTab', 'all')->assertOk()
        ->call('$refresh')->assertOk();
});

it('refuses the browser a change of the parent\'s key or resource', function (string $property, mixed $value) {
    securityUser();
    $bosch = securityMaker();

    expect(fn () => securityManager($bosch->id)->set($property, $value))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    'ownerKey' => ['ownerKey', 999],
    'ownerResource' => ['ownerResource', 'machines'],
]);

it('lists and counts only the members of a group the user may view', function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    app(ContentTypes::class)->register(new TeasersBlockType);
    app(Resources::class)->register(new PromoBlocksResource);
    app(Resources::class)->register(new AuthorResource);
    $author = User::factory()->withPermissions(['admin.access', 'banners.view'])->create();
    $this->actingAs($author);
    Entry::factory()->create(['type' => 'banners', 'title' => 'Big sale', 'author_id' => $author->id]);
    Entry::factory()->create(['type' => 'teasers', 'title' => 'New in', 'author_id' => $author->id]);

    Livewire::test(AuthorPromosRelationManager::class, ['ownerResource' => 'authors', 'ownerKey' => $author->id])
        ->assertSee('Big sale')
        ->assertDontSee('New in');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'authors', 'record' => $author->id])
        ->assertSeeHtml('data-test="relation-badge-promos">1<');
});

it('shows a manager without a related resource to a user with the parent\'s permission alone', function () {
    securityUser(['machines.view']);
    app(Resources::class)->register(new class extends MachineResource
    {
        public function key(): string
        {
            return 'spec-machines';
        }

        public function getRelations(): array
        {
            return [SpecsRelationManager::class];
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return Gate::forUser($user)->allows('machines.'.$action);
        }
    });
    $lathe = new Machine;
    $lathe->forceFill(['name' => 'Lathe'])->save();

    Livewire::test('hata::admin.resources.edit', ['resource' => 'spec-machines', 'record' => $lathe->id])
        ->assertSeeHtml('data-test="relation-managers"');
    Livewire::test(SpecsRelationManager::class, ['ownerResource' => 'spec-machines', 'ownerKey' => $lathe->id])->assertOk();
});
