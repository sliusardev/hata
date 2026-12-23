<?php

use App\Models\User;
use Hata\Livewire\Admin\Settings\MailSettingsPage;
use Hata\Models\Setting;
use Hata\Notifications\Notification;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(fn () => seedRolesAndPermissions());

/**
 * @return array<string, string>
 */
function smtpPageValues(array $overrides = []): array
{
    return [
        'data.mail_mailer' => 'smtp',
        'data.mail_host' => 'smtp.example.com',
        'data.mail_port' => '587',
        'data.mail_scheme' => 'smtp',
        'data.mail_username' => 'mailer',
        ...$overrides,
    ];
}

it('saves only the sender and reloads the page with a message', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    Livewire::test(MailSettingsPage::class)
        ->set('data.mail_from_address', 'site@example.com')
        ->set('data.mail_from_name', 'Hata site')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.pages.mail-settings'));

    expect(Setting::query()->pluck('value', 'key')->sortKeys()->all())->toBe(['mail_from_address' => 'site@example.com', 'mail_from_name' => 'Hata site']);

    Notification::assertNotified(__('hata::site_settings.messages.saved'));
});

it('stores the SMTP password encrypted and keeps it when the field is left empty', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    Livewire::test(MailSettingsPage::class)
        ->set(smtpPageValues(['data.mail_password' => 'secret']))
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test(MailSettingsPage::class)
        ->assertSet('data.mail_mailer', 'smtp')
        ->assertSet('data.mail_password', '')
        ->set('data.mail_from_name', 'Another name')
        ->call('save')
        ->assertHasNoErrors();

    $stored = Setting::query()->where('key', 'mail_password')->value('value');
    expect($stored)->not->toBe('secret')
        ->and(Crypt::decryptString($stored))->toBe('secret')
        ->and(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.password'))->toBe('secret');
});

it('asks for the SMTP password again when the connection changes', function (string $field, mixed $value) {
    $this->actingAs(User::factory()->withRole('admin')->create());
    app(SiteSettings::class)->put(['mail_mailer' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_port' => 587, 'mail_scheme' => 'smtp', 'mail_username' => 'mailer', 'mail_password' => 'secret']);
    $before = config('mail.mailers.smtp');

    $page = Livewire::test(MailSettingsPage::class)->set($field, $value)->call('save')->assertHasErrors(['data.mail_password']);
    expect(config('mail.mailers.smtp'))->toBe($before);

    $page->set('data.mail_password', 'another')->call('save')->assertHasNoErrors();
    expect(config('mail.mailers.smtp.password'))->toBe('another');
})->with([
    'host' => ['data.mail_host', 'smtp2.example.com'],
    'port' => ['data.mail_port', 2525],
    'encryption' => ['data.mail_scheme', 'smtps'],
    'username' => ['data.mail_username', 'someone'],
]);

it('sends no old password to a new server without a username', function (array $stored) {
    $this->actingAs(User::factory()->withRole('admin')->create());
    config(['mail.mailers.smtp.password' => 'env-secret']);
    app(SiteSettings::class)->put($stored);

    Livewire::test(MailSettingsPage::class)
        ->set(smtpPageValues(['data.mail_host' => 'other.example.com', 'data.mail_username' => '', 'data.mail_password' => '']))
        ->call('save')
        ->assertHasNoErrors();

    expect(config('mail.mailers.smtp.host'))->toBe('other.example.com')
        ->and(config('mail.mailers.smtp.password'))->toBe('');
})->with([
    'from the server mailer' => [[]],
    'from another SMTP server' => [['mail_mailer' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_port' => 587, 'mail_scheme' => 'smtp', 'mail_username' => 'mailer', 'mail_password' => 'secret']],
]);

it('does not send the password of .env to a server chosen in the settings', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    config(['mail.mailers.smtp.password' => 'env-secret']);

    Livewire::test(MailSettingsPage::class)->set(smtpPageValues(['data.mail_password' => '']))->call('save')->assertHasErrors(['data.mail_password']);

    expect(Setting::count())->toBe(0);
});

it('switching to the SMTP mailer stores every SMTP field', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    Livewire::test(MailSettingsPage::class)
        ->set(smtpPageValues(['data.mail_password' => 'secret']))
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->pluck('value', 'key')->only(['mail_mailer', 'mail_host', 'mail_port', 'mail_scheme', 'mail_username'])->sortKeys()->all())
        ->toBe(['mail_host' => 'smtp.example.com', 'mail_mailer' => 'smtp', 'mail_port' => 587, 'mail_scheme' => 'smtp', 'mail_username' => 'mailer']);
});

it('switching back to the server mailer removes the SMTP settings', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    app(SiteSettings::class)->put(['mail_mailer' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_password' => 'secret']);

    Livewire::test(MailSettingsPage::class)
        ->assertSet('data.mail_mailer', 'smtp')
        ->set('data.mail_mailer', 'server')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->whereIn('key', ['mail_mailer', 'mail_host', 'mail_password'])->exists())->toBeFalse()
        ->and(config('mail.default'))->toBe('array');
});

it('requires the SMTP host, port and encryption only for the SMTP mailer', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    Livewire::test(MailSettingsPage::class)
        ->set(smtpPageValues(['data.mail_host' => '', 'data.mail_port' => '', 'data.mail_scheme' => '']))
        ->call('save')
        ->assertHasErrors(['data.mail_host' => 'required_if', 'data.mail_port' => 'required_if', 'data.mail_scheme' => 'required_if']);
});

