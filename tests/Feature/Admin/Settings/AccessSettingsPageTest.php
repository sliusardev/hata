<?php

use App\Models\User;
use Hata\Livewire\Admin\Settings\AccessSettingsPage;
use Hata\Models\Role;
use Hata\Models\Setting;
use Hata\Notifications\Notification;
use Hata\Support\Settings\SiteSettings;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

it('is served at /admin/settings/access', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    expect(route('admin.pages.access-settings', absolute: false))->toBe('/admin/settings/access');

    $this->get('/admin/settings/access')->assertOk()->assertSee(__('hata::site_settings.access.registration'));
});

it('saves only the access settings and reloads the page with a message', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    Livewire::test(AccessSettingsPage::class)
        ->set('data.registration_enabled', true)
        ->set('data.default_role', 'author')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.pages.access-settings'));

    expect(Setting::query()->pluck('value', 'key')->sortKeys()->all())->toBe(['default_role' => 'author', 'registration_enabled' => true])
        ->and(config('hata.panel.registration_enabled'))->toBeTrue();

    Notification::assertNotified(__('hata::site_settings.messages.saved'));
});

it('super-admin cannot be the role of new users', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    Livewire::test(AccessSettingsPage::class)
        ->assertDontSeeHtml('value="super-admin"')
        ->set('data.default_role', 'super-admin')
        ->call('save')
        ->assertHasErrors(['data.default_role' => 'in']);

    expect(Setting::count())->toBe(0);
});

it('offers the roles the actor cannot assign disabled, and refuses them', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());
    Role::create(['name' => 'manager', 'guard_name' => 'web'])->givePermissionTo('users.delete');

    $form = Livewire::test(AccessSettingsPage::class)
        ->assertSee(__('hata::site_settings.access.role_unavailable'))
        ->set('data.default_role', 'manager')
        ->call('save')
        ->assertHasErrors(['data.default_role'])
        ->assertNoRedirect();

    expect($form->errors()->first('data.default_role'))->toBe(__('hata::site_settings.messages.role_unavailable'))
        ->and(Setting::count())->toBe(0);
});

it('keeps a stored role the actor cannot assign when another setting is saved', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());
    Role::create(['name' => 'manager', 'guard_name' => 'web'])->givePermissionTo('users.delete');
    app(SiteSettings::class)->put(['default_role' => 'manager']);

    Livewire::test(AccessSettingsPage::class)
        ->assertSet('data.default_role', 'manager')
        ->set('data.registration_enabled', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(config('hata.panel.default_role'))->toBe('manager')
        ->and(config('hata.panel.registration_enabled'))->toBeTrue();
});

it('the action refuses a role the actor may not assign even when the form lets it through', function () {
    $actor = User::factory()->withPermissions(['admin.access', 'settings.edit'])->create();
    Role::create(['name' => 'manager', 'guard_name' => 'web'])->givePermissionTo('users.delete');

    // the form was opened while the actor could assign it (the option was enabled then)
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $page = Livewire::test(AccessSettingsPage::class)->set('data.default_role', 'manager');

    $this->actingAs($actor);
    $page->call('save')->assertHasErrors(['data.default_role']);

    expect(Setting::count())->toBe(0);
});

it('warns in the browser, without a request, while the chosen role opens the admin panel', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    Role::create(['name' => 'subscriber', 'guard_name' => 'web']);

    $html = Livewire::test(AccessSettingsPage::class)->html();
    preg_match('/data-test="field-default_role_opens_admin"\s+x-show="([^"]*)"/', $html, $match);
    $condition = html_entity_decode($match[1] ?? '', ENT_QUOTES);

    expect($html)->toContain(e(__('hata::site_settings.access.admin_access_warning')))
        ->and($condition)->toContain('"editor"')
        ->and($condition)->toContain(".includes(\$get('default_role'))")
        ->and($condition)->not->toContain('subscriber');
});

it('is refused without the settings.edit permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    Livewire::test(AccessSettingsPage::class)->assertForbidden();
});

it('saves whether new users confirm their email and when the others are deleted, and warns while they do not', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    $page = Livewire::test(AccessSettingsPage::class)
        ->assertSee(__('hata::site_settings.access.unconfirmed_warning'))
        ->set('data.registration_confirms_email', true)
        ->set('data.security_unconfirmed_days', 366)
        ->call('save')
        ->assertHasErrors(['data.security_unconfirmed_days']);

    $page->set('data.security_unconfirmed_days', 14)->call('save')->assertHasNoErrors();

    expect(config('hata.panel.registration_confirms_email'))->toBeTrue()
        ->and(config('hata.security.unconfirmed_days'))->toBe(14);
});
