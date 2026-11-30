<?php

use App\Models\User;
use Hata\Models\Entry;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemePreview;
use Hata\Themes\Themes;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
});

function previewManager(): User
{
    return User::factory()->withPermissions(['admin.access', 'themes.manage'])->create();
}

/**
 * Signed in, with the session cookie a browser would send.
 */
function previewBrowseAs(User $user): void
{
    test()->actingAs($user)->withCookie((string) config('session.cookie'), 'a-session');
}

function isPreviewPage(TestResponse $response): bool
{
    return str_contains((string) $response->getContent(), 'data-test="theme-preview-strip"')
        && str_contains((string) $response->getContent(), 'name="robots" content="noindex')
        && str_contains((string) $response->headers->get('Cache-Control'), 'no-store');
}

describe('starting', function () {
    it('shows the previewing user the theme, with the strip, noindex and no-store, while the site keeps its theme', function () {
        previewBrowseAs(previewManager());

        $this->post(route('admin.themes.preview.start'), ['key' => 'full'])->assertRedirect();

        expect(session(ThemePreview::SESSION_KEY))->toBe('full')
            ->and(app(SiteSettings::class)->value('theme'))->toBeNull();

        $home = $this->get('/')->assertOk()->assertSee('THEME full: home')->assertSee('Full');

        expect(isPreviewPage($home))->toBeTrue();
    });

    it('draws a record page and a page the theme leaves to the built-in views as a preview too', function () {
        Entry::factory()->page()->published()->create(['title' => 'About us', 'slug' => 'about', 'path' => 'about']);
        previewBrowseAs(previewManager());
        session()->put(ThemePreview::SESSION_KEY, 'partial');

        $record = $this->get('/about')->assertOk()->assertSee('THEME partial: entry');
        // `partial` has no home: the built-in home, under the strip of the built-in layout
        $home = $this->get('/')->assertOk()->assertDontSee('THEME');

        expect(str_contains((string) $record->headers->get('Cache-Control'), 'no-store'))->toBeTrue()
            ->and(isPreviewPage($home))->toBeTrue();
    });

    it('refuses a theme that fails to boot, a broken one and what is not a listed key', function (string $key) {
        $user = previewManager();
        previewBrowseAs($user);

        expect(app(ThemePreview::class)->start($user, $key))->toBeFalse()
            ->and(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();

        $this->post(route('admin.themes.preview.start'), ['key' => $key])->assertRedirect(route('admin.themes.index'));

        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();
    })->with(['boot fails' => 'boot-fails', 'broken' => 'broken', 'not a key' => 'Not-A-Key', 'missing' => 'gone', 'a path' => '../full']);

    it('is refused without themes.manage', function () {
        $user = User::factory()->withPermissions(['admin.access'])->create();
        previewBrowseAs($user);

        expect(app(ThemePreview::class)->start($user, 'full'))->toBeFalse();
        $this->post(route('admin.themes.preview.start'), ['key' => 'full'])->assertForbidden();

        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();
    });
});

describe('everyone else', function () {
    it('gives a guest during the preview the site\'s theme, and a cookieless 404 starts no session', function () {
        previewBrowseAs(previewManager());
        $this->post(route('admin.themes.preview.start'), ['key' => 'full']);
        app(SiteSettings::class)->put(['theme' => 'partial']);

        // the same test client as a guest: no user, no cookie
        app('auth')->guard()->forgetUser();
        $this->defaultCookies = [];

        $home = $this->get('/')->assertOk()->assertDontSee('THEME full');
        expect(isPreviewPage($home))->toBeFalse()
            ->and(str_contains((string) $home->headers->get('Cache-Control'), 'no-store'))->toBeFalse();

        $missing = $this->get('/wp-admin')->assertNotFound()->assertDontSee('THEME full');
        expect($missing->headers->getCookies())->toBe([]);
    });

    it('reads no session without the session cookie, even a started one holding the key of a user who may preview', function () {
        $manager = previewManager();
        $session = app('session')->driver();
        $session->start();
        $session->put(ThemePreview::SESSION_KEY, 'full');

        $request = Request::create('/');
        $request->setLaravelSession($session);
        $request->setUserResolver(fn () => $manager);

        expect(app(ThemePreview::class)->key($request))->toBeNull();

        $request->cookies->set((string) config('session.cookie'), 'a-session');

        expect(app(ThemePreview::class)->key($request))->toBe('full');
    });

    it('ignores the key in the session of a user without themes.manage', function () {
        previewBrowseAs(User::factory()->withPermissions(['admin.access', 'pages.edit'])->create());
        session()->put(ThemePreview::SESSION_KEY, 'full');

        $home = $this->get('/')->assertOk()->assertDontSee('THEME full');

        expect(isPreviewPage($home))->toBeFalse();
    });

    it('ignores a session key that is not a key, or names a missing or broken theme, and drops it on the themes page', function (string $key) {
        app(SiteSettings::class)->put(['theme' => 'partial']);
        previewBrowseAs(previewManager());
        session()->put(ThemePreview::SESSION_KEY, $key);

        Entry::factory()->page()->published()->create(['title' => 'About us', 'slug' => 'about', 'path' => 'about']);
        $page = $this->get('/about')->assertOk()->assertSee('THEME partial: entry');

        expect(isPreviewPage($page))->toBeFalse();

        $this->get(route('admin.themes.index'))->assertOk();

        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();
    })->with(['not a key' => 'Not-A-Key', 'missing' => 'gone', 'broken' => 'broken', 'a path' => '../full']);
});

describe('stopping', function () {
    it('ends the preview', function () {
        previewBrowseAs(previewManager());
        $this->post(route('admin.themes.preview.start'), ['key' => 'full']);

        $this->delete(route('admin.themes.preview.stop'))->assertRedirect(route('admin.themes.index'));

        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();
        $home = $this->get('/')->assertOk()->assertDontSee('THEME full');
        expect(isPreviewPage($home))->toBeFalse();
    });
});

describe('the themes page', function () {
    it('offers Preview on an inactive, usable theme only, and says which theme is being previewed', function () {
        app(SiteSettings::class)->put(['theme' => 'partial']);
        previewBrowseAs(previewManager());

        $this->get(route('admin.themes.index'))
            ->assertSee('data-test="theme-preview-full"', escape: false)
            ->assertDontSee('data-test="theme-preview-partial"', escape: false)
            ->assertDontSee('data-test="theme-preview-broken"', escape: false)
            ->assertDontSee('data-test="themes-previewing"', escape: false);

        session()->put(ThemePreview::SESSION_KEY, 'full');

        $this->get(route('admin.themes.index'))->assertSee('data-test="themes-previewing"', escape: false);
    });

    it('still shows the stored theme\'s status while another theme is previewed', function () {
        app(SiteSettings::class)->put(['theme' => 'broken']);
        previewBrowseAs(previewManager());
        session()->put(ThemePreview::SESSION_KEY, 'full');

        $this->get('/')->assertOk()->assertSee('THEME full: home');

        expect(app(Themes::class)->brokenReason())->toBe('The broken theme fails on purpose.');

        $this->get(route('admin.themes.index'))->assertSee('data-test="themes-active-unusable"', escape: false);
    });

    it('opens the activate confirmation from the strip\'s link', function () {
        previewBrowseAs(previewManager());

        Livewire::withQueryParams(['activate' => 'full'])
            ->test('hata::admin.themes.index')
            ->assertSet('confirming', 'full')
            ->assertSet('showActivateModal', true);
    });
});
