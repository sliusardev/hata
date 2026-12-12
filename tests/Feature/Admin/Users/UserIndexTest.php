<?php

use App\Models\User;
use Hata\Models\Role;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

function usersViewer(): User
{
    return User::factory()->withPermissions(['admin.access', 'users.view'])->create(['name' => 'Viewer', 'email' => 'viewer@example.com']);
}

function usersList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'users']);
}

test('guests are redirected to the login page', function () {
    $this->get(route('admin.users.index'))->assertRedirect(route('login'));
});

test('the users pages keep their addresses and names', function () {
    $user = User::factory()->create();

    expect(route('admin.users.index', absolute: false))->toBe('/admin/users')
        ->and(route('admin.users.create', absolute: false))->toBe('/admin/users/create')
        ->and(route('admin.users.edit', $user, absolute: false))->toBe("/admin/users/{$user->id}/edit");
});

test('it returns 403 without the users.view permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get(route('admin.users.index'))->assertForbidden();
});

test('it lists users with their translated roles', function () {
    $this->actingAs(usersViewer());
    User::factory()->withRole('editor')->create(['name' => 'Ed Itor']);

    $this->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee('Ed Itor')
        ->assertSee(__('hata::roles.names.editor'));
});

test('the navigation shows users only with the users.view permission, in the administration group', function () {
    $this->actingAs(usersViewer());
    $this->get(route('admin.dashboard'))->assertSee('href="'.route('admin.users.index', absolute: false).'"', false);

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $this->get(route('admin.dashboard'))->assertDontSee('href="'.route('admin.users.index', absolute: false).'"', false);
});

test('the actor\'s own row carries the You badge', function () {
    $viewer = usersViewer();
    $this->actingAs($viewer);
    $other = User::factory()->create(['name' => 'Someone Else']);

    $html = usersList()->html();

    expect(substr_count($html, 'data-test="user-you"'))->toBe(1)
        ->and($html)->toContain('data-test="user-name-'.$viewer->id.'"')
        ->and($html)->toContain('data-test="user-name-'.$other->id.'"');
});

test('search ignores the case of Cyrillic names', function (string $term) {
    $this->actingAs(usersViewer());
    User::factory()->create(['name' => 'Олена Петренко']);
    User::factory()->create(['name' => 'Іван Сірко']);

    usersList()
        ->set('search', $term)
        ->assertSee('Олена Петренко')
        ->assertDontSee('Іван Сірко');
})->with(['олена', 'ОЛЕНА', 'оЛеНа ПЕТ']);

test('search matches the email address', function () {
    $this->actingAs(usersViewer());
    User::factory()->create(['name' => 'Mail Match', 'email' => 'unique.person@example.com']);
    User::factory()->create(['name' => 'Someone Else']);

    usersList()
        ->set('search', 'UNIQUE.PERSON')
        ->assertSee('Mail Match')
        ->assertDontSee('Someone Else');
});

test('search takes %, _ and the escape character as text', function (string $term) {
    $this->actingAs(usersViewer());
    User::factory()->create(['name' => 'Under Score', 'email' => 'under_score!50%@example.com']);
    User::factory()->create(['name' => 'Plain Person', 'email' => 'plain@example.com']);

    usersList()
        ->set('search', $term)
        ->assertSee('Under Score')
        ->assertDontSee('Plain Person')
        ->assertDontSee('Viewer');
})->with(['_', '%', '!', 'r_s', '50%']);

test('search finds users after their name changes', function () {
    $this->actingAs(usersViewer());
    $user = User::factory()->create(['name' => 'Old Name']);
    $user->update(['name' => 'Тарас Шевченко']);

    usersList()
        ->set('search', 'тарас')
        ->assertSee('Тарас Шевченко');
});

