<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Hata\Hata;
use Hata\Widgets\NoticeWidget\NoticeAction;
use Hata\Widgets\WidgetEntry;
use Tests\Fixtures\Pages\LiveFiltersDashboard;
use Tests\Fixtures\Widgets\ServiceNoticeWidget;

beforeEach(function () {
    ServiceNoticeWidget::forget();
    LiveFiltersDashboard::$more = [];
    seedRolesAndPermissions();

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

// whether the grid the notice sits in takes no room
const GRID_GONE = '(() => { const g = document.querySelector("[data-widget=service-notice]").closest(".hata-widget-grid"); return getComputedStyle(g).display === "none" && g.getBoundingClientRect().height === 0; })()';

// whether the notice takes room on the page
const NOTICE_SHOWN = 'getComputedStyle(document.querySelector("[data-test=notice]")).display !== "none" && document.querySelector("[data-widget=service-notice]").getBoundingClientRect().height > 0';

it('hides a dismissed notice and its cell, and keeps it hidden on the next visit, before the page is painted', function () {
    ServiceNoticeWidget::$dismissible = true;
    ServiceNoticeWidget::$tone = 'warning';
    ServiceNoticeWidget::$links = [NoticeAction::make('Read-More')->url('https://example.com', shouldOpenInNewTab: true)];
    Hata::widgets('pages.reports')->add(WidgetEntry::make(ServiceNoticeWidget::class));

    $page = visit(route('admin.pages.reports'))->assertNoJavaScriptErrors()->assertSee('Service-Message');
    expect($page->script(NOTICE_SHOWN))->toBeTrue();

    $page->click('[data-test=notice-dismiss]');
    $this->waitUntil($page, '!('.NOTICE_SHOWN.')');
    // the notice was the page's one header widget: its grid takes no room either
    expect($page->script(GRID_GONE))->toBeTrue();

    // on the next visit the inline script hides it while the page is parsed, so it is hidden at the first paint: a
    // script run before the page's own records whether it was ever shown
    $this->withInitScript($page, <<<'JS'
        window.noticeEverShown = false;
        new MutationObserver(() => {
            const notice = document.querySelector('[data-test=notice]');
            if (notice && notice.isConnected && !notice.hasAttribute('data-hata-hidden') && notice.querySelector('[data-flux-callout]')) window.noticeEverShown = true;
        }).observe(document, { childList: true, subtree: true });
        JS);
    $page = $page->navigate(route('admin.pages.reports'));
    $this->waitUntil($page, 'document.readyState === "complete"');
    expect($page->script('window.noticeEverShown'))->toBeFalse()
        ->and($page->script(NOTICE_SHOWN))->toBeFalse()
        ->and($page->script('getComputedStyle(document.querySelector("[data-widget=service-notice]")).display'))->toBe('none');
});

it('keeps a dismissed notice hidden when a dashboard filter re-renders it', function () {
    ServiceNoticeWidget::$dismissible = true;
    LiveFiltersDashboard::$more = [ServiceNoticeWidget::class];

    $page = visit(route('admin.pages.live-board'))->assertNoJavaScriptErrors()->assertSee('Service-Message');
    $page->click('[data-test=notice-dismiss]');
    $this->waitUntil($page, '!('.NOTICE_SHOWN.')');

    // the filter is a reactive prop of every widget: the notice is rendered again and morphed
    $page->select('[data-test="field-period"] select', '30d');
    $this->waitUntil($page, 'document.querySelector("[data-widget=filters] p")?.textContent.includes("30d")');
    usleep(300_000);

    expect($page->script(NOTICE_SHOWN))->toBeFalse()
        ->and($page->script('document.querySelector("[data-test=notice]").hasAttribute("data-hata-hidden")'))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});
