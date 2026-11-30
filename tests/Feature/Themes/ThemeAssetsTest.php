<?php

use Hata\Rules\EntrySlug;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ReservedSlugs;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

function fullThemeCss(): string
{
    return dirname(__DIR__, 2).'/fixtures/themes/full/assets/css/site.css';
}

/**
 * A public folder of its own for `themes:link`, removed after the test.
 */
function useTemporaryPublicPath(): string
{
    $path = sys_get_temp_dir().'/hata-public-'.getmypid().'-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($path);
    app()->usePublicPath($path);
    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));

    return $path;
}

describe('the asset route', function () {
    it('serves a file of the theme with its type, nosniff and a week of caching for the current version', function () {
        $mtime = filemtime(fullThemeCss());

        $response = $this->get('/themes/full/css/site.css?v='.$mtime);

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Last-Modified', gmdate('D, d M Y H:i:s', $mtime).' GMT')
            ->assertHeaderMissing('Set-Cookie');

        expect($response->headers->getCacheControlDirective('max-age'))->toBe('604800')
            ->and($response->headers->hasCacheControlDirective('public'))->toBeTrue()
            ->and($response->baseResponse->getFile()->getContent())->toBe(file_get_contents(fullThemeCss()));
    });

    it('asks to revalidate a stale or missing version', function (string $query) {
        $response = $this->get('/themes/full/css/site.css'.$query)->assertOk();

        expect($response->headers->hasCacheControlDirective('no-cache'))->toBeTrue()
            ->and($response->headers->hasCacheControlDirective('max-age'))->toBeFalse();
    })->with(['wrong version' => '?v=1', 'no version' => '']);

    it('answers 304 to a request that already holds the file', function () {
        $lastModified = $this->get('/themes/full/css/site.css')->headers->get('Last-Modified');

        $this->get('/themes/full/css/site.css', ['If-Modified-Since' => $lastModified])
            ->assertStatus(304)
            ->assertHeaderMissing('Set-Cookie');
    });

    it('gives an image its type and an inactive theme is served too', function () {
        expect(app(SiteSettings::class)->stored()['theme'] ?? null)->toBeNull();

        $this->get('/themes/full/screenshot.png')->assertOk()->assertHeader('Content-Type', 'image/png');
    });

    it('starts no session and runs no query', function () {
        DB::enableQueryLog();

        $this->get('/themes/full/css/site.css')->assertOk()->assertHeaderMissing('Set-Cookie');

        expect(DB::getQueryLog())->toBe([]);
    });

    it('serves nothing outside assets, no dot file and no PHP', function (string $uri) {
        $this->get($uri)->assertNotFound();
    })->with([
        'parent' => '/themes/full/../theme.php',
        'encoded parent' => '/themes/full/%2e%2e/theme.php',
        'parent inside' => '/themes/full/css/../../theme.php',
        'dot file' => '/themes/full/.hidden',
        'php' => '/themes/full/evil.php',
        'php, other case' => '/themes/full/EVIL.PHP',
        'directory' => '/themes/full/css',
        'missing file' => '/themes/full/css/missing.css',
        'unknown theme' => '/themes/nope/css/site.css',
        'not a key' => '/themes/Not-A-Key/theme.php',
        'null byte' => '/themes/full/css/site.css%00.png',
    ]);

    it('serves nothing through a link that leaves assets or hides a forbidden file', function (string $link, string $target) {
        useThemesFolder(['linked' => '<?php return [];']);
        $theme = config('hata.themes.path').'/linked';
        File::ensureDirectoryExists("{$theme}/assets");
        File::put("{$theme}/secret.txt", 'secret');
        File::put("{$theme}/assets/inner.php", '<?php');
        File::put("{$theme}/assets/.inner", 'secret');
        symlink(str_replace('{theme}', $theme, $target), "{$theme}/assets/{$link}");

        $this->get("/themes/linked/{$link}")->assertNotFound();
    })->with([
        'outside' => ['out.txt', '{theme}/secret.txt'],
        'folder outside' => ['up', '{theme}'],
        'to a php file' => ['inner.css', '{theme}/assets/inner.php'],
        'to a dot file' => ['inner.txt', '{theme}/assets/.inner'],
    ]);

    it('serves nothing of a broken theme', function () {
        useThemesFolder(['bad' => '<?php throw new RuntimeException("no");']);
        File::ensureDirectoryExists(config('hata.themes.path').'/bad/assets');
        File::put(config('hata.themes.path').'/bad/assets/site.css', 'body {}');

        $this->get('/themes/bad/site.css')->assertNotFound();
    });

    it('serves nothing of a deleted theme', function () {
        useThemesFolder(['gone' => '<?php return [];']);
        File::ensureDirectoryExists(config('hata.themes.path').'/gone/assets');
        File::put(config('hata.themes.path').'/gone/assets/site.css', 'body {}');
        $this->get('/themes/gone/site.css')->assertOk();

        File::deleteDirectory(config('hata.themes.path').'/gone');
        app()->forgetInstance(ThemeRepository::class);

        $this->get('/themes/gone/site.css')->assertNotFound();
    });
});

