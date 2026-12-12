<?php

use App\Models\User;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Select;
use Hata\Hata;
use Hata\Providers\ResourcesServiceProvider;
use Hata\Resources\Resources;
use Hata\Resources\UserResource;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Permissions\AccessRules;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\SiteUserResource;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('admin')->create(['name' => 'Chief']));
});

/**
 * Builds the users resource from `hata.users.resource` as the registry does at boot, in a registry of its own.
 */
function usersResourceFromConfig(): Resources
{
    $resources = new Resources(app(PermissionRegistry::class));
    $resources->register(app(ResourcesServiceProvider::userResourceClass()));
    app()->instance(Resources::class, $resources);

    return $resources;
}

test('Hata registers its own users resource when the config names none', function () {
    config(['hata.users.resource' => null]);

    expect(ResourcesServiceProvider::userResourceClass())->toBe(UserResource::class)
        ->and(app(Resources::class)->get('users'))->toBeInstanceOf(UserResource::class)
        ->and(app(Resources::class)->get('users')::getModel())->toBe(User::class);
});

test('a subclass named in the config adds a field that is saved and a column', function () {
    config(['hata.users.resource' => SiteUserResource::class]);
    expect(usersResourceFromConfig()->get('users'))->toBeInstanceOf(SiteUserResource::class);
    $user = User::factory()->withRole('author')->create(['gender' => 'male']);

    expect(Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html())->toContain('male');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'users', 'record' => $user->id])
        ->assertSet('data.gender', 'male')
        ->set('data.gender', 'other')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->gender)->toBe('other')
        ->and($user->fresh()->roles->pluck('name')->all())->toBe(['author']);
});

test('a class in the config that is not the users resource is refused, naming the key', function (mixed $class) {
    config(['hata.users.resource' => $class]);

    expect(fn () => ResourcesServiceProvider::userResourceClass())
        ->toThrow(InvalidArgumentException::class, 'The config key [hata.users.resource] names [');
})->with([
    'another resource' => [MachineResource::class],
    'no class' => ['App\\Nothing'],
    'not a string' => [[UserResource::class]],
]);

test('extension columns on resources.users join the list', function () {
    Hata::columns('resources.users')->add(new TableColumn('initial', 'Initial', fn (User $user): string => 'init-'.mb_substr($user->name, 0, 1), order: 15));

    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html();

    expect($html)->toContain('Initial')->toContain('init-C');
});

test('a user model without an auto-incrementing integer key is refused when the users resource registers', function () {
    config(['auth.providers.users.model' => UlidKeyedUser::class]);

    expect(fn () => usersResourceFromConfig())
        ->toThrow(ResourceRegistrationException::class, 'The core resource [users] ('.UserResource::class.', config hata.users.resource) edits the model ['.UlidKeyedUser::class.'], which has no auto-incrementing integer key');
});

test('the last super admin is read from locked rows in one query', function () {
    $rules = app(AccessRules::class);
    $first = User::factory()->withRole('super-admin')->create();

    DB::enableQueryLog();
    $alone = DB::transaction(fn (): bool => $rules->isLastSuperAdminLocked($first));
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    $second = User::factory()->withRole('super-admin')->create();

    expect($alone)->toBeTrue()
        ->and($queries)->toBe(1)
        ->and($rules->isLastSuperAdminLocked($first))->toBeFalse()
        ->and($rules->isLastSuperAdminLocked(User::factory()->create()))->toBeFalse();

    $second->delete();

    expect($rules->isLastSuperAdminLocked($first))->toBeTrue();
});

/**
 * A host's user model keyed by ULIDs, which Hata's users pages cannot address.
 */
class UlidKeyedUser extends User
{
    use HasUlids;

    protected $table = 'users';
}

test('a core resource whose model fills its own search index refuses searchable() columns and searchableInList() fields', function (Closure $declare) {
    $resource = new class extends UserResource
    {
        public ?Closure $declare = null;

        public function table(): array
        {
            return [...parent::table(), ...(($this->declare)()['table'] ?? [])];
        }

        public function form(): array
        {
            return [...parent::form(), ...(($this->declare)()['form'] ?? [])];
        }
    };
    $resource->declare = $declare;

    expect(fn () => (new Resources(app(PermissionRegistry::class)))->register($resource))
        ->toThrow(ResourceRegistrationException::class, "A core resource's model fills its own search index (HasSearchIndex)");
})->with([
    'a column' => [fn (): array => ['table' => [TextColumn::make('nickname')->searchable()]]],
    'a field' => [fn (): array => ['form' => [Select::make('locale_alt')->options(['a' => 'A'])->searchableInList()]]],
]);

test('the users list still searches the user model\'s own index', function () {
    User::factory()->create(['name' => 'Ярина Коваль']);

    Livewire::withQueryParams(['q' => 'ЯРИНА'])->test('hata::admin.resources.index', ['resource' => 'users'])
        ->assertSee('Ярина Коваль')
        ->assertDontSee('Chief');
});
