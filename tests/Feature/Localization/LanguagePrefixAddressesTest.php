<?php

use App\Models\User;
use Hata\Actions\Settings\SetDefaultContentLocale;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Livewire\Component;
use Livewire\Livewire;
use Tests\Fixtures\ProductsType;

/**
 * The site of these tests: Ukrainian (prefix `ua`, the default) and English, both on, with a published page `about`
 * in each language, linked as translations; the default language's addresses carry its prefix when `$prefixed`.
 */
function prefixedAddressesSite(bool $prefixed): void
{
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true, 'prefix' => 'en']],
        'content_default_locale' => 'uk',
        'content_prefix_default' => $prefixed,
    ]);

    $uk = Entry::factory()->page()->published()->inLocale('uk')->create(['title' => 'Про нас', 'slug' => 'about', 'path' => 'about']);
    Entry::factory()->page()->published()->translationOf($uk, 'en')->create(['title' => 'About us', 'slug' => 'about', 'path' => 'about']);
}

class PrefixLocaleProbeComponent extends Component
{
    public int $count = 0;

    public function bump(): void
    {
        $this->count++;
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>probe:{{ app(Hata\Support\Localization\ContentLocales::class)->current()->code }}|{{ app()->getLocale() }}|{{ app(Hata\Support\Localization\ContentLocales::class)->route('prefix.probe', absolute: false) }}|{{ $count }}</div>
            BLADE;
    }
}

/**
 * Every row of the table: whether the default language's prefix is on, the address, the status and the redirect.
 *
 * @return list<array{0: bool, 1: string, 2: int, 3: string|null}>
 */
function prefixAddressRows(): array
{
    return [
        [false, '/about', 200, null],
        [false, '/ua/about?x=1', 301, '/about?x=1'],
        [false, '/uk/about', 301, '/about'],
        [false, '/ua', 301, '/'],
        [false, '/en/about', 200, null],
        [true, '/about?x=1', 301, '/ua/about?x=1'],
        [true, '/', 301, '/ua'],
        [true, '/ua', 200, null],
        [true, '/ua/about', 200, null],
        [true, '/uk/about', 301, '/ua/about'],
        [true, '/en/about', 200, null],
        [true, '/wp-admin', 301, '/ua/wp-admin'],
        [true, '/ua/wp-admin', 404, null],
    ];
}

it('answers an address by the prefix it carries', function (bool $prefixed, string $address, int $status, ?string $location) {
    prefixedAddressesSite($prefixed);

    $response = $this->get($address);

    $response->assertStatus($status);

    if ($location !== null) {
        $response->assertRedirect(url($location))->assertHeader('Cache-Control', 'no-cache, private');
        expect($response->headers->getCookies())->toBe([]);
    }
})->with(prefixAddressRows());

it('sends an unchosen variant of a site language to the prefix that language has', function (string $default, bool $prefixed, string $address, string $location) {
    prefixedAddressesSite($prefixed);
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true, 'prefix' => 'uk'], ['code' => 'en', 'active' => true, 'prefix' => 'en']],
        'content_default_locale' => $default,
    ]);

    $response = $this->get($address)->assertStatus(301)->assertRedirect(url($location))->assertHeader('Cache-Control', 'no-cache, private');
    expect($response->headers->getCookies())->toBe([]);
    $this->get($location)->assertOk()->assertSee('<html lang="uk"', escape: false);
})->with([
    'the default language, the switch on' => ['uk', true, '/ua/about?x=1', '/uk/about?x=1'],
    'the default language, the switch off' => ['uk', false, '/ua/about', '/about'],
    'another language' => ['en', false, '/ua/about', '/uk/about'],
]);

