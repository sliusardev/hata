<?php

use Hata\Models\Entry;
use Hata\Rules\ResourceSlug;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ReservedSlugs;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeAssetPaths;
use Hata\Themes\ThemeRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

function fullThemeCss(): string
{
    return dirname(__DIR__, 2).'/fixtures/themes/full/assets/css/site.css';
}

/**
 * A public folder of its own for `hata:themes-link`, removed after the test.
 */
function useTemporaryPublicPath(): string
{
    $path = sys_get_temp_dir().'/hata-public-'.getmypid().'-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($path);
    app()->usePublicPath($path);
    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));

    return $path;
}

/**
 * A themes folder of its own with these themes, each with a clean `assets/css/site.css`, and a theme without assets
 * (`bare`); returns the folder.
 *
 * @param  list<string>  $keys
 */
function cleanThemes(array $keys): string
{
    useThemesFolder([...array_fill_keys($keys, '<?php return [];'), 'bare' => '<?php return [];']);
    $path = config('hata.themes.path');

    foreach ($keys as $key) {
        File::ensureDirectoryExists("{$path}/{$key}/assets/css");
        File::put("{$path}/{$key}/assets/css/site.css", 'body {}');
    }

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
        // a site reads them as it boots
        app(SiteSettings::class)->stored();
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

    it('serves no PHP-like file', function (string $name) {
        $themes = cleanThemes(['clean']);
        File::put("{$themes}/clean/assets/{$name}", '<?php');

        $this->get('/themes/clean/'.rawurlencode($name))->assertNotFound();
    })->with([
        'x.php5', 'x.php7', 'x.PHPS', 'x.pht', 'x.Phtml', 'x.phar',
        'a php part before the extension' => 'x.php.png',
        'a php part in the middle' => 'x.PHP5.min.css',
        'a trailing dot' => 'x.css.',
        'a trailing space' => 'x.css ',
        'x.shtml', 'x.cgi', 'x.pl', 'x.asp', 'x.ASPX', 'x.jsp',
    ]);

    it('serves a file whose middle part only looks like a server-executed extension', function () {
        $themes = cleanThemes(['clean']);
        File::put("{$themes}/clean/assets/bootstrap-datepicker.pl.min.js", 'js');
        File::put("{$themes}/clean/assets/messages.pl.json", '{}');

        $this->get('/themes/clean/bootstrap-datepicker.pl.min.js')->assertOk();
        $this->get('/themes/clean/messages.pl.json')->assertOk();
        expect(ThemeAssetPaths::unsafeEntry(realpath("{$themes}/clean/assets")))->toBeNull();
    });

    it('serves a file whose name only starts like PHP', function () {
        $themes = cleanThemes(['clean']);
        File::put("{$themes}/clean/assets/php.svg", '<svg/>');
        File::put("{$themes}/clean/assets/php-logo.png", 'png');

        $this->get('/themes/clean/php.svg')->assertOk();
        $this->get('/themes/clean/php-logo.png')->assertOk();
    });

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

describe('hata:themes-link', function () {
    it('links each clean theme that has assets, once', function () {
        $public = useTemporaryPublicPath();
        $themes = cleanThemes(['clean']);

        $this->artisan('hata:themes-link')
            ->expectsOutputToContain('clean: linked')
            ->assertSuccessful();

        expect(is_link("{$public}/themes/clean"))->toBeTrue()
            ->and(readlink("{$public}/themes/clean"))->toBe("{$themes}/clean/assets")
            ->and(file_exists("{$public}/themes/bare"))->toBeFalse();

        $this->artisan('hata:themes-link')
            ->expectsOutputToContain('clean: the link already exists')
            ->assertSuccessful();
    });

    it('refuses to link assets holding a dot file or PHP, and the route still serves the theme', function () {
        $public = useTemporaryPublicPath();

        $this->artisan('hata:themes-link')
            ->expectsOutputToContain('full: not linked')
            ->assertSuccessful();

        expect(file_exists("{$public}/themes/full"))->toBeFalse();

        $this->get('/themes/full/css/site.css')->assertOk();
    });

    it('refuses to link assets the web server could run or expose', function (string $name, ?string $target) {
        $public = useTemporaryPublicPath();
        $themes = cleanThemes(['clean']);
        File::put("{$themes}/clean/secret.txt", 'secret');

        if ($target === null) {
            File::ensureDirectoryExists(dirname("{$themes}/clean/assets/{$name}"));
            File::put("{$themes}/clean/assets/{$name}", 'x');
        } else {
            symlink(str_replace('{theme}', "{$themes}/clean", $target), "{$themes}/clean/assets/{$name}");
        }

        $this->artisan('hata:themes-link')
            ->expectsOutputToContain('clean: not linked')
            ->assertSuccessful();

        expect(file_exists("{$public}/themes/clean"))->toBeFalse();
    })->with([
        'php5' => ['old.php5', null],
        'phps' => ['source.PHPS', null],
        'pht' => ['x.pht', null],
        'a php part before the extension' => ['x.php.png', null],
        'a trailing dot' => ['x.css.', null],
        'server-side includes' => ['page.shtml', null],
        'cgi' => ['run.cgi', null],
        'dot folder' => ['.git/config', null],
        'link outside' => ['out.txt', '{theme}/secret.txt'],
        'dangling link' => ['gone.css', '{theme}/nothing.css'],
    ]);

    it('removes the link of a theme that is no longer clean', function () {
        $public = useTemporaryPublicPath();
        $themes = cleanThemes(['clean']);
        $this->artisan('hata:themes-link')->assertSuccessful();
        File::put("{$themes}/clean/assets/run.php", '<?php');

        $this->artisan('hata:themes-link')
            ->expectsOutputToContain('clean: not linked')
            ->assertSuccessful();

        expect(file_exists("{$public}/themes/clean"))->toBeFalse();
    });

    it('treats an assets folder that is a link as the theme\'s assets', function () {
        $public = useTemporaryPublicPath();
        $themes = cleanThemes(['clean']);
        File::moveDirectory("{$themes}/clean/assets", "{$themes}/clean/built");
        symlink("{$themes}/clean/built", "{$themes}/clean/assets");

        $this->artisan('hata:themes-link')->expectsOutputToContain('clean: linked')->assertSuccessful();
        $this->get('/themes/clean/css/site.css')->assertOk();
    });

    it('removes a link whose theme is gone and leaves real folders alone', function () {
        $public = useTemporaryPublicPath();
        File::ensureDirectoryExists("{$public}/themes/own");
        File::put("{$public}/themes/own/file.css", 'kept');
        symlink(sys_get_temp_dir().'/hata-no-such-theme-'.bin2hex(random_bytes(4)), "{$public}/themes/gone");

        $this->artisan('hata:themes-link')
            ->expectsOutputToContain('gone: removed the link, the theme is gone')
            ->assertSuccessful();

        expect(is_link("{$public}/themes/gone"))->toBeFalse()
            ->and(file_get_contents("{$public}/themes/own/file.css"))->toBe('kept');
    });

    it('leaves a real folder in place of a theme link alone', function () {
        $public = useTemporaryPublicPath();
        cleanThemes(['clean']);
        File::ensureDirectoryExists("{$public}/themes/clean");

        $this->artisan('hata:themes-link')
            ->expectsOutputToContain('clean: public/themes/clean exists and is not a link')
            ->assertSuccessful();

        expect(is_dir("{$public}/themes/clean"))->toBeTrue()
            ->and(is_link("{$public}/themes/clean"))->toBeFalse();
    });

    it('removes the links with --remove, never a real folder', function () {
        $public = useTemporaryPublicPath();
        cleanThemes(['clean']);
        $this->artisan('hata:themes-link')->assertSuccessful();
        File::ensureDirectoryExists("{$public}/themes/own");

        $this->artisan('hata:themes-link --remove')
            ->expectsOutputToContain('clean: removed the link')
            ->assertSuccessful();

        expect(file_exists("{$public}/themes/clean"))->toBeFalse()
            ->and(is_dir("{$public}/themes/own"))->toBeTrue();
    });
});

it('reserves themes as the first segment of a page address', function () {
    $rule = new ResourceSlug(app(ContentTypes::class)->get('pages'), new Entry(['type' => 'pages', 'locale' => 'en']));

    expect(app(ReservedSlugs::class)->contains('themes'))->toBeTrue()
        ->and(Validator::make(['slug' => 'themes'], ['slug' => [$rule]])->errors()->get('slug'))
        ->toBe([__('hata::resources.form.slug.reserved')]);
});