test('it filters users by role, with the roles named in the interface language', function () {
    $this->actingAs(usersViewer());
    User::factory()->withRole('editor')->create(['name' => 'Editor Person']);
    User::factory()->withRole('author')->create(['name' => 'Author Person']);

    usersList()
        ->assertSee(__('hata::roles.names.super-admin'))
        ->set('filters.roles', (string) Role::findByName('editor')->id)
        ->assertSee('Editor Person')
        ->assertDontSee('Author Person');
});

test('it sorts users by name in both directions', function () {
    $this->actingAs(usersViewer());
    User::factory()->create(['name' => 'Zed Last']);
    User::factory()->create(['name' => 'Abe First']);

    usersList()
        ->call('sortBy', 'name')
        ->assertSeeInOrder(['Abe First', 'Viewer', 'Zed Last'])
        ->call('sortBy', 'name')
        ->assertSeeInOrder(['Zed Last', 'Viewer', 'Abe First']);
});

test('the newest users come first by default', function () {
    $this->actingAs(usersViewer());
    User::factory()->create(['name' => 'Older Person', 'created_at' => now()->subDay()]);
    User::factory()->create(['name' => 'Newer Person', 'created_at' => now()->addMinute()]);

    usersList()->assertSeeInOrder(['Newer Person', 'Viewer', 'Older Person']);
});

test('it ignores unknown sort columns', function () {
    $this->actingAs(usersViewer());

    $component = usersList()->call('sortBy', 'password')->assertSet('sort', '');

    expect($component->instance()->sortColumn())->toBe('created_at');
});

test('search, filter, sorting and page are read from the URL', function () {
    $this->actingAs(usersViewer());
    User::factory()->withRole('editor')->create(['name' => 'Олена Редактор']);
    User::factory()->withRole('author')->create(['name' => 'Олена Авторка']);

    Livewire::withQueryParams(['q' => 'олена', 'filter' => ['roles' => (string) Role::findByName('editor')->id], 'sort' => 'name', 'dir' => 'asc'])
        ->test('hata::admin.resources.index', ['resource' => 'users'])
        ->assertSet('search', 'олена')
        ->assertSet('sort', 'name')
        ->assertSee('Олена Редактор')
        ->assertDontSee('Олена Авторка');
});

test('it paginates by 25 users per page', function () {
    $this->actingAs(usersViewer());
    User::factory()->count(30)->create();

    $records = usersList()->instance()->records;

    expect($records->perPage())->toBe(25)
        ->and($records->count())->toBe(25)
        ->and($records->total())->toBe(31);
});

test('it shows a no results state when nothing matches', function () {
    $this->actingAs(usersViewer());

    usersList()
        ->set('search', 'nobody-matches-this')
        ->assertSee(__('hata::resources.list.no_results.title'));
});

test('it loads roles without a query per user', function () {
    $this->actingAs(usersViewer());
    User::factory()->count(10)->withRole('editor')->create();

    DB::enableQueryLog();
    usersList();
    $roleQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'model_has_roles'));
    DB::disableQueryLog();

    expect($roleQueries->count())->toBeLessThanOrEqual(3);
});

test('it applies the last super admin rule without a query per super admin', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $others = User::factory()->count(4)->withRole('super-admin')->create();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $html = usersList()->html();
    $ruleQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'exists') || str_contains($query['query'], 'count(*)'));
    DB::disableQueryLog();

    // the page's count and one count of super admins, however many rows show Delete
    expect($html)->toContain('data-test="record-actions-'.$others->first()->id.'"')
        ->and($ruleQueries->count())->toBeLessThanOrEqual(3);
});

test('a list of many users runs a fixed number of queries', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    User::factory()->count(3)->withRole('editor')->create();
    // the first render reads what the request remembers (the actor's permissions)
    usersList();

    DB::flushQueryLog();
    DB::enableQueryLog();
    usersList();
    $few = count(DB::getQueryLog());
    DB::disableQueryLog();

    User::factory()->count(12)->withRole('author')->create();

    DB::flushQueryLog();
    DB::enableQueryLog();
    usersList();
    $many = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($many)->toBe($few);
});

