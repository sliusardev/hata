<?php

use Hata\Support\Content\Fields\Text;
use Hata\Support\Content\Fields\Toggle;
use Hata\Themes\ThemeManifest;
use Hata\Themes\ThemeRepository;
use Illuminate\Support\Facades\File;

/**
 * A themes folder of its own for a test that needs manifests the shared fixtures do not have.
 *
 * @param  array<string, string>  $manifests  key => the PHP source of its theme.php
 */
function useThemesFolder(array $manifests): void
{
    $path = sys_get_temp_dir().'/hata-themes-'.getmypid().'-'.bin2hex(random_bytes(4));

    foreach ($manifests as $key => $source) {
        File::ensureDirectoryExists("{$path}/{$key}");
        File::put("{$path}/{$key}/theme.php", $source);
    }

    config(['hata.themes.path' => $path]);
    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));
}

it('reads every entry of a manifest', function () {
    $theme = app(ThemeRepository::class)->find('full');

    expect($theme)->toBeInstanceOf(ThemeManifest::class)
        ->and($theme->key)->toBe('full')
        ->and($theme->path)->toBe(dirname(__DIR__, 2).'/fixtures/themes/full')
        ->and($theme->name)->toBe('Full')
        ->and($theme->description)->toBe('Every manifest entry.')
        ->and($theme->version)->toBe('1.2.0')
        ->and($theme->author)->toBe('Studio')
        ->and($theme->screenshot)->toBe('screenshot.png')
        ->and($theme->class)->toBe('Themes\Full\Theme')
        ->and($theme->isBroken())->toBeFalse()
        ->and($theme->broken)->toBeNull()
        ->and($theme->templates)->toBe([
            'landing' => ['label' => 'Landing page', 'types' => ['pages']],
            'wide' => ['label' => 'Wide', 'types' => null],
            'gallery' => ['label' => 'Gallery', 'types' => ['posts']],
        ])
        ->and(array_map(fn ($field) => $field->name, $theme->settings))->toBe(['phone', 'footer_text', 'show_prices'])
        ->and($theme->setting('phone'))->toBeInstanceOf(Text::class)
        ->and($theme->setting('show_prices'))->toBeInstanceOf(Toggle::class)
        ->and($theme->setting('missing'))->toBeNull();
});

it('names a theme by its key when the manifest gives no name', function () {
    useThemesFolder(['plain' => '<?php return [];']);

    expect(app(ThemeRepository::class)->find('plain')->name)->toBe('plain');
});

it('reads a manifest with only a name', function () {
    $theme = app(ThemeRepository::class)->find('partial');

    expect($theme->name)->toBe('Partial')
        ->and($theme->isBroken())->toBeFalse()
        ->and($theme->description)->toBeNull()
        ->and($theme->class)->toBeNull()
        ->and($theme->templates)->toBe([])
        ->and($theme->settings)->toBe([]);
});

it('marks a theme whose manifest throws as broken without throwing', function () {
    $theme = app(ThemeRepository::class)->find('broken');

    expect($theme->isBroken())->toBeTrue()
        ->and($theme->broken)->toBe('The broken theme fails on purpose.')
        ->and($theme->name)->toBe('broken')
        ->and($theme->templates)->toBe([])
        ->and($theme->settings)->toBe([]);
});

it('finds nothing for what is not a theme key or has no manifest', function (string $key) {
    expect(app(ThemeRepository::class)->find($key))->toBeNull();
})->with(['Not-A-Key', '..', 'a/b', 'missing', '', 'full/', '-full']);

it('tells a theme key from anything else', function () {
    $themes = app(ThemeRepository::class);

    expect($themes->isKey('nyam'))->toBeTrue()
        ->and($themes->isKey('my-theme-2'))->toBeTrue()
        ->and($themes->isKey('Nyam'))->toBeFalse()
        ->and($themes->isKey('a--b'))->toBeFalse()
        ->and($themes->isKey("nyam\n"))->toBeFalse()
        ->and($themes->isKey(5))->toBeFalse()
        ->and($themes->isKey(null))->toBeFalse();
});

