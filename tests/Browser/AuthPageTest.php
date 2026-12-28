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

it('signs up, corrects a mistyped address on the notice page and signs out', function () {
    app(SiteSettings::class)->put(['registration_enabled' => true, 'registration_confirms_email' => true]);

    $page = visit('/register')->assertNoJavaScriptErrors()
        ->fill('input[name="name"]', 'Olena Example')
        ->fill('input[name="email"]', 'olena@exmaple.com')
        ->fill('input[name="password"]', 'Password-123')
        ->fill('input[name="password_confirmation"]', 'Password-123')
        ->click('[data-test="register-user-button"]')
        ->assertPathIs('/email/verify')
        ->assertSee('olena@exmaple.com');

    $page->fill('input[name="email"]', 'olena@example.com')
        ->fill('input[name="current_password"]', 'Password-123')
        ->click('[data-test="correct-email"]')
        ->assertPathIs('/email/verify')
        ->assertSee('olena@example.com')
        ->assertSee(__('hata::auth.verify_email.sent'))
        ->resize(390, 800)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');

    $page->click('[data-test="logout"]')->assertPathIsNot('/email/verify');
});

it('draws the check for robots on a page that wire:navigate brought, and again after Back', function () {
    app(SiteSettings::class)->put(['registration_enabled' => true]);
    config(['hata.security.turnstile' => ['site_key' => 'site-key', 'secret' => 'secret-key']]);
    $page = visit('/login')->assertNoJavaScriptErrors();
    // in place of Cloudflare's script, so the test needs no network
    $page->script('window.turnstile = { reset: () => window.wasReset = true, render: (box, options) => box.append(Object.assign(document.createElement("input"), { type: "hidden", name: options["response-field-name"], value: options.sitekey + " " + options.theme })) }');
    $drawn = '[...document.querySelectorAll("form [name=_bot_check]")].map((input) => input.value).join()';

    $page->click('a[href$="/register"]')->assertPathIs('/register')->assertScript($drawn, 'site-key light');
    $page->click('a[href$="/login"]')->assertPathIs('/login')->assertScript($drawn, '');
    $page->script('history.back()');
    $page->assertPathIs('/register')->assertScript($drawn, 'site-key light');
    // a page the browser kept as it was left
    $page->script('window.dispatchEvent(new PageTransitionEvent("pageshow", { persisted: true }))');
    $page->assertScript('window.wasReset', true)->assertNoJavaScriptErrors();
});
