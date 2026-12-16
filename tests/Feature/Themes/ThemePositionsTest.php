<?php

use Hata\Models\BlockPlacement;
use Hata\Themes\ThemeRepository;
use Hata\Themes\ThemeTexts;
use Illuminate\Support\Facades\File;

it('reads the positions a manifest declares, in their order', function () {
    $theme = app(ThemeRepository::class)->find('full');

    expect($theme->isBroken())->toBeFalse()
        ->and($theme->positions)->toBe(['header' => 'Header', 'sidebar' => 'Sidebar', 'footer' => 'Footer']);
});

it('gives a theme without positions none', function () {
    useThemesFolder(['plain' => '<?php return ["name" => "Plain"];']);

    $theme = app(ThemeRepository::class)->find('plain');

    expect($theme->isBroken())->toBeFalse()
        ->and($theme->positions)->toBe([])
        ->and($theme->positionLabels())->toBe([]);
});

it('reads a numeric position key as a key and accepts a key of the longest length', function () {
    $long = str_repeat('a', BlockPlacement::POSITION_MAX);

    useThemesFolder(['numbers' => "<?php return ['positions' => ['2024' => 'Year', '{$long}' => 'Long']];"]);

    expect(app(ThemeRepository::class)->find('numbers')->positions)->toBe(['2024' => 'Year', $long => 'Long']);
});

it('accepts a position key written with an underscore, as a PHP array key often is', function () {
    useThemesFolder(['under' => "<?php return ['positions' => ['home_text' => 'Home text', 'home-hero' => 'Hero']];"]);

    $theme = app(ThemeRepository::class)->find('under');

    expect($theme->isBroken())->toBeFalse()
        ->and($theme->positions)->toBe(['home_text' => 'Home text', 'home-hero' => 'Hero']);
});

it('reads a position written as an array, with the menu depth the theme draws there', function () {
    useThemesFolder(['depths' => '<?php return ["positions" => ["header" => ["label" => "Header", "menuDepth" => 2], "footer" => ["label" => "Footer"], "aside" => "Aside"]];']);

    $theme = app(ThemeRepository::class)->find('depths');

    expect($theme->isBroken())->toBeFalse()
        ->and($theme->positions)->toBe(['header' => 'Header', 'footer' => 'Footer', 'aside' => 'Aside'])
        ->and($theme->positionMenuDepths)->toBe(['header' => 2])
        ->and($theme->menuDepthOf('header'))->toBe(2)
        ->and($theme->menuDepthOf('footer'))->toBeNull()
        ->and($theme->menuDepthOf('nowhere'))->toBeNull();
});

it('marks a manifest with wrong positions as broken, naming the entry', function (string $source, string $reason) {
    useThemesFolder(['shape' => $source]);

    $theme = app(ThemeRepository::class)->find('shape');

    expect($theme->isBroken())->toBeTrue()
        ->and($theme->broken)->toBe($reason)
        ->and($theme->positions)->toBe([]);
})->with([
    'positions that are not an array' => [
        '<?php return ["positions" => "header"];',
        '"positions" must be a map of key => label.',
    ],
    'positions written as a list' => [
        '<?php return ["positions" => ["header", "footer"]];',
        '"positions" must be a map of key => label.',
    ],
    'a key that is not a key' => [
        '<?php return ["positions" => ["Main Header" => "Header"]];',
        'positions: "Main Header" is not a key (lowercase letters, digits, hyphens and underscores).',
    ],
    'a key longer than 64 characters' => [
        '<?php return ["positions" => ["'.str_repeat('a', 65).'" => "Long"]];',
        'positions: "'.str_repeat('a', 65).'" is longer than 64 characters.',
    ],
    'a label that is not a string' => [
        '<?php return ["positions" => ["header" => 12]];',
        'positions: "header" needs a label string.',
    ],
    'an array without a label' => [
        '<?php return ["positions" => ["header" => ["menuDepth" => 2]]];',
        'positions: "header" needs a label string.',
    ],
    'a menu depth below one' => [
        '<?php return ["positions" => ["header" => ["label" => "Header", "menuDepth" => 0]]];',
        'positions: the "menuDepth" of "header" must be a whole number of 1 or more.',
    ],
    'a menu depth that is not a number' => [
        '<?php return ["positions" => ["header" => ["label" => "Header", "menuDepth" => "2"]]];',
        'positions: the "menuDepth" of "header" must be a whole number of 1 or more.',
    ],
    'an unknown entry' => [
        '<?php return ["positions" => ["header" => ["label" => "Header", "depth" => 2]]];',
        'positions: "header" has an unknown entry "depth" (it takes "label" and "menuDepth").',
    ],
    'an empty label' => [
        '<?php return ["positions" => ["header" => " "]];',
        'positions: "header" needs a label string.',
    ],
]);

it('translates the labels from the theme\'s own lang files, leaving literals as written', function () {
    useThemesFolder(['nyam' => '<?php return ["positions" => ["header" => "theme::positions.header", "footer" => "Footer", "aside" => "theme::positions.missing"]];']);
    $root = config('hata.themes.path');
    File::ensureDirectoryExists("{$root}/nyam/lang/uk");
    File::put("{$root}/nyam/lang/uk/positions.php", "<?php\n\nreturn ['header' => 'Шапка'];\n");
    app()->setLocale('uk');

    $theme = app(ThemeRepository::class)->find('nyam');
    $texts = new ThemeTexts;

    expect($theme->positionLabels($texts))->toBe(['header' => 'Шапка', 'footer' => 'Footer', 'aside' => 'theme::positions.missing'])
        ->and($theme->positions['header'])->toBe('theme::positions.header');
});
