<?php

use App\Models\User;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\Types\Blocks\TextBlock;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true], ['code' => 'pl', 'active' => false]],
        'content_default_locale' => 'uk',
    ]);
});

function themeForErrors(?string $key): void
{
    app(SiteSettings::class)->put(['theme' => $key]);
}

/**
 * How many queries a request makes.
 */
function queriesOfErrorRequest(Closure $request): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

describe('a theme with a 404 view', function () {
    beforeEach(fn () => themeForErrors('full'));

    it('draws a public 404 with the theme, in the language of the address', function (string $uri, string $lang) {
        $this->get($uri)->assertNotFound()
            ->assertSee('THEME full: 404')
            ->assertSee('<html lang="'.$lang.'">', escape: false);
    })->with([
        'a content miss' => ['/no-such-page', 'uk'],
        'a content miss in a language' => ['/en/no-such-page', 'en'],
        'a nested miss' => ['/about/no-such-page', 'uk'],
        'an address no route takes' => ['/wp-login.php', 'uk'],
        'an address no route takes, in a language' => ['/en/wp-login.php', 'en'],
        'a language that is off' => ['/pl/no-such-page', 'uk'],
    ]);

    it('starts no session and sets no cookie for a guest, and adds no query', function () {
        // with a block placed for every page and its type on: a theme whose 404 prints no position costs nothing
        app(ContentTypes::class)->register(new TextBlock);
        $block = Entry::factory()->published()->inLocale('uk')->create(['type' => 'text']);
        BlockPlacement::query()->create(['entry_group_id' => $block->entry_group_id, 'position' => 'footer']);

        $response = null;
        $themed = queriesOfErrorRequest(function () use (&$response): void {
            $response = $this->get('/no-such-page')->assertNotFound()->assertSee('THEME full: 404');
        });

        themeForErrors(null);
        $plain = queriesOfErrorRequest(fn () => $this->get('/no-such-page')->assertNotFound()->assertDontSee('THEME full'));

        expect($response->headers->getCookies())->toBe([])
            ->and($response->headers->has('Set-Cookie'))->toBeFalse()
            ->and($themed)->toBe($plain);
    });

    it('draws the 404 answered after the session too', function () {
        $this->withCookie((string) config('session.cookie'), 'a-session');

        $this->get('/en/no-such-page')->assertNotFound()
            ->assertSee('THEME full: 404')
            ->assertSee('<html lang="en">', escape: false);
    });

    it('leaves the admin, the settings and the sign-in pages to Laravel\'s own page', function (string $uri) {
        seedRolesAndPermissions();
        $this->actingAs(User::factory()->withRole('admin')->create())
            ->withCookie((string) config('session.cookie'), 'a-session');

        $this->get($uri)->assertNotFound()->assertDontSee('THEME full');
    })->with([
        '/admin/nope', '/admin/users/999999/edit', '/settings/nope', '/login/nope', '/user/nope', '/two-factor-challenge/x',
        '/dashboard/nope', '/media/nope', '/storage/foo.png', '/themes/full/nope.css', '/livewire-5d8e1895/nope',
    ]);

    it('leaves the admin path to Laravel\'s own page for a guest, without booting the theme', function () {
        $this->get('/admin/nope')->assertNotFound()->assertDontSee('THEME full');

        expect(array_key_exists('theme', View::getFinder()->getHints()))->toBeFalse()
            ->and(app(Themes::class)->using())->toBeNull();
    });

    it('leaves a missing static file and the build and vendor folders to Laravel\'s page, without booting the theme', function (string $uri) {
        $this->get($uri)->assertNotFound()->assertDontSee('THEME full');

        expect(app(Themes::class)->using())->toBeNull();
    })->with([
        '/favicon.ico', '/en/favicon.ico', '/css/old.css', '/js/app.JS', '/about/photo.webp', '/fonts/x.woff2',
        '/sitemap-old.xml', '/data.json', '/build/assets/app.css', '/vendor/hata/nope', '/build/nope',
    ]);

    it('boots the theme for a public miss', function () {
        $this->get('/no-such-page')->assertNotFound();

        expect(app(Themes::class)->using()?->key())->toBe('full');
    });

    it('leaves a module\'s own route outside Route::localized() to Laravel, and draws one inside it', function () {
        Route::get('module-private/{id}', fn () => abort(404));
        Route::localized(fn () => Route::get('module-public/{id}', fn () => abort(404, 'No query results for model [App\\Models\\Secret] 7')));

        $this->get('/module-private/1')->assertNotFound()->assertDontSee('THEME full');
        $this->get('/module-public/1')->assertNotFound()->assertSee('THEME full: 404')->assertDontSee('Secret');
    });

    it('keeps the language SetContentLocale chose when the 404 comes after it', function () {
        seedRolesAndPermissions();
        $this->actingAs(User::factory()->withRole('editor')->create())
            ->withCookie((string) config('session.cookie'), 'a-session');

        // pl is off: an editor's request for a record address in it passes the middleware as a preview, then misses
        $this->get('/pl/no-such-page')->assertNotFound()
            ->assertSee('THEME full: 404')
            ->assertSee('<html lang="pl">', escape: false);
    });

    it('leaves a request that expects JSON to Laravel', function () {
        $this->getJson('/no-such-page')->assertNotFound()->assertJsonStructure(['message'])->assertDontSee('THEME full');
    });

    it('has no view for another status, which Laravel draws', function () {
        expect(app(ThemeViews::class)->error(404))->toBe('theme::errors.404')
            ->and(app(ThemeViews::class)->error(500))->toBeNull();
    });
});