it('neither validates nor stores the hidden SMTP fields while the server mailer is chosen', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    Livewire::test(MailSettingsPage::class)
        ->assertSet('data.mail_mailer', 'server')
        ->set(smtpPageValues(['data.mail_mailer' => 'server', 'data.mail_port' => 'not a port', 'data.mail_password' => 'typed']))
        ->set('data.mail_from_name', 'Hata site')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->pluck('key')->all())->toBe(['mail_from_name']);
});

it('validates the sender address', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    Livewire::test(MailSettingsPage::class)
        ->set('data.mail_from_address', 'not-an-email')
        ->call('save')
        ->assertHasErrors(['data.mail_from_address' => 'email']);

    expect(Setting::count())->toBe(0);
});

it('a typed SMTP password counts as a change', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    app(SiteSettings::class)->put(['mail_mailer' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_port' => 587, 'mail_scheme' => 'smtp']);

    Livewire::test(MailSettingsPage::class)
        ->set('data.mail_password', 'secret')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.mail_password', '');

    expect(Crypt::decryptString(Setting::query()->where('key', 'mail_password')->value('value')))->toBe('secret');
});

it('sends a test email to the current user', function () {
    $user = User::factory()->withRole('admin')->create();
    $this->actingAs($user);

    Livewire::test(MailSettingsPage::class)
        ->call('sendTestEmail')
        ->assertNotified();

    $messages = app('mailer')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]->getEnvelope()->getRecipients()[0]->getAddress())->toBe($user->email);
});

it('reports a failed test email', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    app(SiteSettings::class)->put(['mail_mailer' => 'smtp', 'mail_host' => '127.0.0.1', 'mail_port' => 1, 'mail_scheme' => 'smtp']);

    Livewire::test(MailSettingsPage::class)
        ->call('sendTestEmail')
        ->assertNotified(toastOf('danger'));
});

it('does not send a test email without the settings.edit permission', function () {
    $user = User::factory()->withRole('admin')->create();
    $this->actingAs($user);

    $page = Livewire::test(MailSettingsPage::class);

    $user->syncRoles([]);
    $user->syncPermissions(['admin.access']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $page->call('sendTestEmail')->assertForbidden();

    expect(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(0);
});

it('does not mount without the settings.edit permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    Livewire::test(MailSettingsPage::class)->assertForbidden();
});

it('draws the SMTP card for the browser to show only while SMTP is chosen', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    $html = Livewire::test(MailSettingsPage::class)->assertSet('data.mail_mailer', 'server')->html();

    expect($html)->toContain('data-test="form-section-smtp-server"')
        ->and(html_entity_decode($html, ENT_QUOTES))->toContain("(\$get('mail_mailer') === 'smtp')")
        ->and($html)->toContain('data-test="send-test-email-button"');
});

it('says the stored password is kept when the field is left empty, and never sends it', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    app(SiteSettings::class)->put(['mail_mailer' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_port' => 587, 'mail_scheme' => 'smtps', 'mail_password' => 'top-secret']);

    Livewire::test(MailSettingsPage::class)
        ->assertSet('data.mail_scheme', 'smtps')
        ->assertSet('data.mail_port', 587)
        ->assertSee(__('hata::site_settings.mail.password_keep'))
        ->assertDontSee('top-secret');
});

it('is served at /admin/settings/mail', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    expect(route('admin.pages.mail-settings', absolute: false))->toBe('/admin/settings/mail');

    $this->get('/admin/settings/mail')->assertOk()->assertSee(__('hata::site_settings.mail.from_address'));
});