describe('the asset address', function () {
    it('carries the file time as its version', function () {
        app(SiteSettings::class)->put(['theme' => 'full']);

        expect(theme_asset('css/site.css'))->toBe(url('/themes/full/css/site.css').'?v='.filemtime(fullThemeCss()))
            ->and(theme_asset('/css/site.css'))->toEndWith('/themes/full/css/site.css?v='.filemtime(fullThemeCss()));
    });

    it('has no version for a missing file', function () {
        app(SiteSettings::class)->put(['theme' => 'full']);

        expect(theme_asset('css/missing.css'))->toBe(url('/themes/full/css/missing.css'));
    });

    it('is empty without a theme', function () {
        expect(theme_asset('css/site.css'))->toBe('');
    });
});

describe('themes:link', function () {
    it('links each theme that has assets, once', function () {
        $public = useTemporaryPublicPath();

        $this->artisan('themes:link')
            ->expectsOutputToContain('full: linked')
            ->assertSuccessful();

        expect(is_link("{$public}/themes/full"))->toBeTrue()
            ->and(readlink("{$public}/themes/full"))->toBe(dirname(__DIR__, 2).'/fixtures/themes/full/assets')
            ->and(file_exists("{$public}/themes/partial"))->toBeFalse()
            ->and(file_exists("{$public}/themes/broken"))->toBeFalse();

        $this->artisan('themes:link')
            ->expectsOutputToContain('full: the link already exists')
            ->assertSuccessful();
    });

    it('removes a link whose theme is gone and leaves real folders alone', function () {
        $public = useTemporaryPublicPath();
        File::ensureDirectoryExists("{$public}/themes/own");
        File::put("{$public}/themes/own/file.css", 'kept');
        symlink(sys_get_temp_dir().'/hata-no-such-theme-'.bin2hex(random_bytes(4)), "{$public}/themes/gone");

        $this->artisan('themes:link')
            ->expectsOutputToContain('gone: removed the link, the theme is gone')
            ->assertSuccessful();

        expect(is_link("{$public}/themes/gone"))->toBeFalse()
            ->and(file_get_contents("{$public}/themes/own/file.css"))->toBe('kept');
    });

    it('leaves a real folder in place of a theme link alone', function () {
        $public = useTemporaryPublicPath();
        File::ensureDirectoryExists("{$public}/themes/full");

        $this->artisan('themes:link')
            ->expectsOutputToContain('full: public/themes/full exists and is not a link')
            ->assertSuccessful();

        expect(is_dir("{$public}/themes/full"))->toBeTrue()
            ->and(is_link("{$public}/themes/full"))->toBeFalse();
    });

    it('removes the links with --remove, never a real folder', function () {
        $public = useTemporaryPublicPath();
        $this->artisan('themes:link')->assertSuccessful();
        File::ensureDirectoryExists("{$public}/themes/own");

        $this->artisan('themes:link --remove')
            ->expectsOutputToContain('full: removed the link')
            ->assertSuccessful();

        expect(file_exists("{$public}/themes/full"))->toBeFalse()
            ->and(is_dir("{$public}/themes/own"))->toBeTrue();
    });
});

it('reserves themes as the first segment of a page address', function () {
    $rule = new EntrySlug(app(ContentTypes::class)->get('pages'), 'en');

    expect(app(ReservedSlugs::class)->contains('themes'))->toBeTrue()
        ->and(Validator::make(['slug' => 'themes'], ['slug' => [$rule]])->errors()->get('slug'))
        ->toBe([__('hata::content.slug.reserved')]);
});
