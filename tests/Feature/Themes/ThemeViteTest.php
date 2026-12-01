<?php

use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\File;

/**
 * A theme in a folder of its own with built copies of its entries, in use.
 *
 * @param  list<string>  $copies  files to put in its assets/build/
 */
function themeWithBuiltCopies(array $copies): void
{
    useThemesFolder(['shop' => "<?php return ['name' => 'Shop'];"]);

    foreach ($copies as $copy) {
        File::ensureDirectoryExists(config('hata.themes.path').'/shop/assets/build');
        File::put(config('hata.themes.path').'/shop/assets/build/'.$copy, '/* built */');
    }

    app(SiteSettings::class)->put(['theme' => 'shop']);
}

it('prints nothing without a theme in use', function () {
    $this->get('/')->assertOk();

    expect((string) theme_vite('resources/css/theme.css'))->toBe('');
});

it('falls back to the copies in assets/build when the site\'s build does not hold the entries', function () {
    themeWithBuiltCopies(['theme.css', 'theme.js']);

    $this->get('/')->assertOk();

    $tags = (string) theme_vite('resources/css/theme.css', 'resources/js/theme.js');

    expect($tags)->toContain('<link rel="stylesheet" href="'.e(theme_asset('build/theme.css')).'">')
        ->and($tags)->toContain('<script type="module" src="'.e(theme_asset('build/theme.js')).'"></script>');
});

it('leaves out an entry that has no built copy', function () {
    themeWithBuiltCopies(['theme.css']);

    $this->get('/')->assertOk();

    $tags = (string) theme_vite('resources/css/theme.css', 'resources/js/theme.js');

    expect($tags)->toContain('build/theme.css')->and($tags)->not->toContain('<script');
});
