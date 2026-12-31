<?php

use App\Models\User;
use Hata\Analytics\Tracker;
use Hata\Analytics\Trackers;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\InboxForm;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemePreview;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    Entry::factory()->page()->published()->inLocale('en')->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    Entry::factory()->page()->published()->inLocale('uk')->create(['title' => 'Про нас', 'slug' => 'pro-nas', 'path' => 'pro-nas']);
});

/**
 * What the page hands to the script, or null when it prints none.
 */
function trackersOf(string $html): ?array
{
    return preg_match('~<script type="application/json" data-hata-trackers>(.*?)</script>~s', $html, $found) === 1
        ? json_decode($found[1], true, flags: JSON_THROW_ON_ERROR)
        : null;
}

it('prints nothing without a tracker', function () {
    $this->get('/about')->assertOk()->assertDontSee('hata-trackers', false)->assertDontSee('hata-consent', false)->assertDontSee('hataTrack', false)->assertDontSee('assets/consent', false);
});

it('hands the trackers to the browser and asks, loading nothing itself', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF', 'hata.analytics.gtm' => 'GTM-AB12CD3', 'hata.analytics.meta' => '1234567890']);

    $html = $this->get('/about')->assertOk()->assertSee('data-hata-consent-banner', false)->assertSee('data-hata-consent class', false)->getContent();
    $data = trackersOf($html);

    expect($data['ask'])->toBeTrue()
        ->and(array_column($data['trackers'], 'key'))->toBe(['google-analytics', 'google-tag-manager', 'meta-pixel'])
        ->and(array_column($data['trackers'], 'script'))->toBe(['https://www.googletagmanager.com/gtag/js?id=G-AB12CD34EF', 'https://www.googletagmanager.com/gtm.js?id=GTM-AB12CD3', 'https://connect.facebook.net/en_US/fbevents.js'])
        ->and($data['trackers'][0]['start'])->toContain("gtag('consent','update'", "gtag('config','G-AB12CD34EF')")
        ->and($html)->not->toMatch('~<script[^>]+src="https://(www\.googletagmanager|connect\.facebook)~');
});

it('prints a place for events before the script and each tracker\'s way of sending them', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF', 'hata.analytics.gtm' => 'GTM-AB12CD3', 'hata.analytics.meta' => '1234567890']);
    Hata::trackers()->add(Tracker::make('own')->script('https://own.invalid/tag.js'));

    $html = $this->get('/about')->assertOk()->getContent();
    $events = array_column(trackersOf($html)['trackers'], 'event', 'key');

    expect(strpos($html, 'window.hataTrack=window.hataTrack||'))->toBeLessThan(strpos($html, 'assets/consent'))
        ->and($events['google-analytics'])->toContain("gtag('event'")
        ->and($events['google-tag-manager'])->toContain('ecommerce')
        ->and($events['meta-pixel'])->toContain('InitiateCheckout')
        ->and($events['own'])->toBeNull();
});

it('says nothing about consent when the site does not ask', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF', 'hata.analytics.consent' => false]);

    $data = trackersOf($this->get('/about')->assertOk()->assertDontSee('data-hata-consent', false)->getContent());

    expect($data['ask'])->toBeFalse()->and($data['trackers'][0]['start'])->not->toContain('consent');
});

it('takes a number of a wrong shape from the config for none', function () {
    config(['hata.analytics.google' => "G-X');alert(1)//", 'hata.analytics.meta' => '</script>']);

    $this->get('/about')->assertOk()->assertDontSee('hata-trackers', false);
});

it('prints the same page for a guest and a signed-in user, with no query of its own', function () {
    $count = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get('/about')->assertOk();

        return count(DB::getQueryLog());
    };
    $count();
    $before = $count();
    config(['hata.analytics.google' => 'G-AB12CD34EF', 'hata.analytics.privacy_link' => ['en' => '/privacy']]);
    expect($count())->toBe($before);

    $guest = $this->get('/about')->getContent();
    $this->actingAs(User::factory()->create());
    expect(trackersOf($this->get('/about')->getContent()))->toBe(trackersOf($guest));
});

