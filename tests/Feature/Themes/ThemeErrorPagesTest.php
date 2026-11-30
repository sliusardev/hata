<?php

use App\Models\User;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeViews;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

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
        'an address no route takes' => ['/favicon.ico', 'uk'],
        'an address no route takes, in a language' => ['/en/favicon.ico', 'en'],
        'a language that is off' => ['/pl/no-such-page', 'uk'],
    ]);

    it('starts no session and sets no cookie for a guest, and adds no query', function () {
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
    })->with(['/admin/nope', '/admin/users/999999/edit', '/settings/nope', '/login/nope', '/media/nope', '/themes/full/nope.css']);

    it('leaves the admin path to Laravel\'s own page for a guest', function () {
        $this->get('/admin/nope')->assertNotFound()->assertDontSee('THEME full');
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
