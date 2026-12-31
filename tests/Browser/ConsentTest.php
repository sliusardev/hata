<?php

use Hata\Analytics\Tracker;
use Hata\Hata;
use Hata\Models\Entry;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

/*
 * The trackers are made up (their hosts do not exist), except where nothing may load: a test never calls Google or Meta.
 */
beforeEach(function () {
    Entry::factory()->page()->published()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about', 'body' => str_repeat('<p>A line of the page.</p>', 60)]);
    Hata::trackers()->add(counter('first'));
});

/**
 * A tracker that counts its starts in the page and sets a cookie, as the real ones do.
 */
function counter(string $key): Tracker
{
    return Tracker::make($key)
        ->script("https://{$key}.invalid/tag.js")
        ->start("window.started=[...(window.started||[]),'{$key}'];document.cookie='_{$key}_abc=1;path=/';")
        ->cookies(["_{$key}_*"]);
}

const BANNER_OPEN = 'document.querySelector("[data-test=consent] [data-hata-consent-accept]") !== null';
const STARTED = '(window.started || []).join()';
const OTHER_HOSTS = '[...new Set([...performance.getEntriesByType("resource").map((entry) => entry.name), ...[...document.querySelectorAll("script[src]")].map((script) => script.src)].map((address) => new URL(address)).filter((url) => url.protocol.startsWith("http") && url.host !== location.host).map((url) => url.host))].join()';

it('asks on the first visit and calls no other host before the answer', function () {
    config(['hata.analytics.google' => 'G-AB12CD34EF', 'hata.analytics.gtm' => 'GTM-AB12CD3', 'hata.analytics.meta' => '1234567890']);

    $page = visit('/about')->assertNoJavaScriptErrors();
    $this->waitUntil($page, BANNER_OPEN);
    usleep(300_000);

    expect($page->script(OTHER_HOSTS))->toBe('')
        ->and($page->script('document.cookie'))->not->toContain('_first_abc')
        ->and($page->script(STARTED))->toBe('')
        // the first visit moves no focus, and both answers have one size
        ->and($page->script('document.activeElement === document.body'))->toBeTrue()
        ->and($page->script('(() => { const [a, b] = ["refuse", "accept"].map((name) => { const button = document.querySelector(`[data-hata-consent-${name}]`); const box = button.getBoundingClientRect(); const style = getComputedStyle(button); return [Math.round(box.width), Math.round(box.height), style.backgroundColor, style.color, style.fontWeight].join(); }); return a === b; })()'))->toBeTrue()
        // the end of the page can be scrolled out from behind it
        ->and($page->script('(() => { window.scrollTo(0, document.documentElement.scrollHeight); return document.querySelector("footer").getBoundingClientRect().bottom <= document.querySelector("[data-test=consent]").getBoundingClientRect().top + 1; })()'))->toBeTrue();
});

it('loads the trackers after the yes, on that page and the next ones, without asking again', function () {
    $page = visit('/about')->assertNoJavaScriptErrors();
    $this->waitUntil($page, BANNER_OPEN);
    $page->click('[data-hata-consent-accept]');
    $this->waitUntil($page, STARTED.' === "first"');

    expect($page->script(BANNER_OPEN))->toBeFalse()
        ->and($page->script(OTHER_HOSTS))->toBe('first.invalid')
        ->and($page->script('document.documentElement.style.paddingBottom'))->toBe('');

    $page->navigate('/about');
    $this->waitUntil($page, STARTED.' === "first"');
    usleep(200_000);
    expect($page->script(BANNER_OPEN))->toBeFalse();
});

it('holds a no, and lets the visitor change it from the page', function () {
    $page = visit('/about')->assertNoJavaScriptErrors();
    $this->waitUntil($page, BANNER_OPEN);
    $page->click('[data-hata-consent-refuse]');
    $page->navigate('/about');
    usleep(300_000);
    expect($page->script(BANNER_OPEN))->toBeFalse()->and($page->script(STARTED))->toBe('')->and($page->script(OTHER_HOSTS))->toBe('');

    // reopened by the visitor, it takes the focus, and gives it back
    $page->click('[data-hata-consent]');
    $this->waitUntil($page, BANNER_OPEN);
    expect($page->script('document.activeElement.hasAttribute("data-hata-consent-refuse")'))->toBeTrue();
    $page->click('[data-hata-consent-accept]');
    $this->waitUntil($page, STARTED.' === "first"');
    expect($page->script('document.activeElement.hasAttribute("data-hata-consent")'))->toBeTrue()
        ->and($page->script('document.cookie'))->toContain('_first_abc');

    // and back: its cookies go, and nothing starts on the next page
    $page->click('[data-hata-consent]');
    $this->waitUntil($page, BANNER_OPEN);
    $page->click('[data-hata-consent-refuse]');
    // the running tracker is stopped at once, by a new page
    $this->waitUntil($page, 'document.readyState === "complete" && '.STARTED.' === ""');
    expect($page->script('document.cookie'))->not->toContain('_first_abc');
    $page->navigate('/about');
    usleep(300_000);
    expect($page->script(STARTED))->toBe('')->and($page->script(BANNER_OPEN))->toBeFalse();
});

