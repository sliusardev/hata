<?php

use Hata\Analytics\Tracker;
use Hata\Hata;
use Hata\Models\Entry;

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