it('answers every redirect before the session, with one query for a redirect at most', function () {
    prefixedAddressesSite(false);

    foreach (prefixAddressRows() as [$prefixed, $address, $status]) {
        if ($status !== 301) {
            continue;
        }

        app(SiteSettings::class)->put(['content_prefix_default' => $prefixed]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get($address);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertStatus(301)->assertHeaderMissing('Set-Cookie');
        expect(count($queries))->toBeLessThanOrEqual(1, $address);
    }
});

it('serves a page under the default language\'s prefix in that language', function () {
    prefixedAddressesSite(true);
    $seen = null;
    View::composer('hata::site.entry', function () use (&$seen): void {
        $seen = app()->getLocale();
    });

    $this->get('/ua/about')->assertOk()
        ->assertSee('<html lang="uk"', escape: false)
        ->assertSee('<link rel="canonical" href="'.url('/ua/about').'">', escape: false)
        ->assertSee('<link rel="alternate" hreflang="uk" href="'.url('/ua/about').'" />', escape: false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/ua/about').'" />', escape: false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/about').'" />', escape: false)
        ->assertSee('href="'.url('/en/about').'"', escape: false)
        ->assertSessionHas(ContentLocales::SESSION_KEY, 'uk');

    expect($seen)->toBe('uk');
});

it('lists the prefixed addresses of the default language in the sitemap', function () {
    prefixedAddressesSite(true);
    // a theme with a home view, so the homes are listed while no page is chosen as the home page
    app(SiteSettings::class)->put(['theme' => 'full']);

    $xml = $this->get('/sitemap.xml')->assertOk()->streamedContent();

    expect($xml)->toContain('<loc>'.url('/ua/about').'</loc>')
        ->toContain('<loc>'.url('/ua').'</loc>')
        ->not->toContain('<loc>'.url('/about').'</loc>');
});

it('draws a 404 in the language of the prefix', function (bool $prefixed, string $default, string $address, string $lang) {
    prefixedAddressesSite($prefixed);
    app(SiteSettings::class)->put(['content_default_locale' => $default, 'theme' => 'full']);

    $this->get($address)->assertNotFound()->assertSee('<html lang="'.$lang.'">', escape: false);
})->with([
    [true, 'uk', '/ua/nothing', 'uk'],
    [true, 'uk', '/en/nothing', 'en'],
    [false, 'en', '/ua/nothing', 'uk'],
    [false, 'en', '/ua/wp-login.php', 'uk'],
    [false, 'en', '/en/wp-login.php', 'en'],
]);

it('follows a change of the default language without a redirect loop', function () {
    seedRolesAndPermissions();
    prefixedAddressesSite(true);
    app(SetDefaultContentLocale::class)->handle(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create(), 'en');

    $this->get('/en/about')->assertOk()->assertSee('<html lang="en"', escape: false);
    $this->get('/ua/about')->assertOk()->assertSee('<html lang="uk"', escape: false);
    $this->get('/about')->assertStatus(301)->assertRedirect(url('/en/about'));

    foreach (['uk', 'en'] as $default) {
        foreach ([false, true] as $prefixed) {
            app(SiteSettings::class)->put(['content_default_locale' => $default, 'content_prefix_default' => $prefixed]);

            foreach (['/', '/about', '/ua', '/ua/about', '/uk', '/uk/about', '/en', '/en/about'] as $address) {
                $response = $this->get($address);

                if ($response->getStatusCode() === 301) {
                    $this->get((string) $response->headers->get('Location'))->assertOk();
                } else {
                    $response->assertOk();
                }
            }
        }
    }

    // Ukrainian's prefix back at its code: `ua` is now an unchosen variant.
    foreach (['uk', 'en'] as $default) {
        foreach ([false, true] as $prefixed) {
            app(SiteSettings::class)->put([
                'content_locales' => [['code' => 'uk', 'active' => true, 'prefix' => 'uk'], ['code' => 'en', 'active' => true, 'prefix' => 'en']],
                'content_default_locale' => $default,
                'content_prefix_default' => $prefixed,
            ]);

            foreach (['/', '/about', '/ua', '/ua/about', '/uk', '/uk/about', '/en', '/en/about'] as $address) {
                $response = $this->get($address);

                if ($response->getStatusCode() === 301) {
                    $this->get((string) $response->headers->get('Location'))->assertOk();
                } else {
                    $response->assertOk();
                }
            }
        }
    }
});

it('keeps a redirect inside the site for a path with empty segments', function (bool $prefixed, string $address, string $location) {
    prefixedAddressesSite($prefixed);
    Route::localized(fn () => Route::get('{any}', fn () => 'any')->where('any', '.*')->name('prefix.any'));
    Route::getRoutes()->refreshNameLookups();
    Route::getRoutes()->refreshActionLookups();

    $target = (string) $this->get($address)->assertStatus(301)->headers->get('Location');

    expect(parse_url($target, PHP_URL_HOST))->toBe(parse_url(url('/'), PHP_URL_HOST))
        ->and((string) parse_url($target, PHP_URL_PATH))->not->toStartWith('//')
        ->and($target)->toBe(url($location));
})->with([
    'prefix removed' => [false, '/ua///evil.com', '/evil.com'],
    'prefix added' => [true, '/a///evil.com', '/ua/a/evil.com'],
    'prefix replaced' => [true, '/uk///evil.com', '/ua/evil.com'],
    'a mailto: first segment, prefix removed' => [false, '/ua/mailto:x', '/mailto:x'],
    'a news: first segment, prefix removed' => [false, '/ua/news:x', '/news:x'],
    'a file: first segment, prefix removed' => [false, '/ua/file:/x', '/file:/x'],
]);

it('serves a request other than GET and HEAD at its own address, in the language that address names', function (bool $prefixed, string $method, string $address, string $code) {
    prefixedAddressesSite($prefixed);
    Route::localized(fn () => Route::match(['POST', 'PUT', 'DELETE'], 'prefix-post', fn () => 'posted:'.app(ContentLocales::class)->current()->code)->name('prefix.post'));
    Route::getRoutes()->refreshNameLookups();
    Route::getRoutes()->refreshActionLookups();

    $this->call($method, $address, ['field' => 'kept'])->assertOk()->assertSee('posted:'.$code);
})->with([
    'no prefix, the switch on' => [true, 'POST', '/prefix-post', 'uk'],
    'the code instead of the prefix' => [true, 'POST', '/uk/prefix-post', 'uk'],
    'the default prefix, the switch off' => [false, 'PUT', '/ua/prefix-post', 'uk'],
    'another language' => [true, 'DELETE', '/en/prefix-post', 'en'],
]);

it('redirects a HEAD request like a GET one', function () {
    prefixedAddressesSite(true);

    $this->call('HEAD', '/about')->assertStatus(301)->assertRedirect(url('/ua/about'));
});

it('keeps the page\'s language on Livewire\'s update requests under the default language\'s prefix', function () {
    prefixedAddressesSite(true);
    Livewire::component('prefix-locale-probe', PrefixLocaleProbeComponent::class);
    Route::localized(fn () => Route::get('prefix-probe', fn () => Blade::render('<livewire:prefix-locale-probe />'))->name('prefix.probe'));
    Route::getRoutes()->refreshNameLookups();
    Route::getRoutes()->refreshActionLookups();

    $page = $this->get('/ua/prefix-probe')->assertOk()->assertSee('probe:uk|uk|/ua/prefix-probe|0');

    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);

    // One test process serves every request: what a real update request starts without is dropped by hand.
    app()->forgetInstance(ContentLocales::class);
    app('livewire')->flushState();

    $this->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES),
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'bump', 'params' => []]],
        ]],
    ])->assertOk()->assertSee('probe:uk|uk|\/ua\/prefix-probe|1', escape: false);
});