it('asks again when a tracker is added, and starts only the agreed ones until then', function () {
    $page = visit('/about')->assertNoJavaScriptErrors();
    $this->waitUntil($page, BANNER_OPEN);
    $page->click('[data-hata-consent-accept]');

    Hata::trackers()->add(counter('second'));
    $page->navigate('/about');
    $this->waitUntil($page, BANNER_OPEN);
    expect($page->script(STARTED))->toBe('first');

    $page->click('[data-hata-consent-accept]');
    $this->waitUntil($page, STARTED.' === "first,second"');
});

it('asks on every visit and loads nothing where the browser keeps no storage', function () {
    $page = visit('/about')->assertNoJavaScriptErrors();
    $this->withInitScript($page, 'Object.defineProperty(window, "localStorage", { get() { throw new Error("closed"); } });');
    $this->waitUntil($page, BANNER_OPEN);
    expect($page->script(STARTED))->toBe('');

    $page->click('[data-hata-consent-accept]');
    $this->waitUntil($page, STARTED.' === "first"');
    $page->navigate('/about');
    $this->waitUntil($page, BANNER_OPEN);
    expect($page->script(STARTED))->toBe('');
});

it('loads at once when the site does not ask', function () {
    config(['hata.analytics.consent' => false]);

    $page = visit('/about')->assertNoJavaScriptErrors();
    $this->waitUntil($page, STARTED.' === "first"');
    expect($page->script(BANNER_OPEN))->toBeFalse();
});

it('works in a theme that goes from page to page with wire:navigate', function () {
    Route::middleware('web')->get('spa/{name}', fn (string $name): string => Blade::render(<<<'BLADE'
        <!DOCTYPE html>
        <html><head>@hataHead @livewireStyles</head>
        <body><h1 id="{{ $name }}">{{ $name }}</h1><a id="next" href="/spa/two" wire:navigate>next</a> @hataConsent @livewireScripts</body></html>
        BLADE, ['name' => $name]));
    $banners = 'document.querySelectorAll(".hata-consent").length';

    // left unanswered, answered on the next page, then Back: the old page comes with its banner, which goes
    $page = visit('/spa/one')->assertNoJavaScriptErrors();
    $this->waitUntil($page, BANNER_OPEN);
    $page->script('window.samePage = true');
    $page->click('#next');
    $this->waitUntil($page, 'document.querySelector("#two") !== null && '.BANNER_OPEN);
    expect($page->script($banners))->toBe(1);
    $page->click('[data-hata-consent-refuse]');
    $page->script('history.back()');
    $this->waitUntil($page, 'document.querySelector("#one") !== null');
    $this->waitUntil($page, $banners.' === 0');
    expect($page->script('document.documentElement.style.paddingBottom'))->toBe('')
        ->and($page->script('window.samePage'))->toBeTrue();

    // unanswered on both: one banner, and it answers
    $page->script('localStorage.clear()');
    $page->click('#next');
    $this->waitUntil($page, 'document.querySelector("#two") !== null && '.BANNER_OPEN);
    $page->script('history.back()');
    $this->waitUntil($page, 'document.querySelector("#one") !== null && '.BANNER_OPEN);
    usleep(200_000);
    expect($page->script($banners))->toBe(1);
    $page->click('[data-hata-consent-accept]');
    $this->waitUntil($page, STARTED.' === "first" && '.$banners.' === 0');
});

const RECORDED = '(window.recorded || []).join()';

function recorder(string $key, ?string $body = null): Tracker
{
    return counter($key)->event($body ?? "function(name,data){window.recorded=[...(window.recorded||[]),'{$key}:'+name+':'+data.value];}");
}

it('keeps the events of a page until the yes, then sends each once, those of a broken tracker aside', function () {
    Hata::trackers()->add(recorder('broken', 'function(){throw new Error("no")}')->order(1))->add(recorder('second'));

    $page = visit('/about')->assertNoJavaScriptErrors();
    $this->waitUntil($page, BANNER_OPEN);
    $page->script('window.hataTrack("view_item", { value: 1 }); window.hataTrack("add_to_cart", { value: 2 })');
    expect($page->script(RECORDED))->toBe('');

    $page->click('[data-hata-consent-accept]');
    $this->waitUntil($page, RECORDED.' === "second:view_item:1,second:add_to_cart:2"');

    $page->script('window.hataTrack("purchase", { value: 3 })');
    expect($page->script(RECORDED))->toBe('second:view_item:1,second:add_to_cart:2,second:purchase:3');
});

it('sends no event after a no', function () {
    Hata::trackers()->add(recorder('second'));

    $page = visit('/about')->assertNoJavaScriptErrors();
    $this->waitUntil($page, BANNER_OPEN);
    $page->script('window.hataTrack("view_item", { value: 1 })');
    $page->click('[data-hata-consent-refuse]');
    $page->script('window.hataTrack("add_to_cart", { value: 2 })');
    usleep(200_000);

    expect($page->script(RECORDED))->toBe('');
});

it('sends events at once when the site does not ask', function () {
    config(['hata.analytics.consent' => false]);
    Hata::trackers()->add(recorder('second'));

    $page = visit('/about')->assertNoJavaScriptErrors();
    $this->waitUntil($page, STARTED.' !== ""');
    $page->script('window.hataTrack("view_item", { value: 1 })');

    expect($page->script(RECORDED))->toBe('second:view_item:1');
});
