<?php

use App\Models\User;
use Hata\Models\Role;
use Hata\Support\Toast;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

function userCreateForm(): Testable
{
    return Livewire::test('hata::admin.resources.create', ['resource' => 'users']);
}

test('it returns 403 without the users.create permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());

    $this->get(route('admin.users.create'))->assertForbidden();
});

test('it is displayed with the users.create permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.create'])->create());

    $this->get(route('admin.users.create'))->assertOk();
});

test('it creates a user and opens it with a message', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    userCreateForm()
        ->assertSet('data.locale', 'en')
        ->set('data.name', 'Олена')
        ->set('data.email', 'Olena@Example.com')
        ->set('data.password', 'secret-password')
        ->set('data.password_confirmation', 'secret-password')
        ->set('data.locale', 'uk')
        ->set('data.roles', [(string) Role::findByName('editor')->id])
        ->set('data.email_verified_at', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.users.edit', User::where('email', 'olena@example.com')->sole()));

    $user = User::where('email', 'olena@example.com')->sole();
    expect($user->locale)->toBe('uk')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('secret-password', $user->password))->toBeTrue()
        ->and($user->roles->pluck('name')->all())->toBe(['editor'])
        ->and(session(Toast::SESSION_KEY)['text'])->toBe(__('hata::resources.form.created', ['title' => 'Олена']));
});

test('the email stays unverified unless the toggle is on', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    userCreateForm()
        ->set('data.name', 'Plain')
        ->set('data.email', 'plain@example.com')
        ->set('data.password', 'secret-password')
        ->set('data.password_confirmation', 'secret-password')
        ->call('save')
        ->assertHasNoErrors();

    expect(User::where('email', 'plain@example.com')->sole()->email_verified_at)->toBeNull();
});

test('it validates the form with translated messages', function () {
    $this->actingAs(User::factory()->withRole('admin')->create(['locale' => 'uk']));
    app()->setLocale('uk');
    User::factory()->create(['email' => 'taken@example.com']);

    userCreateForm()
        ->set('data.name', '')
        ->set('data.email', 'taken@example.com')
        ->set('data.password', 'secret-password')
        ->set('data.password_confirmation', 'different')
        ->set('data.locale', 'xx')
        ->call('save')
        ->assertHasErrors(['data.name', 'data.email', 'data.password', 'data.locale']);

    expect(User::count())->toBe(2);
});

test('the password is required on create', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    userCreateForm()
        ->set('data.name', 'No Password')
        ->set('data.email', 'nopassword@example.com')
        ->call('save')
        ->assertHasErrors(['data.password']);
});

test('roles the actor cannot assign are disabled with the reason', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $superAdmin = (string) Role::findByName('super-admin')->id;

    $html = userCreateForm()->html();

    expect($html)->toContain(__('hata::users.form.role_unavailable'))
        ->and($html)->toContain(__('hata::roles.names.editor'))
        ->and(preg_match('/<input[^>]*value="'.$superAdmin.'"[^>]*disabled/', $html) === 1 || preg_match('/<ui-checkbox[^>]*value="'.$superAdmin.'"[^>]*disabled/', $html) === 1)->toBeTrue();
});

test('a role the actor cannot assign is not given, whatever the request sends', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    userCreateForm()
        ->set('data.name', 'Someone')
        ->set('data.email', 'someone@example.com')
        ->set('data.password', 'secret-password')
        ->set('data.password_confirmation', 'secret-password')
        ->set('data.roles', [(string) Role::findByName('super-admin')->id, (string) Role::findByName('author')->id])
        ->call('save')
        ->assertHasNoErrors();

    expect(User::where('email', 'someone@example.com')->sole()->roles->pluck('name')->all())->toBe(['author']);
});
