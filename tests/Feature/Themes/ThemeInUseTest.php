<?php

use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ActiveTheme;
use Hata\Themes\ThemeRepository;
use Hata\Themes\Themes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Themes\WithCode\Greeting;

function chooseTheme(string $key): void
{
    app(SiteSettings::class)->put(['theme' => $key]);
}

/**
 * Whether anything of a theme was registered: the `theme` view or translation namespace.
 */
function themeNamespacesRegistered(): bool
{
    return array_key_exists('theme', View::getFinder()->getHints())
        || array_key_exists('theme', Lang::getLoader()->namespaces());
}

it('puts the chosen theme in use', function () {
    chooseTheme('with-code');

    $theme = app(Themes::class)->inUse();

    expect($theme)->toBeInstanceOf(ActiveTheme::class)
        ->and($theme->key())->toBe('with-code')
        ->and($theme->manifest()->name)->toBe('With code')
        ->and(app(Themes::class)->activeKey())->toBe('with-code')
        ->and(app(Themes::class)->current()?->key)->toBe('with-code')
        ->and(app(Themes::class)->brokenReason())->toBeNull()
        ->and(view()->exists('theme::entry'))->toBeTrue()
        ->and(class_exists(Greeting::class))->toBeTrue()
        ->and((new Greeting)->text())->toBe('Hello from the theme')
        ->and(function_exists('Themes\WithCode\shout'))->toBeTrue();
});

it('registers the theme translations', function () {
    chooseTheme('with-code');
    app(Themes::class)->inUse();

    expect(__('theme::words.hello', [], 'en'))->toBe('Hello from the theme')
        ->and(__('theme::words.hello', [], 'uk'))->toBe('Вітання від теми');
});

it('gives every theme view the theme in use', function () {
    chooseTheme('with-code');
    app(Themes::class)->inUse();

    expect(trim(view('theme::entry')->render()))->toBe('<p>with-code: Hello from the theme</p>');
});

it('boots the theme once however often it is asked for', function () {
    chooseTheme('with-code');

    app(Themes::class)->inUse();
    app(Themes::class)->inUse();
    app(Themes::class)->current();

    expect(app('themes.with-code.boots'))->toBe(1);
});

it('uses the built-in views when the theme fails to boot, logging it once', function () {
    Log::spy();
    chooseTheme('boot-fails');

    $themes = app(Themes::class);

    expect($themes->inUse())->toBeNull()
        ->and($themes->inUse())->toBeNull()
        ->and($themes->current())->toBeNull()
        ->and($themes->brokenReason())->toBe('The theme fails to boot on purpose.')
        ->and(view()->exists('theme::entry'))->toBeFalse();

    Log::shouldHaveReceived('warning')->once();
});

it('refuses a class that does not extend the theme base', function () {
    Log::spy();
    useThemesFolder(['odd' => '<?php return ["class" => stdClass::class];']);
    chooseTheme('odd');

    expect(app(Themes::class)->inUse())->toBeNull()
        ->and(app(Themes::class)->brokenReason())->toContain('Hata\Themes\Theme');

    Log::shouldHaveReceived('warning')->once();
});

it('puts nothing in use for a stored theme that cannot be used', function (?string $key, bool $logged) {
    Log::spy();

    if ($key !== null) {
        chooseTheme($key);
    }

    $themes = app(Themes::class);

    expect($themes->inUse())->toBeNull()
        ->and($themes->current())->toBeNull()
        ->and(themeNamespacesRegistered())->toBeFalse()
        ->and($themes->brokenReason() !== null)->toBe($logged);

    $logged
        ? Log::shouldHaveReceived('warning')->once()
        : Log::shouldNotHaveReceived('warning');
})->with([
    'a broken manifest' => ['broken', true],
    'a missing folder' => ['missing', true],
    'a value that is not a key' => ['Not-A-Key', false],
    'a path' => ['../themes', false],
    'no setting' => [null, false],
]);

it('answers the helpers without a theme', function () {
    expect(theme())->toBeNull()
        ->and(theme('phone'))->toBeNull()
        ->and(theme('phone', 'x'))->toBe('x')
        ->and(theme_asset('css/site.css'))->toBe('');
});

it('answers the helpers with a theme', function () {
    chooseTheme('with-code');

    expect(theme())->toBeInstanceOf(ActiveTheme::class)
        ->and(theme()->key())->toBe('with-code')
        ->and(theme('phone', 'x'))->toBe('x')
        ->and(theme_asset('css/site.css'))->toBe('/themes/with-code/css/site.css')
        ->and(theme_asset('/css/site.css'))->toBe('/themes/with-code/css/site.css');
});

it('runs no query to put the theme in use', function () {
    chooseTheme('with-code');
    app(SiteSettings::class)->stored();

    DB::enableQueryLog();
    app(Themes::class)->inUse();

    expect(DB::getQueryLog())->toBe([]);
});

it('replaces the namespaces of a theme put in use before', function () {
    useThemesFolder([
        'first' => '<?php return [];',
        'second' => '<?php return [];',
    ]);
    $root = config('hata.themes.path');
    file_put_contents("{$root}/first/entry.blade.php", 'first');
    file_put_contents("{$root}/second/entry.blade.php", 'second');

    $themes = app(Themes::class);
    $repository = app(ThemeRepository::class);

    expect($themes->use($repository->find('first')))->toBeTrue()
        ->and(view('theme::entry')->render())->toBe('first')
        ->and($themes->use($repository->find('second')))->toBeTrue()
        ->and(view('theme::entry')->render())->toBe('second')
        ->and(View::getFinder()->getHints()['theme'])->toHaveCount(1);
});