it('asks in the page\'s language, with the site\'s own text and privacy page', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF', 'hata.analytics.consent_text' => ['uk' => 'Можна <b>?'], 'hata.analytics.privacy_link' => ['en' => '/privacy']]);

    $this->get('/about')->assertSee(__('hata::analytics.text', locale: 'en'))->assertSee('href="'.url('/privacy').'"', false);
    // the default language's page when the language has none
    $this->get('/uk/pro-nas')->assertSee('Можна <b>?')->assertSee(__('hata::analytics.accept', locale: 'uk'))->assertSee('href="'.url('/privacy').'"', false);
});

it('asks in a language Hata\'s other lines are not in', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF']);
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true], ['code' => 'pl', 'active' => true]]]);
    Entry::factory()->page()->published()->inLocale('pl')->create(['title' => 'O nas', 'slug' => 'o-nas', 'path' => 'o-nas']);

    $this->get('/pl/o-nas')->assertOk()->assertSee('Odmawiam')->assertSee('Zgadzam się')->assertSee('Ustawienia plików cookie');
});

it('leaves previews of drafts out', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF']);
    Entry::factory()->page()->draft()->inLocale('en')->create(['title' => 'Draft', 'slug' => 'draft', 'path' => 'draft']);
    // the session cookie a browser would send: without it a hidden page is a plain 404
    $this->actingAs(User::factory()->withRole('admin')->create())->withCookie((string) config('session.cookie'), 'a-session');

    $this->get('/draft')->assertOk()->assertDontSee('hata-trackers', false)->assertDontSee('data-hata-consent', false);
});

it('counts the page after a form is sent', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF']);
    $form = InboxForm::factory()->create();

    $this->get(route('form.thanks', $form->code))->assertOk()->assertSee('hata-trackers', false);
});

it('loads a tracker added in code, and escapes its code in the page', function () {
    Hata::trackers()->add(Tracker::make('clarity')->script('https://www.clarity.ms/tag/abc')->start('var a="</script><b>&";')->cookies(['_clck']));

    $data = trackersOf($this->get('/about')->assertOk()->getContent());

    expect($data['trackers'])->toBe([['key' => 'clarity', 'script' => 'https://www.clarity.ms/tag/abc', 'start' => 'var a="</script><b>&";', 'event' => null, 'cookies' => ['_clck']]]);
});

it('refuses a script that is not https', function () {
    (new Trackers)->add(Tracker::make('bad')->script('http://example.com/a.js'))->all();
})->throws(LogicException::class, 'https://');

it('can be removed in code', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF']);
    Hata::trackers()->remove('google-analytics');

    $this->get('/about')->assertOk()->assertDontSee('hata-trackers', false);
});

it('leaves error pages and theme previews out, and counts a theme\'s pages', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF']);
    app(SiteSettings::class)->put(['theme' => 'full']);

    $this->get('/about')->assertOk()->assertSee('THEME full')->assertSee('hata-trackers', false);
    $this->get('/no-such-page')->assertNotFound()->assertSee('THEME full: 404')->assertDontSee('hata-trackers', false);

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'themes.manage'])->create())->withCookie((string) config('session.cookie'), 'a-session');
    session()->put(ThemePreview::SESSION_KEY, 'partial');
    $this->get('/about')->assertOk()->assertSee('THEME partial: entry')->assertDontSee('hata-trackers', false);

    // a package's own route, which no Hata controller answers
    Route::middleware('web')->get('module-page/{id}', fn () => Blade::render('<head>@hataHead</head>'));
    $this->get('/module-page/1')->assertOk()->assertSee('<title>', false)->assertDontSee('hata-trackers', false);
});

it('asks with the theme\'s own banner, and with Hata\'s when that fails, the page whole', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF']);
    $themes = storage_path('framework/testing/consent-'.Str::random(8));
    File::copyDirectory(config('hata.themes.path').'/full', $themes.'/full');
    config(['hata.themes.path' => $themes]);
    app(SiteSettings::class)->put(['theme' => 'full']);

    try {
        File::put($themes.'/full/consent.blade.php', 'OWN-BANNER {{ $text }}');
        $this->get('/about')->assertOk()->assertSee('OWN-BANNER')->assertDontSee('data-hata-consent-accept', false);

        File::put($themes.'/full/consent.blade.php', 'BROKEN-BANNER {{ $noSuchVariable->text }}');
        $this->artisan('view:clear');
        $this->get('/about')->assertOk()->assertSee('THEME full')->assertDontSee('BROKEN-BANNER')->assertSee('data-hata-consent-accept', false);
    } finally {
        File::deleteDirectory($themes);
    }
});
