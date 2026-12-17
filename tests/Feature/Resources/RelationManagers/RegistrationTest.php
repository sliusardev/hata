<?php

use Hata\Contracts\HataUser;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Resources\RelationManagers\RelationGroup;
use Hata\Resources\RelationManagers\RelationKind;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\RelationManagers\RelationManagerRegistry;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\MachineSpec;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\ProductCategoryResource;
use Tests\Fixtures\Resources\RelationManagers\MachinesRelationManager;
use Tests\Fixtures\Resources\RelationManagers\SpecsRelationManager;
use Tests\Fixtures\Resources\RelationManagers\TagsRelationManager;

/**
 * A makers resource of its own key listing the given managers (Hata's pages, open to every user).
 *
 * @param  list<class-string<RelationManager>|RelationGroup>  $relations
 */
function managingResource(array $relations, string $key = 'managing-makers'): Resource
{
    $resource = new class($relations, $key) extends MakerResource
    {
        /**
         * @param  list<class-string<RelationManager>|RelationGroup>  $relations
         */
        public function __construct(private array $relations, private string $ownKey) {}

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
            return $this->relations;
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    };

    return $resource;
}

/**
 * The relationships of a resource's managers, in tab order (a group's members in place).
 *
 * @return list<string>
 */
function managedRelationships(Resource $resource): array
{
    $relationships = [];

    foreach (app(RelationManagerRegistry::class)->for($resource) as $entry) {
        foreach ($entry instanceof RelationGroup ? $entry->managers : [$entry] as $manager) {
            $relationships[] = $manager::getRelationshipName();
        }
    }

    return $relationships;
}

it('lists no manager for a resource that declares none, at no cost', function () {
    $offices = app(Resources::class)->get('offices');

    expect($offices->getRelations())->toBe([])
        ->and(app(RelationManagerRegistry::class)->for($offices))->toBe([])
        ->and($offices->hasCombinedRelationManagerTabsWithContent())->toBeFalse()
        ->and($offices->getContentTabLabel())->toBe($offices->modelLabel());
});

it('checks the managers when the resource is first used, not when it registers', function () {
    $resource = managingResource([MachinesRelationManager::class, get_class(new class extends RelationManager
    {
        protected static string $relationship = 'gadgets';
    })]);

    DB::enableQueryLog();
    app(Resources::class)->register($resource);

    expect(DB::getQueryLog())->toBe([])
        ->and(fn () => app(Resources::class)->find('managing-makers'))
        ->toThrow(ResourceRegistrationException::class, 'The relation manager [gadgets] of the resource [managing-makers]');
});

it('refuses a relation the model does not have, an unsupported type and a relationship twice', function (Closure $relations, string $message) {
    app(Resources::class)->register(managingResource($relations()));

    expect(fn () => app(Resources::class)->find('managing-makers'))
        ->toThrow(ResourceRegistrationException::class, $message);
})->with([
    'unknown' => [fn () => [get_class(new class extends RelationManager
    {
        protected static string $relationship = 'gadgets';
    })], 'The relation manager [gadgets] of the resource [managing-makers] needs the relation [gadgets] on the model ['.Maker::class.']'],
    'belongsTo' => [fn () => [get_class(new class extends RelationManager
    {
        protected static string $relationship = 'parent';
    })], 'The relation manager [parent] of the resource [managing-makers] manages a BelongsTo relation: a manager takes hasMany, morphMany, belongsToMany, morphToMany or hasManyThrough'],
    'twice' => [fn () => [MachinesRelationManager::class, RelationGroup::make('More', [MachinesRelationManager::class])], 'The relation manager [machines] of the resource [managing-makers] is listed twice'],
    'not a manager' => [fn () => [Maker::class], 'The relation manager ['.Maker::class.'] of the resource [managing-makers] is not a '.RelationManager::class],
]);

