<?php

use App\Models\User;
use Hata\Livewire\Admin\ThemesPage;
use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemePreview;
use Hata\Themes\Themes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
});

function previewManager(): User
{
    return User::factory()->withPermissions(['admin.access', 'themes.manage'])->create();
}

/**
 * Previews a theme as its card's Preview button does (the page's `preview` record action).
 */
function startPreview(string $key): Testable
{
    return Livewire::test(ThemesPage::class)->call('runRowAction', 'preview', $key);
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
    return str_contains((string) $response->getContent(), 'class="hata-strip hata-strip--theme-preview" data-test="theme-preview-strip"')
        && str_contains((string) $response->getContent(), 'name="robots" content="noindex')
        && str_contains((string) $response->headers->get('Cache-Control'), 'no-store');
}

describe('starting', function () {
    it('shows the previewing user the theme, with the strip, noindex and no-store, while the site keeps its theme', function () {
        previewBrowseAs(previewManager());

        startPreview('full')->assertRedirect(app(ContentLocales::class)->route('home'));

        expect(session(ThemePreview::SESSION_KEY))->toBe('full')
            ->and(session('toast.text'))->toBe(__('hata::themes.preview.started', ['name' => 'Full']))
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

        $action = startPreview($key);

        match ($key) {
            // a theme whose manifest is fine is tried, and the fresh page tells why it failed
            'boot-fails' => $action->assertRedirect(route('admin.pages.themes')),
            // a broken theme's card draws no Preview: a forged action
            'broken' => $action->assertForbidden(),
            // not a card of the page at all
            default => $action->assertNoRedirect()->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger'),
        };

        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();
    })->with(['boot fails' => 'boot-fails', 'broken' => 'broken', 'not a key' => 'Not-A-Key', 'missing' => 'gone', 'a path' => '../full']);

    it('says the theme could not be loaded only when it failed in this request, not for a failure recorded earlier', function () {
        app(SiteSettings::class)->put(['theme' => 'full']);
        Cache::put(Themes::FAILURE_CACHE_PREFIX.'full', 'An old failure.', 3600);
        previewBrowseAs(previewManager());

        // the active theme's card draws no Preview
        startPreview('full')->assertForbidden();
        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();

        startPreview('boot-fails')->assertRedirect(route('admin.pages.themes'));
        expect(session('toast.text'))->toBe(__('hata::themes.preview.failed', ['name' => 'Boot fails']));
    });

    it('drops an old failure once a fixed theme previews, so the themes page keeps the preview and the card its new state', function () {
        // the developer's loop: the theme failed to boot earlier, was fixed, and is previewed again
        Cache::put(Themes::FAILURE_CACHE_PREFIX.'full', 'It failed before the fix.', 3600);
        previewBrowseAs(previewManager());

        startPreview('full')->assertRedirect();

        expect(Cache::get(Themes::FAILURE_CACHE_PREFIX.'full'))->toBeNull();

        $this->get(route('admin.pages.themes'))->assertOk()->assertDontSee('It failed before the fix.');

        expect(session(ThemePreview::SESSION_KEY))->toBe('full')
            ->and(isPreviewPage($this->get('/')->assertOk()->assertSee('THEME full: home')))->toBeTrue();
    });

    it('is refused without themes.manage', function () {
        $user = User::factory()->withPermissions(['admin.access'])->create();
        previewBrowseAs($user);

        expect(app(ThemePreview::class)->start($user, 'full'))->toBeFalse();
        Livewire::test(ThemesPage::class)->assertForbidden();

        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();
    });
});

describe('everyone else', function () {
    it('gives a guest during the preview the site\'s theme, and a cookieless 404 starts no session', function () {
        previewBrowseAs(previewManager());
        startPreview('full');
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

        $this->get(route('admin.pages.themes'))->assertOk();

        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();
    })->with(['not a key' => 'Not-A-Key', 'missing' => 'gone', 'broken' => 'broken', 'a path' => '../full']);
});