it('links the admin and the sign-in pages to the home page with the default language\'s prefix', function () {
    seedRolesAndPermissions();
    prefixedAddressesSite(true);

    $this->get(route('login'))->assertOk()
        ->assertSee('href="'.url('/ua').'"', escape: false)
        ->assertDontSee('href="'.url('/').'"', escape: false);

    foreach (['card', 'split'] as $layout) {
        expect(Blade::render('<x-hata::layouts.auth.'.$layout.'>x</x-hata::layouts.auth.'.$layout.'>'))
            ->toContain('href="'.url('/ua').'"')
            ->not->toContain('href="'.url('/').'"');
    }

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create())
        ->get(route('admin.dashboard'))->assertOk()
        ->assertSee('href="'.url('/ua').'"', escape: false)
        ->assertSee('href="/ua"', escape: false)
        ->assertDontSee('href="'.url('/').'"', escape: false)
        ->assertDontSee('href="/"', escape: false);
});

it('shows in the record form the address with the prefix the record\'s language has', function (bool $prefixed, string $locale, string $expected) {
    seedRolesAndPermissions();
    prefixedAddressesSite($prefixed);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view', 'pages.edit'])->create());
    $entry = Entry::query()->where('locale', $locale)->firstOrFail();

    expect(Livewire::test('hata::admin.resources.edit', ['resource' => $entry->type, 'record' => $entry->id])->instance()->addressCard()['prefix'])
        ->toBe($expected);
})->with([
    'the default language, the switch off' => [false, 'uk', '/'],
    'the default language, the switch on' => [true, 'uk', '/ua/'],
    'another language' => [false, 'en', '/en/'],
]);