describe('deleting from the list', function () {
    test('users with users.delete can delete another user', function () {
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view', 'users.delete'])->create());
        $user = User::factory()->create(['name' => 'To Delete']);

        usersList()
            ->call('confirmRowAction', 'delete', $user->id)
            ->assertSet('showDeleteModal', true)
            ->assertSee(__('hata::resources.actions.delete_confirm', ['title' => 'To Delete']))
            ->call('deleteRecord', $user->id)
            ->assertSet('showDeleteModal', false)
            ->assertDontSee('To Delete');

        $this->assertModelMissing($user);
    });

    test('users without users.delete cannot delete', function () {
        $this->actingAs(usersViewer());
        $user = User::factory()->create();

        usersList()
            ->call('confirmRowAction', 'delete', $user->id)
            ->assertForbidden();

        $this->assertModelExists($user);
    });

    test('the actor\'s own row offers no Delete, another user\'s does', function () {
        $actor = User::factory()->withPermissions(['admin.access', 'users.view', 'users.delete'])->create();
        $this->actingAs($actor);
        $other = User::factory()->create();

        usersList()
            ->assertSeeHtml('data-test="row-action-delete-'.$other->id.'"')
            ->assertDontSeeHtml('data-test="row-action-delete-'.$actor->id.'"');
    });

    test('the user name links to the user\'s page for an actor who may view users, read-only where they may not edit', function () {
        $editor = User::factory()->withPermissions(['admin.access', 'users.view', 'users.edit'])->create();
        $other = User::factory()->create();
        $superAdmin = User::factory()->withRole('super-admin')->create();

        $this->actingAs($editor);
        usersList()
            ->assertSeeHtml('href="'.route('admin.users.edit', $other).'"')
            ->assertSeeHtml('data-test="row-action-edit-'.$other->id.'"')
            ->assertSeeHtml('data-test="row-action-show-'.$superAdmin->id.'"')
            ->assertDontSeeHtml('data-test="row-action-edit-'.$superAdmin->id.'"');
    });

    test('deleting oneself is refused', function () {
        $actor = User::factory()->withRole('admin')->create();
        $this->actingAs($actor);

        usersList()
            ->call('confirmRowAction', 'delete', $actor->id)
            ->assertForbidden();

        $this->assertModelExists($actor);
    });

    test('the last super admin cannot be deleted, even with a count read before', function () {
        $superAdmin = User::factory()->withRole('super-admin')->create();
        $other = User::factory()->withRole('super-admin')->create();
        $this->actingAs($superAdmin);

        $list = usersList();
        // the other super admin loses the role after the list counted two
        $other->syncRoles([]);

        $list->call('deleteRecord', $superAdmin->id);

        $this->assertModelExists($superAdmin);
    });
});

test('the bulk Delete keeps the actor and a super admin an admin may not delete, and deletes the others', function () {
    $admin = User::factory()->withRole('admin')->create();
    $super = User::factory()->withRole('super-admin')->create();
    $author = User::factory()->withRole('author')->create();
    $this->actingAs($admin);

    usersList()
        ->set('selected', [(string) $admin->id, (string) $super->id, (string) $author->id])
        ->call('runBulkAction', 'delete')
        ->assertSet('selected', []);

    expect(User::query()->whereKey([$admin->id, $super->id])->count())->toBe(2)
        ->and(User::query()->whereKey($author->id)->exists())->toBeFalse();
});

test('a super admin\'s bulk Delete never removes the last super admin', function () {
    $super = User::factory()->withRole('super-admin')->create();
    $other = User::factory()->withRole('super-admin')->create();
    $this->actingAs($super);

    usersList()->set('selected', [(string) $other->id, (string) $super->id])->call('runBulkAction', 'delete');

    expect(User::query()->whereKey($super->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($other->id)->exists())->toBeFalse();
});
