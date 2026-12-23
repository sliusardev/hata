<?php

use App\Models\User;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    seedRolesAndPermissions();
    User::factory()->withRole('super-admin')->create(['email' => 'chief@example.com', 'password' => Hash::make('password')]);
});

it('signs in on each layout, by the keyboard', function (string $layout) {
    app(SiteSettings::class)->put(['auth_layout' => $layout]);

    visit('/login')->assertNoJavaScriptErrors()
        ->fill('input[name="email"]', 'chief@example.com')
        ->fill('input[name="password"]', 'password')
        ->keys('input[name="password"]', 'Enter')
        ->assertPathBeginsWith('/admin');
})->with(['simple', 'card', 'split']);

it('shows the form alone on a phone in the split layout', function () {
    app(SiteSettings::class)->put(['auth_layout' => 'split']);

    visit('/login')->assertVisible('[data-test="auth-aside"]')
        ->resize(390, 800)
        ->assertMissing('[data-test="auth-aside"]')
        ->assertVisible('[data-test="login-button"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
});

it('keeps the form whole in a theme whose CSS styles bare elements, and takes the accent of the theme', function () {
    $style = '(selector => { const s = getComputedStyle(document.querySelector(selector)); return [s.padding, s.height, s.fontSize, s.display].join(" "); })';
    $input = $style.'(\'input[name="email"]\')';
    $plain = visit('/login')->script($input);

    useThemesFolder(['loud' => "<?php\n\nreturn ['name' => 'Loud'];\n"]);
    File::put(config('hata.themes.path').'/loud/auth.blade.php', <<<'BLADE'
        <!DOCTYPE html>
        <html data-hata-light>
            <head>
                @hataAuthHead
                <style>@layer site { input, button { padding: 40px; height: 200px; font-size: 40px; display: none; } .frame { padding: 48px; --color-accent: rgb(1, 2, 3); } }</style>
            </head>
            <body><main class="frame">{{ $slot }}</main>@hataAuthScripts</body>
        </html>
        BLADE);
    app(SiteSettings::class)->put(['theme' => 'loud']);

    $page = visit('/login')->assertNoJavaScriptErrors();

    expect($page->script($input))->toBe($plain)
        ->and($page->script('getComputedStyle(document.querySelector(".frame")).padding'))->toBe('48px')
        ->and($page->script('getComputedStyle(document.querySelector(\'[data-test="login-button"]\')).backgroundColor'))->toBe('rgb(1, 2, 3)');

    $page->fill('input[name="email"]', 'chief@example.com')->fill('input[name="password"]', 'password')->click('[data-test="login-button"]')->assertPathBeginsWith('/admin');
});