it('offers the templates meant for a type and those meant for every type', function () {
    $theme = app(ThemeRepository::class)->find('full');

    expect($theme->templatesFor('pages'))->toBe(['landing' => 'Landing page', 'wide' => 'Wide'])
        ->and($theme->templatesFor('posts'))->toBe(['wide' => 'Wide', 'gallery' => 'Gallery']);
});

it('lists the themes of the folder by name and skips folders that are not keys', function () {
    expect(array_map(fn (ThemeManifest $theme) => $theme->key, app(ThemeRepository::class)->all()))
        ->toBe(['broken', 'full', 'partial']);
});

it('lists no themes when the folder does not exist', function () {
    config(['hata.themes.path' => sys_get_temp_dir().'/hata-no-themes-'.getmypid()]);

    expect(app(ThemeRepository::class)->all())->toBe([]);
});

it('marks a manifest of the wrong shape as broken, naming the entry', function (string $source, string $reason) {
    useThemesFolder(['shape' => $source]);

    $theme = app(ThemeRepository::class)->find('shape');

    expect($theme->isBroken())->toBeTrue()
        ->and($theme->broken)->toContain($reason)
        ->and($theme->templates)->toBe([])
        ->and($theme->settings)->toBe([]);
})->with([
    'two settings of one name' => [
        '<?php return ["settings" => [Hata\Support\Content\Fields\Text::make("phone"), Hata\Support\Content\Fields\Toggle::make("phone")]];',
        'phone',
    ],
    'a template key that is not a key' => [
        '<?php return ["templates" => ["Bad Key" => ["label" => "Bad"]]];',
        'Bad Key',
    ],
    'a template without a label' => ['<?php return ["templates" => ["wide" => ["types" => ["pages"]]]];', 'wide'],
    'a template whose types are not a list of strings' => ['<?php return ["templates" => ["wide" => ["label" => "Wide", "types" => "pages"]]];', 'wide'],
    'a setting that is not a field' => ['<?php return ["settings" => ["phone"]];', 'settings'],
    'a class that is not a string' => ['<?php return ["class" => 5];', 'class'],
    'a name that is not a string' => ['<?php return ["name" => ["Nyam"]];', 'name'],
    'a manifest that is not an array' => ['<?php return "Nyam";', 'array'],
]);

it('keeps the other themes when one is broken', function () {
    useThemesFolder([
        'good' => '<?php return ["name" => "Good"];',
        'bad' => '<?php throw new Error("Bad manifest");',
    ]);

    $themes = app(ThemeRepository::class)->all();

    expect(array_map(fn (ThemeManifest $theme) => [$theme->key, $theme->broken], $themes))
        ->toBe([['bad', 'Bad manifest'], ['good', null]]);
});

it('drops what a manifest prints', function () {
    useThemesFolder(['loud' => '<?php echo "printed"; return ["name" => "Loud"];']);

    ob_start();
    $theme = app(ThemeRepository::class)->find('loud');
    $printed = ob_get_clean();

    expect($theme->name)->toBe('Loud')->and($printed)->toBe('');
});

it('reads a numeric template key as a key', function () {
    useThemesFolder(['years' => '<?php return ["templates" => ["2024" => ["label" => "Year"]]];']);

    $theme = app(ThemeRepository::class)->find('years');

    expect($theme->isBroken())->toBeFalse()
        ->and($theme->templates)->toBe(['2024' => ['label' => 'Year', 'types' => null]])
        ->and(array_map('strval', array_keys($theme->templatesFor('pages'))))->toBe(['2024']);
});

it('drops what a manifest prints into a buffer it leaves open', function () {
    useThemesFolder(['open' => '<?php ob_start(); echo "printed"; return ["name" => "Open"];']);

    $level = ob_get_level();
    ob_start();
    $theme = app(ThemeRepository::class)->find('open');
    $printed = ob_get_clean();

    expect($theme->name)->toBe('Open')
        ->and($printed)->toBe('')
        ->and(ob_get_level())->toBe($level);
});
