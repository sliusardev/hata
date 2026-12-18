<?php

use App\Models\User;
use Hata\Actions\Resources\PruneRecordTrash;
use Hata\Actions\Users\CreateUser;
use Hata\Actions\Users\UpdateUser;
use Hata\Resources\Resources;
use Hata\Resources\UserResource;
use Hata\Support\Permissions\AccessRules;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

// The policy is the host's: back to none, as the workbench leaves it.
afterEach(fn () => (new ReflectionProperty(Password::class, 'defaultCallback'))->setValue(null, null));

test('the host\'s password policy, set after Hata booted, applies on create and on edit', function () {
    Password::defaults(fn (): Password => Password::min(12)->mixedCase());
    $actor = User::factory()->withRole('admin')->create();
    $user = User::factory()->create();
    $data = ['name' => 'Olena', 'email' => 'olena@example.com', 'locale' => 'en', 'roles' => []];

    expect(fn () => app(CreateUser::class)->handle($actor, [...$data, 'password' => 'weak-password']))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(UpdateUser::class)->handle($actor, $user, [...$data, 'email' => $user->email, 'password' => 'weak-password']))
        ->toThrow(ValidationException::class);

    $created = app(CreateUser::class)->handle($actor, [...$data, 'password' => 'Strong-Enough-Pass']);

    expect($created->exists)->toBeTrue();

    $this->actingAs($actor);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'users', 'record' => $user->id])
        ->set('data.password', 'weak-password')
        ->set('data.password_confirmation', 'weak-password')
        ->call('save')
        ->assertHasErrors(['data.password']);
});

test('a soft-deleting host user model gives the users resource no trash, and the prune leaves its users alone', function () {
    $admin = User::factory()->withRole('super-admin')->create();
    $gone = User::factory()->create();
    config(['auth.providers.users.model' => SoftDeletingUser::class, 'hata.content.trash_days' => 30]);
    $resource = new UserResource;
    DB::table('users')->where('id', $gone->id)->update(['deleted_at' => Carbon::now()->subDays(90)]);

    $resources = new Resources(app(PermissionRegistry::class));
    $resources->register($resource);
    app()->instance(Resources::class, $resources);

    expect($resource->trashes())->toBeFalse()
        ->and(app(PruneRecordTrash::class)->forResource($resource))->toBe(0)
        ->and(app(PruneRecordTrash::class)->handle())->toBe(0)
        ->and(DB::table('users')->where('id', $gone->id)->exists())->toBeTrue();

    $this->actingAs($admin);

    $list = Livewire::withQueryParams(['tab' => 'trash'])->test('hata::admin.resources.index', ['resource' => 'users']);

    expect(array_keys($list->instance()->tabs()))->toBe(['all'])
        ->and($list->instance()->showsTabs())->toBeFalse();

    $list->assertDontSeeHtml('data-test="tab-trash"')->mountAction('emptyTrash', placement: 'toolbar')->assertNotFound();
});

test('a soft-deleted super admin counts for rule 3 neither in the count nor in the locked read', function () {
    $rules = app(AccessRules::class);
    $firstId = User::factory()->withRole('super-admin')->create()->id;
    $second = User::factory()->withRole('super-admin')->create();
    config(['auth.providers.users.model' => SoftDeletingUser::class]);
    $first = SoftDeletingUser::query()->findOrFail($firstId);

    expect($rules->superAdminCount())->toBe(2)
        ->and($rules->isLastSuperAdminLocked($first))->toBeFalse();

    SoftDeletingUser::query()->findOrFail($second->id)->delete();
    $rules->forget();

    expect($rules->superAdminCount())->toBe(1)
        ->and($rules->isLastSuperAdminLocked($first))->toBeTrue();
});

test('who is stronger is worked out once per actor and user in a request', function () {
    $rules = app(AccessRules::class);
    $actor = User::factory()->withRole('editor')->create();
    $user = User::factory()->withRole('admin')->create();

    expect($rules->isStrongerThan($actor, $user))->toBeTrue();

    // without the memo, the user's roles and permissions would be read again
    $user->unsetRelations();
    DB::enableQueryLog();
    $again = $rules->isStrongerThan($actor, $user);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($again)->toBeTrue()->and($queries)->toBe(0);
});

/**
 * A host's user model that soft-deletes, over the workbench's `users` (its `deleted_at`), stored with the
 * workbench user's morph type so the roles assigned through `User` are its own.
 */
class SoftDeletingUser extends User
{
    use SoftDeletes;

    protected $table = 'users';

    public function getMorphClass(): string
    {
        return User::class;
    }
}
