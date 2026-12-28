<?php

use App\Models\User;
use Hata\Hata;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
| The site speaks Ukrainian and Russian, its admin Ukrainian and English.
*/
beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'ru', 'active' => true], ['code' => 'pl', 'active' => true]],
        'content_default_locale' => 'uk',
        'default_locale' => 'uk',
    ]);
    config(['hata.panel.registration_enabled' => true]);
});

it('speaks the site\'s language on the sign-in pages though the admin has none', function () {
    $this->get('/ru')->assertOk();

    foreach (['login' => 'Войдите в учётную запись', 'register' => 'Создайте учётную запись', 'password.request' => 'Восстановление пароля'] as $route => $heading) {
        $this->get(route($route))->assertOk()->assertSee('<html lang="ru"', false)->assertSee($heading);
    }

    $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => 'Эти учётные данные не совпадают с нашими записями.']);
});

it('keeps the default language when Hata has no sign-in pages in the site\'s', function () {
    $this->withSession([ContentLocales::SESSION_KEY => 'pl'])->get(route('login'))->assertOk()->assertSee('<html lang="uk"', false);
});

it('keeps that language for the letters of who signs up', function () {
    Notification::fake();
    config(['hata.panel.registration_confirms_email' => true]);
    $this->withSession([ContentLocales::SESSION_KEY => 'ru']);

    $this->post(route('register.store'), ['name' => 'Vira', 'email' => 'vira@example.com', 'password' => 'password', 'password_confirmation' => 'password'])->assertRedirect();

    $user = User::query()->where('email', 'vira@example.com')->sole();
    expect($user->locale)->toBe('ru');
    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $letter, array $channels, object $to, ?string $locale) use ($user): bool {
        app()->setLocale((string) $locale);

        return $letter->toMail($user)->subject === 'Подтвердите свой email';
    });
    // the notice page too, now that they are signed in
    $this->get(route('verification.notice'))->assertOk()->assertSee('<html lang="ru"', false);
});

it('leaves the admin in its own language for such a user', function () {
    $this->actingAs(User::factory()->create(['locale' => 'ru']))->get(route('account.profile'))->assertOk()->assertSee('<html lang="uk"', false);
});

it('lets an admin save a user whose language the admin has not', function () {
    seedRolesAndPermissions();
    $user = User::factory()->create(['locale' => 'ru']);
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get(route('admin.users.index'))->assertOk()->assertSee('Русский');
    $this->get(route('admin.users.edit', $user))->assertOk()->assertSee('Русский');
    Livewire::test('hata::admin.resources.edit', ['resource' => 'users', 'record' => $user->id])
        ->set('data.name', 'Vira Example')->call('save')->assertHasNoErrors();
    expect($user->fresh())->name->toBe('Vira Example')->locale->toBe('ru');
});

it('has every line the sign-in pages use in Russian', function () {
    $files = [
        ...File::allFiles(Hata::path('resources/views/auth')),
        ...File::allFiles(Hata::path('resources/views/layouts/auth')),
        ...array_map(fn (string $path): SplFileInfo => new SplFileInfo($path), [
            ...File::glob(Hata::path('resources/views/components/{auth,passkey-verify}*.blade.php'), GLOB_BRACE),
            Hata::path('src/Http/Middleware/GuardGuestForms.php'),
            Hata::path('src/Http/Controllers/CorrectEmailController.php'),
            Hata::path('src/Rules/CurrentPassword.php'),
        ]),
    ];
    $keys = array_values(array_filter(VendorTranslations::KEYS, fn (string $key): bool => str_starts_with($key, 'hata::auth.')));

    foreach ($files as $file) {
        preg_match_all("/'(hata::(?:auth|common|settings|security)\\.[a-z0-9_.]+[a-z0-9_])'/", File::get($file->getPathname()), $found);
        $keys = [...$keys, ...$found[1]];
    }

    foreach (array_keys((array) __('hata::security.refused', [], 'en')) as $refusal) {
        $keys[] = "hata::security.refused.{$refusal}";
    }

    expect(count($keys))->toBeGreaterThan(60)
        ->and(array_values(array_filter(array_unique($keys), fn (string $key): bool => ! Lang::hasForLocale($key, 'ru'))))->toBe([]);
});
