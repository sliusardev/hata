<?php

use Hata\Models\Setting;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Seo\Sitemap;
use Hata\Support\Settings\SiteSettings;

/**
 * @param  list<array<string, mixed>>  $entries
 */
function languages(array $entries, string $default, bool $prefixed = false): void
{
    config([
        'hata.content.locales' => $entries,
        'hata.content.default_locale' => $default,
        'hata.content.prefix_default' => $prefixed,
    ]);
}

it('uses the code as the prefix unless a valid variant is stored', function () {
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true, 'prefix' => 'xx']], 'uk');
    $locales = app(ContentLocales::class);
    expect($locales->prefix('uk'))->toBe('ua')
        ->and($locales->prefix('en'))->toBe('en')
        ->and($locales->prefix('de'))->toBe('de')
        ->and($locales->entries())->toBe([
            ['code' => 'uk', 'active' => true, 'prefix' => 'ua'],
            ['code' => 'en', 'active' => true, 'prefix' => 'en'],
        ]);
});

it('falls back to the code when the stored prefix is no longer a variant', function () {
    config(['hata.content.prefixes' => ['uk' => []]]);
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]], 'en');
    expect(app(ContentLocales::class)->prefix('uk'))->toBe('uk')
        ->and(app(ContentLocales::class)->route('home', [], 'uk', false))->toBe('/uk');
});

it('reads a language from its prefix or its code', function () {
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]], 'uk');
    $locales = app(ContentLocales::class);
    expect($locales->codeForPrefix('ua'))->toBe('uk')
        ->and($locales->codeForPrefix('uk'))->toBe('uk')
        ->and($locales->codeForPrefix(null))->toBe('uk')
        ->and($locales->codeForPrefix('de'))->toBe('de');
});

it('reads the switch for the default language\'s prefix', function () {
    languages([['code' => 'en', 'active' => true]], 'en', true);
    expect(app(ContentLocales::class)->prefixesDefault())->toBeTrue();

    languages([['code' => 'en', 'active' => true]], 'en');
    expect(app(ContentLocales::class)->prefixesDefault())->toBeFalse();
});

it('names the prefix an address should carry', function (bool $prefixed, mixed $has, ?string $should) {
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]], 'uk', $prefixed);
    expect(app(ContentLocales::class)->canonicalPrefix($has))->toBe($should);
})->with([
    [false, null, null], [false, 'ua', null], [false, 'uk', null], [false, 'en', 'en'],
    [true, null, 'ua'], [true, 'ua', 'ua'], [true, 'uk', 'ua'], [true, 'en', 'en'], [true, 'de', 'de'],
]);

it('builds addresses with the prefix', function (bool $prefixed, string $home, string $about) {
    languages([['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]], 'uk', $prefixed);
    $locales = app(ContentLocales::class);
    expect($locales->route('home', [], 'uk', false))->toBe($home)
        ->and($locales->route('content', ['path' => 'about'], 'uk', false))->toBe($about)
        ->and($locales->route('content', ['path' => 'about'], 'en', false))->toBe('/en/about');
})->with([[false, '/', '/about'], [true, '/ua', '/ua/about']]);

it('builds a non-default language\'s addresses with its prefix', function () {
    languages([['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua']], 'en');
    expect(app(ContentLocales::class)->route('content', ['path' => 'about'], 'uk', false))->toBe('/ua/about');
});

it('stores the switch as a site setting and moves the sitemap marker', function () {
    $settings = app(SiteSettings::class);
    $settings->put(['content_prefix_default' => false]);
    $before = Setting::query()->where('key', Sitemap::CHANGED_SETTING)->value('value');

    $this->travel(5)->minutes();
    $settings->put(['content_prefix_default' => true]);

    expect(config('hata.content.prefix_default'))->toBeTrue()
        ->and(Setting::query()->where('key', Sitemap::CHANGED_SETTING)->value('value'))->not->toBe($before);
});
