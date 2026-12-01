<?php

use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ActiveTheme;
use Hata\Themes\ThemeRepository;
use Hata\Themes\Themes;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
        ->and(theme_asset('css/site.css'))->toBe(url('/themes/with-code/css/site.css'))
        ->and(theme_asset('/css/site.css'))->toBe(url('/themes/with-code/css/site.css'));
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

it('never reads a failed theme\'s translations', function () {
    chooseTheme('boot-fails');

    expect(app(Themes::class)->inUse())->toBeNull()
        ->and(__('theme::words.hello', [], 'en'))->toBe('theme::words.hello')
        ->and(Lang::getLoader()->namespaces()['theme'])->toBe(Themes::INERT_LANG_PATH)
        ->and(is_dir(Themes::INERT_LANG_PATH))->toBeFalse();
});

it('logs a broken theme once a day, not once a request', function () {
    Log::spy();
    chooseTheme('boot-fails');

    app(Themes::class)->inUse();
    app()->forgetScopedInstances();
    app(Themes::class)->inUse();
    app()->forgetScopedInstances();

    expect(app(Themes::class)->brokenReason())->toBe('The theme fails to boot on purpose.');
    Log::shouldHaveReceived('warning')->once();

    $this->travel(25)->hours();
    app()->forgetScopedInstances();
    app(Themes::class)->inUse();

    Log::shouldHaveReceived('warning')->twice();
});

it('costs a broken theme one cache read per request and no write once it is recorded', function () {
    Log::spy();
    chooseTheme('boot-fails');
    $writes = [];
    $reads = [];
    Event::listen(KeyWritten::class, function (KeyWritten $event) use (&$writes): void {
        str_starts_with($event->key, 'hata.theme') && $writes[] = $event->key;
    });
    Event::listen(RetrievingKey::class, function (RetrievingKey $event) use (&$reads): void {
        str_starts_with($event->key, 'hata.theme') && $reads[] = $event->key;
    });

    $this->get('/')->assertOk();
    expect($writes)->toBe([Themes::FAILURE_CACHE_PREFIX.'boot-fails']);

    $writes = [];
    $reads = [];
    $this->get('/')->assertOk();

    expect($writes)->toBe([])
        ->and($reads)->toBe([Themes::FAILURE_CACHE_PREFIX.'boot-fails']);
    Log::shouldHaveReceived('warning')->once();
});

it('refuses code in a theme whose key starts with a digit', function (string $code) {
    Log::spy();
    useThemesFolder(['2024' => $code === 'class' ? '<?php return ["class" => "Themes\\\\Y2024\\\\Theme"];' : '<?php return [];']);

    if ($code === 'src') {
        mkdir(config('hata.themes.path').'/2024/src');
    }

    chooseTheme('2024');

    expect(app(Themes::class)->inUse())->toBeNull()
        ->and(app(Themes::class)->brokenReason())->toContain('needs a key that starts with a letter')
        ->and(themeNamespacesRegistered())->toBeFalse();
})->with(['class', 'src']);

it('uses a theme of templates only whose key starts with a digit', function () {
    useThemesFolder(['2024' => '<?php return [];']);
    chooseTheme('2024');

    expect(app(Themes::class)->inUse()?->key())->toBe('2024');
});

it('lets a view call the public methods of the theme\'s own class through $theme', function () {
    chooseTheme('with-code');

    $theme = app(Themes::class)->inUse();

    expect($theme->greeting('Olena'))->toBe('Hello, Olena, from with-code')
        ->and(Blade::render("{{ theme()->greeting('Ira') }}"))->toBe('Hello, Ira, from with-code')
        ->and(fn () => $theme->secret())->toThrow(BadMethodCallException::class, 'The theme "with-code" has no method secret().')
        ->and(fn () => $theme->missing())->toThrow(BadMethodCallException::class);
});

it('refuses a method call on a theme without a class of its own', function () {
    chooseTheme('partial');

    expect(fn () => app(Themes::class)->inUse()->greeting('Olena'))
        ->toThrow(BadMethodCallException::class, 'The theme "partial" has no method greeting().');
});

it('draws a theme\'s anonymous Blade components as <x-theme::name>', function () {
    chooseTheme('with-code');
    app(Themes::class)->inUse();

    expect(trim(Blade::render('<x-theme::badge tone="new" class="wide">Fresh</x-theme::badge>')))
        ->toBe('<span class="badge badge--new wide">Fresh</span>');
});