it('shows in the record form another language\'s prefix, not its code', function () {
    seedRolesAndPermissions();
    prefixedAddressesSite(false);
    app(SiteSettings::class)->put(['content_default_locale' => 'en']);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view', 'pages.edit'])->create());
    $entry = Entry::query()->where('locale', 'uk')->firstOrFail();

    expect(Livewire::test('hata::admin.resources.edit', ['resource' => $entry->type, 'record' => $entry->id])->instance()->addressCard()['prefix'])
        ->toBe('/ua/');
});

it('answers a switched-off language the same by its prefix and by its other spelling: 404, a preview for an editor', function (string $chosen, string $other) {
    seedRolesAndPermissions();
    prefixedAddressesSite(false);
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true, 'prefix' => 'en'], ['code' => 'uk', 'active' => false, 'prefix' => $chosen]],
        'content_default_locale' => 'en',
    ]);

    $this->get('/'.$chosen.'/about')->assertNotFound();
    $this->get('/'.$other.'/about')->assertStatus(301)->assertRedirect(url('/'.$chosen.'/about'));

    // signed in, with the session cookie LookUpContent looks for before the session starts
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view', 'pages.edit'])->create())
        ->withCookie((string) config('session.cookie'), 'a-session');

    $this->get('/'.$chosen.'/about')->assertOk()->assertSee('<html lang="uk"', escape: false);
    $this->get('/'.$other.'/about')->assertStatus(301)->assertRedirect(url('/'.$chosen.'/about'));
})->with([
    'the variant chosen' => ['ua', 'uk'],
    'the code chosen' => ['uk', 'ua'],
]);

it('serves the list of a type with a base under the default language\'s prefix', function () {
    prefixedAddressesSite(true);
    app(ContentTypes::class)->register(new ProductsType);
    Entry::factory()->published()->create(['type' => 'products', 'locale' => 'uk', 'title' => 'Чашка', 'slug' => 'mug', 'path' => 'mug']);

    $this->get('/ua/products')->assertOk()->assertSeeText('Чашка')->assertSee('href="'.url('/ua/products/mug').'"', escape: false);
    $this->get('/products?page=2')->assertStatus(301)->assertRedirect(url('/ua/products?page=2'));
    $this->get('/ua/products/mug')->assertOk()->assertSeeText('Чашка');
});
