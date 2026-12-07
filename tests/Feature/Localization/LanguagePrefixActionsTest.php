<?php

use App\Models\User;
use Hata\Actions\Settings\AddContentLocale;
use Hata\Actions\Settings\RemoveContentLocale;
use Hata\Actions\Settings\SetContentLocaleActive;
use Hata\Actions\Settings\SetContentLocalePrefix;
use Hata\Actions\Settings\SetDefaultContentLocale;
use Hata\Actions\Settings\SetDefaultLocalePrefixed;
use Hata\Exceptions\ContentLocaleException;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * Store Ukrainian (default) and English, both on, with Ukrainian's prefix.
 */
function prefixActionsSite(string $ukPrefix = 'uk'): void
{
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true, 'prefix' => $ukPrefix], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
    ]);
}

function prefixActionsAdmin(): User
{
    return User::factory()->withPermissions(['admin.access', 'settings.edit'])->create();
}

it('switches the default language\'s prefix on and off', function () {
    prefixActionsSite();

    app(SetDefaultLocalePrefixed::class)->handle(prefixActionsAdmin(), true);
    expect(app(ContentLocales::class)->prefixesDefault())->toBeTrue()
        ->and(app(SiteSettings::class)->stored())->toHaveKey('content_locales');

    app(SetDefaultLocalePrefixed::class)->handle(prefixActionsAdmin(), false);
    expect(app(ContentLocales::class)->prefixesDefault())->toBeFalse();
});

it('stores a language\'s prefix', function () {
    prefixActionsSite();

    app(SetContentLocalePrefix::class)->handle(prefixActionsAdmin(), 'uk', 'ua');

    expect(app(ContentLocales::class)->prefix('uk'))->toBe('ua')
        ->and(config('hata.content.locales'))->toBe([
            ['code' => 'uk', 'active' => true, 'prefix' => 'ua'],
            ['code' => 'en', 'active' => true],
        ]);
});

it('removes the stored prefix when it is set back to the code', function () {
    prefixActionsSite('ua');

    app(SetContentLocalePrefix::class)->handle(prefixActionsAdmin(), 'uk', 'uk');

    expect(app(ContentLocales::class)->prefix('uk'))->toBe('uk')
        ->and(config('hata.content.locales'))->toBe([
            ['code' => 'uk', 'active' => true],
            ['code' => 'en', 'active' => true],
        ]);
});

it('needs settings.edit', function () {
    prefixActionsSite();
    $user = User::factory()->withPermissions(['admin.access'])->create();

    expect(fn () => app(SetDefaultLocalePrefixed::class)->handle($user, true))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SetContentLocalePrefix::class)->handle($user, 'uk', 'ua'))->toThrow(AuthorizationException::class)
        ->and(app(ContentLocales::class)->prefixesDefault())->toBeFalse()
        ->and(app(ContentLocales::class)->prefix('uk'))->toBe('uk');
});

it('refuses a prefix for a language the site does not have', function () {
    prefixActionsSite();

    expect(fn () => app(SetContentLocalePrefix::class)->handle(prefixActionsAdmin(), 'de', 'de'))
        ->toThrow(ContentLocaleException::class, __('hata::site_settings.languages.errors.not_added'));
});

it('refuses a prefix that is not one of the language\'s variants', function (string $prefix) {
    prefixActionsSite();

    expect(fn () => app(SetContentLocalePrefix::class)->handle(prefixActionsAdmin(), 'uk', $prefix))
        ->toThrow(ContentLocaleException::class, __('hata::site_settings.languages.errors.not_a_variant'))
        ->and(app(ContentLocales::class)->prefix('uk'))->toBe('uk');
})->with(['ru', 'zz']);

it('keeps a stored prefix through the other language actions', function (Closure $change) {
    prefixActionsSite('ua');

    $change(prefixActionsAdmin());

    expect(app(ContentLocales::class)->prefix('uk'))->toBe('ua');
})->with([
    'add' => [fn () => fn (User $admin) => app(AddContentLocale::class)->handle($admin, 'de')],
    'switch off' => [fn () => fn (User $admin) => app(SetContentLocaleActive::class)->handle($admin, 'en', false)],
    'make default' => [fn () => fn (User $admin) => app(SetDefaultContentLocale::class)->handle($admin, 'en')],
    'remove' => [fn () => fn (User $admin) => app(RemoveContentLocale::class)->handle($admin, 'en')],
]);

it('keeps the prefix of the language it switches', function () {
    prefixActionsSite('ua');
    app(SetDefaultContentLocale::class)->handle(prefixActionsAdmin(), 'en');

    app(SetContentLocaleActive::class)->handle(prefixActionsAdmin(), 'uk', false);

    expect(app(ContentLocales::class)->prefix('uk'))->toBe('ua')
        ->and(app(ContentLocales::class)->isActive('uk'))->toBeFalse();
});