describe('a previewed theme that fails to boot', function () {
    it('keeps the preview visible with the strip saying so, noindex and no-store, and the themes page drops it', function () {
        previewBrowseAs(previewManager());
        session()->put(ThemePreview::SESSION_KEY, 'boot-fails');

        $home = $this->get('/')->assertOk()
            ->assertSee('data-test="theme-preview-failed"', escape: false)
            ->assertSee('data-test="theme-preview-stop"', escape: false)
            ->assertDontSee('data-test="theme-preview-activate"', escape: false);

        expect(isPreviewPage($home))->toBeTrue();

        $this->get(route('admin.pages.themes'))->assertOk();

        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();
    });
});

it('names the theme in the strip by its folder key when its theme:: name has no line', function () {
    useThemesFolder(['nameless' => "<?php\n\nreturn ['name' => 'theme::meta.missing'];\n"]);
    previewBrowseAs(previewManager());
    session()->put(ThemePreview::SESSION_KEY, 'nameless');

    $home = $this->get('/')->assertOk()->assertDontSee('theme::meta.missing');

    expect(isPreviewPage($home))->toBeTrue()
        ->and((string) $home->getContent())->toContain(e(__('hata::themes.preview.strip', ['name' => 'nameless'])));
});

describe('stopping', function () {
    it('ends the preview', function () {
        previewBrowseAs(previewManager());
        startPreview('full');

        $this->delete(route('admin.pages.themes.preview.stop'))->assertRedirect(route('admin.pages.themes'));

        expect(session()->has(ThemePreview::SESSION_KEY))->toBeFalse();
        $home = $this->get('/')->assertOk()->assertDontSee('THEME full');
        expect(isPreviewPage($home))->toBeFalse();
    });
});

describe('the themes page', function () {
    it('offers Preview on an inactive, usable theme only, and says which theme is being previewed', function () {
        app(SiteSettings::class)->put(['theme' => 'partial']);
        previewBrowseAs(previewManager());

        $this->get(route('admin.pages.themes'))
            ->assertSee('data-test="row-action-preview-full"', escape: false)
            ->assertDontSee('data-test="row-action-preview-partial"', escape: false)
            ->assertDontSee('data-test="row-action-preview-broken"', escape: false)
            ->assertDontSee('data-test="themes-previewing"', escape: false);

        session()->put(ThemePreview::SESSION_KEY, 'full');

        $this->get(route('admin.pages.themes'))
            ->assertSee('data-test="themes-previewing"', escape: false)
            ->assertDontSee('data-test="row-action-preview-full"', escape: false);
    });

    it('still shows the stored theme\'s status while another theme is previewed', function () {
        app(SiteSettings::class)->put(['theme' => 'broken']);
        previewBrowseAs(previewManager());
        session()->put(ThemePreview::SESSION_KEY, 'full');

        $this->get('/')->assertOk()->assertSee('THEME full: home');

        expect(app(Themes::class)->brokenReason())->toBe('The broken theme fails on purpose.');

        $this->get(route('admin.pages.themes'))->assertSee('data-test="themes-active-unusable"', escape: false);
    });

    it('opens the activate confirmation from the strip\'s link', function () {
        previewBrowseAs(previewManager());

        Livewire::withQueryParams(['activate' => 'full'])
            ->test(ThemesPage::class)
            ->assertSet('rowActionKey', 'activate')
            ->assertSet('rowActionId', 'full')
            ->assertSet('showRowActionModal', true);
    });

    it('says a theme from the strip\'s link is not available when it cannot be activated, never an error', function (string $key) {
        app(SiteSettings::class)->put(['theme' => 'full']);
        previewBrowseAs(previewManager());

        Livewire::withQueryParams(['activate' => $key])
            ->test(ThemesPage::class)
            ->assertOk()
            ->assertSet('showRowActionModal', false)
            ->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger');
    })->with(['broken' => 'broken', 'the active one' => 'full', 'missing' => 'gone', 'not a key' => '../full']);

    it('links the strip\'s Stop and Activate to the themes page', function () {
        previewBrowseAs(previewManager());
        session()->put(ThemePreview::SESSION_KEY, 'full');

        $this->get('/')->assertOk()
            ->assertSee('action="'.route('admin.pages.themes.preview.stop').'"', escape: false)
            ->assertSee('href="'.e(route('admin.pages.themes', ['activate' => 'full'])).'"', escape: false);
    });
});
