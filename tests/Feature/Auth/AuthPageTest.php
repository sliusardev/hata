<?php

use App\Models\User;
use Hata\Models\Media;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemePreview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Features;

const AUTH_FRAME = <<<'BLADE'
<!DOCTYPE html>
<html data-hata-light><head>@hataAuthHead</head>
<body><main data-frame="house" data-page="{{ $page }}" data-image="{{ $image?->id }}">{{ $heading }}|{{ $text }}|{{ $slot }}</main>@hataAuthScripts</body></html>
BLADE;

beforeEach(function () {
    config(['hata.panel.registration_enabled' => true]);
    Storage::fake('local');
});

function authPicture(): Media
{
    $media = Media::factory()->image()->create(['name' => 'office.webp']);
    Storage::disk($media->disk)->put($media->path, 'file');

    return $media;
}

/**
 * A theme with the given `auth.blade.php`, in use.
 */
function themeWithAuth(string $view): void
{
    useThemesFolder(['house' => "<?php\n\nreturn ['name' => 'House'];\n"]);
    File::put(config('hata.themes.path').'/house/auth.blade.php', $view);

    app(SiteSettings::class)->put(['theme' => 'house']);
}

/**
 * The six pages: the name a theme receives, how to open it, a field of its form.
 */
dataset('auth pages', [
    'login' => ['login', fn ($test) => $test->get(route('login')), 'name="password"'],
    'register' => ['register', fn ($test) => $test->get(route('register')), 'name="password_confirmation"'],
    'forgot-password' => ['forgot-password', fn ($test) => $test->get(route('password.request')), 'name="email"'],
    'reset-password' => ['reset-password', fn ($test) => $test->get(route('password.reset', 'token')), 'name="token"'],
    'confirm-password' => ['confirm-password', fn ($test) => $test->actingAs(User::factory()->create())->get(route('password.confirm')), 'name="password"'],
    'two-factor-challenge' => ['two-factor-challenge', fn ($test) => $test
        ->withSession(['login.id' => User::factory()->withTwoFactor()->create()->id])
        ->get(route('two-factor.login')), 'name="recovery_code"'],
]);

it('draws each page in each layout, with a picture and without', function (string $page, Closure $open, string $field) {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    $picture = authPicture();

    foreach (['simple', 'card', 'split'] as $layout) {
        foreach ([null, $picture->id] as $image) {
            app(SiteSettings::class)->put(['auth_layout' => $layout, 'auth_image' => $image]);
            $html = $open($this)->assertOk()->assertSee($field, false)->assertSee('<meta name="robots" content="noindex">', false)->content();

            expect(substr_count($html, 'data-test="auth-picture"'))->toBe($image === null ? 0 : 1)
                ->and(str_contains($html, 'data-test="auth-aside"'))->toBe($layout === 'split')
                ->and(str_contains($html, 'data-test="auth-card"'))->toBe($layout === 'card' || ($layout === 'simple' && $image !== null))
                ->and(substr_count($html, '<!DOCTYPE html>'))->toBe(1);
        }
    }
})->with('auth pages');

it('draws each page in the frame of the theme, the form still Hata\'s', function (string $page, Closure $open, string $field) {
    $picture = authPicture();
    themeWithAuth(AUTH_FRAME);
    app(SiteSettings::class)->put(['auth_layout' => 'split', 'auth_image' => $picture->id, 'auth_heading' => ['en' => 'Welcome <b>']]);

    $html = $open($this)->assertOk()
        ->assertSee('data-frame="house" data-page="'.$page.'" data-image="'.$picture->id.'"', false)
        ->assertSee('Welcome &lt;b&gt;|', false)
        ->assertSee($field, false)
        ->assertSee('@layer properties, theme, base, site, components, utilities;', false)
        ->assertSee('content="noindex"', false)
        ->assertDontSee('data-test="auth-aside"', false)
        ->content();

    expect(substr_count($html, '<!DOCTYPE html>'))->toBe(1);
})->with('auth pages');

it('falls back to the chosen layout, logged, when the view of the theme throws', function () {
    Log::spy();
    themeWithAuth('<main>@section("half")@php(throw new RuntimeException("no roof"))</main>');
    app(SiteSettings::class)->put(['auth_layout' => 'card']);

    $this->get(route('login'))->assertOk()->assertSee('data-test="auth-card"', false)->assertSee('name="password"', false)->assertDontSee('<main>', false);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'theme::auth') && str_contains($message, 'no roof'))->once();
});

it('shows errors and old input inside the frame of a theme', function () {
    themeWithAuth(AUTH_FRAME);

    $this->from(route('login'))->followingRedirects()->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong'])
        ->assertSee('data-frame="house"', false)->assertSee('nobody@example.com')->assertSee(__('auth.failed'));
});

it('keeps the frame away from the admin and from the preview of a theme not in use', function () {
    seedRolesAndPermissions();
    themeWithAuth(AUTH_FRAME);
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-frame', false);

    app(SiteSettings::class)->put(['theme' => null]);
    $preview = fn () => $this->withCookie(config('session.cookie'), 'x')->withSession([ThemePreview::SESSION_KEY => 'house']);
    $preview()->get('/')->assertSee('data-test="theme-preview-strip"', false);
    $preview()->get(route('password.confirm'))->assertOk()->assertDontSee('data-frame', false);
});

it('shows the texts in the language of the page, else the default one, else the name of the site', function () {
    app(SiteSettings::class)->put(['auth_layout' => 'split', 'auth_heading' => ['en' => 'Hello', 'uk' => 'Вітаємо'], 'auth_text' => ['en' => '<i>Only</i> here']]);

    $this->actingAs(User::factory()->create(['locale' => 'uk']))->get(route('password.confirm'))->assertSee('Вітаємо')->assertDontSee('>Hello<', false)->assertSee('&lt;i&gt;Only&lt;/i&gt; here', false);

    app(SiteSettings::class)->put(['auth_heading' => null, 'auth_text' => null]);
    $this->get(route('password.confirm'))->assertSee('xl:text-4xl">'.e(site_name()).'</p>', false);
});

it('counts a picture whose file is gone as none, and an unknown layout as simple', function () {
    $gone = authPicture();
    Storage::disk($gone->disk)->delete($gone->path);
    app(SiteSettings::class)->put(['auth_layout' => 'castle', 'auth_image' => $gone->id]);

    $this->get(route('login'))->assertOk()->assertDontSee('data-test="auth-', false);
});

it('reads the library only for a chosen picture, in one query', function () {
    $mediaQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('login'))->assertOk();
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->filter(fn (array $query): bool => preg_match('/from .media./', $query['query']) === 1)->count();
    };

    app(SiteSettings::class)->put(['auth_layout' => 'split']);
    expect($mediaQueries())->toBe(0);

    app(SiteSettings::class)->put(['auth_image' => authPicture()->id]);
    expect($mediaQueries())->toBe(1);
});
