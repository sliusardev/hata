<?php

namespace Tests\Fixtures;

use Hata\Support\Assets\HataAssets;
use Illuminate\Foundation\Application;
use Livewire\Livewire;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\Webpage;
use Pest\Browser\Playwright\Page;
use Tests\Fixtures\Content\LandingType;
use Tests\Fixtures\Pages\BrokenChartDashboard;
use Tests\Fixtures\Pages\ChartsDashboard;
use Tests\Fixtures\Pages\LiveFiltersDashboard;
use Tests\Fixtures\Pages\ModalSectionsPage;
use Tests\Fixtures\Pages\ToastsPage;
use Tests\Fixtures\Resources\BrowserMachineResource;
use Tests\Fixtures\Resources\OrderedSectionResource;
use Tests\Fixtures\Widgets\BrokenChartWidget;
use Tests\Fixtures\Widgets\FiltersWidget;
use Tests\Fixtures\Widgets\HelloWidget;
use Tests\Fixtures\Widgets\LazyFiltersWidget;
use Tests\Fixtures\Widgets\SalesChartWidget;
use Tests\TestCase;

/**
 * The browser suite's case: a real browser (Playwright, through Pest's browser plugin) against the application served
 * in this process, so the test's transaction and its database are the pages' too. Hata's built assets (`dist/`) are
 * linked into this process's public folder where a site's `hata-assets` publish puts them, so the suite tests what is
 * committed: run `npm run build` first after a change to `resources/js` or `resources/css`.
 */
abstract class BrowserTestCase extends TestCase
{
    /**
     * The fixture content types and pages a browser test opens are listed before the routes load, so the admin's content routes
     * take their keys (a page opened in the browser goes through the router, which a Livewire test skips); the suite's
     * setUp() then leaves the pages type alone as everywhere, and a test registers the type it opens.
     *
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('hata.content.types', [...(array) $app['config']->get('hata.content.types'), LandingType::class]);
        // machines with a folded section and the tags manager; sections put in order by hand
        $app['config']->set('hata.resources', [...(array) $app['config']->get('hata.resources'), BrowserMachineResource::class, OrderedSectionResource::class]);
        // second dashboards (their own keys, so the admin's stays Hata's): a filter and a lazy widget; a chart; a broken chart;
        // a page that sends toasts; a page with sections in dialogs
        $app['config']->set('hata.pages', [...(array) $app['config']->get('hata.pages'), LiveFiltersDashboard::class, ChartsDashboard::class, BrokenChartDashboard::class, ToastsPage::class, ModalSectionsPage::class]);
        $app->booted(function (): void {
            // fixture components live outside the host's Livewire namespace: named here, so updates find them
            HelloWidget::register();
            Livewire::component('test-live-filters-dashboard', LiveFiltersDashboard::class);
            Livewire::component('test-lazy-filters-widget', LazyFiltersWidget::class);
            Livewire::component('test-filters-widget', FiltersWidget::class);
            Livewire::component('test-charts-dashboard', ChartsDashboard::class);
            Livewire::component('test-sales-chart-widget', SalesChartWidget::class);
            Livewire::component('test-broken-chart-dashboard', BrokenChartDashboard::class);
            Livewire::component('test-broken-chart-widget', BrokenChartWidget::class);
            Livewire::component('test-toasts-page', ToastsPage::class);
            Livewire::component('test-modal-sections-page', ModalSectionsPage::class);
        });
    }

    protected function setUp(): void
    {
        parent::setUp();

        $published = public_path(HataAssets::DIRECTORY);

        if (! file_exists($published)) {
            @mkdir(dirname($published), 0755, true);
            symlink(dirname(__DIR__, 2).'/dist', $published);
        }
    }

    /**
     * Waits until a JavaScript expression of the page is true (a Livewire answer drawn, a list reordered).
     */
    protected function waitUntil(AwaitableWebpage|Webpage $page, string $expression): AwaitableWebpage|Webpage
    {
        $this->pageOf($page)->waitForFunction("() => {$expression}");

        return $page;
    }

    /**
     * Drags with the pointer, as a hand does: from the middle of `$from` to a point of `$to` (`$x`, `$y` from its top
     * left corner, a negative `$y` from its bottom; its middle when null), the pointer passing through several moves on
     * the way.
     */
    protected function dragTo(AwaitableWebpage|Webpage $page, string $from, string $to, ?float $x = null, ?float $y = null): AwaitableWebpage|Webpage
    {
        $playwright = $this->pageOf($page);
        $options = ['steps' => 12];

        if ($x !== null || $y !== null) {
            $box = $playwright->locator($to)->boundingBox();
            $y ??= $box['height'] / 2;
            $options['targetPosition'] = ['x' => $x ?? $box['width'] / 2, 'y' => $y < 0 ? $box['height'] + $y : $y];
        }

        $playwright->locator($from)->dragTo($playwright->locator($to), $options);

        return $page;
    }

    /**
     * The data attribute `$data` of every element matching `$selector`, in the page's order.
     *
     * @return list<string>
     */
    protected function listed(AwaitableWebpage|Webpage $page, string $selector, string $data = 'id'): array
    {
        return $page->script('Array.from(document.querySelectorAll('.json_encode($selector).')).map((element) => element.dataset['.json_encode($data).'])');
    }

    /**
     * Reloads the page with a script that runs before the page's own (one that holds back requests, say).
     */
    protected function withInitScript(AwaitableWebpage|Webpage $page, string $script): void
    {
        $this->pageOf($page)->context()->addInitScript($script);
        $this->pageOf($page)->reload();
    }

    /**
     * The plugin's Playwright page behind a webpage, for what its API does not offer (a drag in steps, a wait on a
     * script). It reads the webpage's private `$page`, which is why `pestphp/pest-plugin-browser` is held at `~5.3.0`
     * in composer.json: check this on an update of the plugin.
     */
    private function pageOf(AwaitableWebpage|Webpage $page): Page
    {
        return (fn (): Page => $this->page)->call($page);
    }
}