it('refuses an own form() over a translatable related model, whose records need their resource\'s pages', function () {
    $manager = new class extends RelationManager
    {
        protected static string $relationship = 'products';

        public function form(): array
        {
            return [TextInput::make('name')];
        }
    };

    app(Resources::class)->register(new class($manager::class) extends ProductCategoryResource
    {
        public function __construct(private string $manager) {}

        public function key(): string
        {
            return 'managing-categories';
        }

        public function getRelations(): array
        {
            return [$this->manager];
        }
    });

    expect(fn () => app(Resources::class)->find('managing-categories'))
        ->toThrow(ResourceRegistrationException::class, 'The relation manager [products] of the resource [managing-categories] declares its own form(), but its records are translatable');
});

it('tells each supported relation\'s kind', function (string $relation, string $kind) {
    $model = new class extends Maker
    {
        /**
         * @return MorphMany<Machine, $this>
         */
        public function notes(): MorphMany
        {
            return $this->morphMany(Machine::class, 'notable');
        }

        /**
         * @return HasManyThrough<MachineSpec, Machine, $this>
         */
        public function specs(): HasManyThrough
        {
            return $this->hasManyThrough(MachineSpec::class, Machine::class);
        }
    };

    expect(RelationKind::of($model->{$relation}())?->name)->toBe($kind);
})->with([
    'hasMany' => ['machines', 'HasMany'],
    'morphMany' => ['notes', 'MorphMany'],
    'hasManyThrough' => ['specs', 'HasManyThrough'],
]);

it('tells a belongsToMany and refuses what it does not manage', function () {
    expect(RelationKind::of((new Machine)->tags()))->toBe(RelationKind::BelongsToMany)
        ->and(RelationKind::of((new Maker)->parent()))->toBeNull();
});

it('lets a module add a manager to a resource it does not own and remove one by its relationship', function () {
    app(Resources::class)->register(managingResource([MachinesRelationManager::class], 'module-makers'));
    app(Resources::class)->register(new class extends MachineResource
    {
        public function key(): string
        {
            return 'module-machines';
        }
    });

    Hata::relations('module-machines')->add(TagsRelationManager::class)->add(SpecsRelationManager::class);
    Hata::relations('module-makers')->remove('machines');
    Hata::relations('module-machines')->remove('specs');

    expect(managedRelationships(app(Resources::class)->get('module-machines')))->toBe(['tags'])
        ->and(managedRelationships(app(Resources::class)->get('module-makers')))->toBe([]);
});

it('groups managers into one tab, with a label and an icon', function () {
    $group = RelationGroup::make('Parts', [TagsRelationManager::class, SpecsRelationManager::class])->icon('cube');

    expect($group->label)->toBe('Parts')
        ->and($group->getIcon())->toBe('cube')
        ->and($group->managers)->toBe([TagsRelationManager::class, SpecsRelationManager::class]);

    expect(fn () => RelationGroup::make('Empty', []))->toThrow(InvalidArgumentException::class, 'The relation group [Empty] holds no manager');
});

it('accepts a related resource named in $relatedResource that registers after the parent\'s', function () {
    $resources = new Resources(new PermissionRegistry);
    $makers = managingResource([NamedMachinesRelationManager::class], 'naming-makers');

    $resources->register($makers);
    $resources->register(new NamedMachinesResource);

    expect($resources->find('naming-makers'))->toBe($makers);
});

it('refuses a related resource named in $relatedResource that is not registered', function () {
    $resources = new Resources(new PermissionRegistry);
    $resources->register(managingResource([NamedMachinesRelationManager::class], 'naming-makers'));

    expect(fn () => $resources->find('naming-makers'))
        ->toThrow(ResourceRegistrationException::class, 'The relation manager [machines] of the resource [naming-makers] names the related resource ['.NamedMachinesResource::class.'], which is not registered.');
});

class NamedMachinesResource extends MachineResource
{
    public function key(): string
    {
        return 'named-machines';
    }
}

class NamedMachinesRelationManager extends RelationManager
{
    protected static string $relationship = 'machines';

    protected static ?string $relatedResource = NamedMachinesResource::class;
}