it('leaves the 404 to Laravel with a theme that has no 404 view, and with no theme', function (?string $theme) {
    themeForErrors($theme);

    $this->get('/no-such-page')->assertNotFound()->assertDontSee('THEME');

    expect(app(ThemeViews::class)->error(404))->toBeNull();
})->with(['partial' => 'partial', 'no theme' => null]);

it('answers with Laravel\'s own 404 when the theme\'s 404 view throws, logged once', function () {
    useThemesFolder(['fails' => "<?php\n\nreturn ['name' => 'Fails'];\n"]);
    File::ensureDirectoryExists(config('hata.themes.path').'/fails/errors');
    File::put(config('hata.themes.path').'/fails/errors/404.blade.php', "<p>THEME fails</p>\n@include('theme::partials.missing')\n");
    themeForErrors('fails');
    Log::spy();

    $this->get('/no-such-page')->assertNotFound()->assertDontSee('THEME fails')->assertSee('Not Found');

    Log::shouldHaveReceived('warning')->once();
});

describe('a server error', function () {
    beforeEach(function () {
        useThemesFolder(['with500' => "<?php\n\nreturn ['name' => 'With 500'];\n"]);
        File::ensureDirectoryExists(config('hata.themes.path').'/with500/errors');
        File::put(config('hata.themes.path').'/with500/errors/500.blade.php', "<p>THEME with500: {{ \$status }} [{{ \$message }}]</p>\n");
        themeForErrors('with500');
        Route::localized(fn () => Route::get('boom', fn () => throw new RuntimeException('The secret went wrong')));
        Route::get('module-boom', fn () => throw new RuntimeException('The secret went wrong'));
    });

    it('is drawn with the theme\'s 500 page while debug is off, the exception still reported', function () {
        config(['app.debug' => false]);
        $reported = [];
        app(ExceptionHandler::class)->reportable(function (RuntimeException $e) use (&$reported): void {
            $reported[] = $e->getMessage();
        });

        $this->get('/boom')->assertStatus(500)->assertSee('THEME with500: 500 []')->assertDontSee('secret');
        $this->get('/en/boom')->assertStatus(500)->assertSee('THEME with500: 500 []');

        expect($reported)->toBe(['The secret went wrong', 'The secret went wrong']);
    });

    it('is Laravel\'s page while debug is on, and outside the public routes', function () {
        config(['app.debug' => true]);
        $this->get('/boom')->assertStatus(500)->assertDontSee('THEME with500')->assertSee('The secret went wrong');

        config(['app.debug' => false]);
        $this->get('/module-boom')->assertStatus(500)->assertDontSee('THEME with500');
        $this->postJson('/boom')->assertStatus(405);
        $this->getJson('/boom')->assertStatus(500)->assertDontSee('THEME with500');
    });

    it('leaves what Laravel answers in its own way to Laravel', function () {
        config(['app.debug' => false]);
        Route::localized(fn () => Route::get('needs-login', fn () => throw new AuthenticationException));
        Route::localized(fn () => Route::get('model-miss', fn () => throw (new ModelNotFoundException)->setModel(User::class)));

        $this->get('/needs-login')->assertRedirect(route('login'));
        $this->get('/model-miss')->assertNotFound()->assertDontSee('THEME with500');
    });
});
