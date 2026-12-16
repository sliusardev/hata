<?php

use App\Models\User;
use Hata\Enums\SystemRole;

beforeEach(function () {
    seedRolesAndPermissions();

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

const LAZY_FILTERS = 'document.querySelector("[data-test=lazy-filters]")?.textContent';

// the widget rendered with the page (`$isLazy` false), which takes the change through its reactive props
const EAGER_FILTERS = 'document.querySelector("[data-widget=filters] p")?.textContent.trim()';

// holds every lazy load (a Livewire request calling `__lazyLoad`) until `window.releaseLazyLoads()`
const HOLD_LAZY_LOADS = <<<'JS'
    (() => {
        let release;
        const released = new Promise((resolve) => (release = resolve));
        const fetch = window.fetch;
        window.heldLazyLoads = 0;
        window.releaseLazyLoads = () => release();
        window.fetch = async (url, options) => {
            if (String(options?.body ?? '').includes('__lazyLoad')) {
                window.heldLazyLoads++;
                await released;
            }

            return fetch(url, options);
        };
    })();
    JS;

it('shows a lazy widget the filter changed after it loaded', function () {
    $page = visit(route('admin.pages.live-board'))->assertNoJavaScriptErrors();

    // loaded right after the page, without scrolling to it
    $this->waitUntil($page, LAZY_FILTERS.' === \'{"period":"7d"}\'');

    $page->select('[data-test="field-period"] select', '30d');

    $this->waitUntil($page, LAZY_FILTERS.' === \'{"period":"30d"}\'');
    $this->waitUntil($page, EAGER_FILTERS.' === \'Filters:{"period":"30d"}\'');
    $page->assertNoJavaScriptErrors();
});

it('shows a lazy widget the filter changed before it loaded', function () {
    $page = visit(route('admin.pages.live-board'))->assertNoJavaScriptErrors();
    $this->withInitScript($page, HOLD_LAZY_LOADS);

    // the lazy widget's load is on its way, not answered: its placeholder holds the filters it was drawn with
    $this->waitUntil($page, 'window.heldLazyLoads === 1');
    expect($page->script('document.querySelector("[data-test=lazy-filters]") === null'))->toBeTrue();

    $page->select('[data-test="field-period"] select', '90d');
    $this->waitUntil($page, EAGER_FILTERS.' === \'Filters:{"period":"90d"}\'');

    $page->script('window.releaseLazyLoads()');

    $this->waitUntil($page, LAZY_FILTERS.' === \'{"period":"90d"}\'');
    // and it stays there once every request is answered
    usleep(1_000_000);
    expect($page->script(LAZY_FILTERS))->toBe('{"period":"90d"}')
        ->and($page->script(EAGER_FILTERS))->toBe('Filters:{"period":"90d"}');
    $page->assertNoJavaScriptErrors();
});
