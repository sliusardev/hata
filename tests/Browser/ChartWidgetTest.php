<?php

use App\Models\User;
use Hata\Enums\SystemRole;

beforeEach(function () {
    seedRolesAndPermissions();

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

const CHART_CANVAS = 'document.querySelector("[data-widget=sales-chart] canvas")';

// whether the canvas has a pixel drawn
const CHART_DRAWN = <<<'JS'
    (() => {
        const canvas = document.querySelector('[data-widget=sales-chart] canvas');
        if (!canvas || canvas.width === 0 || canvas.height === 0) return false;
        const pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
        for (let alpha = 3; alpha < pixels.length; alpha += 4) if (pixels[alpha] !== 0) return true;
        return false;
    })()
    JS;

// whether the page requested the Chart.js chunk
const CHART_CHUNK_LOADED = 'performance.getEntriesByType("resource").some((entry) => /\/assets\/chart-[^/]*\.js$/.test(entry.name))';

it('draws a line chart on its canvas', function () {
    $page = visit(route('admin.pages.charts-board'))->assertNoJavaScriptErrors();

    $this->waitUntil($page, CHART_DRAWN);
    expect($page->script(CHART_CHUNK_LOADED))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

it('takes a changed filter into the same canvas', function () {
    $page = visit(route('admin.pages.charts-board'))->assertNoJavaScriptErrors();
    $this->waitUntil($page, CHART_DRAWN);
    $page->script('window.chartCanvas = '.CHART_CANVAS.'; window.chartPixels = window.chartCanvas.toDataURL()');

    $page->select('[data-widget="sales-chart"] select', 'year');

    $this->waitUntil($page, 'document.querySelector("[data-widget=sales-chart] [data-chart-config]").dataset.chartConfig.includes("Sales-year")');
    // redrawn with the falling line, on the canvas it had
    $this->waitUntil($page, CHART_CANVAS.'.toDataURL() !== window.chartPixels');
    expect($page->script(CHART_CANVAS.' === window.chartCanvas'))->toBeTrue()
        ->and($page->script('document.querySelectorAll("[data-widget=sales-chart] canvas").length'))->toBe(1);
    $page->assertNoJavaScriptErrors();
});

it('never loads the chart script on a page of stats', function () {
    $page = visit(route('admin.dashboard'))->assertNoJavaScriptErrors();

    // the content widget's stats, loaded after the page
    $this->waitUntil($page, 'document.querySelector("[data-widget=content] [data-test=stat]") !== null');
    // every lazy widget in (no placeholder left), so any chart there is would have asked for the chunk by now
    $this->waitUntil($page, 'document.querySelector("[data-widget] [aria-busy=true]") === null');

    expect($page->script(CHART_CHUNK_LOADED))->toBeFalse();
    $page->assertNoJavaScriptErrors();
});

it('reports a chart whose config throws, not leaving the card blank in silence', function () {
    $page = visit(route('admin.pages.broken-chart-board'))->assertSee('Broken-Chart');
    $this->withInitScript($page, <<<'JS'
        window.chartErrors = [];
        const error = console.error;
        console.error = (...args) => {
            window.chartErrors.push(args.map((arg) => String(arg?.message ?? arg)).join(' '));
            error(...args);
        };
        JS);

    $this->waitUntil($page, 'window.chartErrors.some((line) => line.includes("broken-chart-options"))');
    expect($page->script('window.chartErrors.join("|")'))->toContain('the chart could not be drawn');
});
