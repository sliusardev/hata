<?php

use App\Models\User;
use Hata\Forms\Components\RichEditor;
use Hata\Hata;
use Hata\Pages\Dashboard;
use Hata\Pages\Pages;
use Hata\Widgets\DashboardWidget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Fixtures\Pages\CompanyPage;
use Tests\Fixtures\Pages\OwnViewFormPage;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Pages\SalesDashboard;
use Tests\Fixtures\Pages\SiteDashboard;
use Tests\Fixtures\Widgets\FiltersWidget;
use Tests\Fixtures\Widgets\HelloWidget;
use Tests\TestCase;

use function Livewire\on;

beforeEach(function () {
    seedRolesAndPermissions();
    HelloWidget::register();
});

/**
 * @param  list<class-string>  $pages  the site's pages besides the suite's own
 */
function withSitePages(TestCase $case, array $pages, Closure $test): void
{
    withBootConfig($case, ['hata.pages' => [ReportsPage::class, CompanyPage::class, OwnViewFormPage::class, ...$pages]], function () use ($test): void {
        HelloWidget::register();
        $test();
    });
}

it('serves the dashboard page at the panel root with no query', function () {
    Hata::dashboard()->add(new DashboardWidget('hello', HelloWidget::class));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    DB::enableQueryLog();
    $html = $this->get('/admin')->assertOk()->getContent();
    $queries = DB::getQueryLog();

    // the auth middleware's permissions and roles of the user, as before the dashboard was a page
    expect($queries)->toHaveCount(2)
        ->and($html)->toContain('data-test="page-dashboard"')
        ->and($html)->toContain('Hello-Title')
        ->and(route('admin.dashboard'))->toEndWith('/admin')
        ->and(Route::has('admin.pages.dashboard'))->toBeFalse()
        ->and(app(Pages::class)->find('dashboard')?->class)->toBe(Dashboard::class);
});

it('keeps one dashboard item in the menu', function () {
    $user = User::factory()->withPermissions(['admin.access'])->create();

    $keys = [];

    foreach (Hata::menu()->for($user) as $group) {
        foreach ($group['items'] as $item) {
            $keys[] = $item->key;
        }
    }

    expect($keys)->toContain('dashboard')->not->toContain('pages.dashboard');
});

it('lets a site replace the dashboard by registering its own page with the key dashboard', function () {
    withSitePages($this, [SiteDashboard::class], function (): void {
        $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

        expect(app(Pages::class)->find('dashboard')?->class)->toBe(SiteDashboard::class);

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-test="dashboard-filters"', false)
            ->assertSee('Filters:{&quot;period&quot;:&quot;7d&quot;}', false)
            ->assertSee('Hello-Title');
    });
});

it('serves a second dashboard as a Hata page with its own widgets', function () {
    withSitePages($this, [SalesDashboard::class], function (): void {
        $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
        $this->get(route('admin.pages.sales'))->assertForbidden();

        $this->actingAs(User::factory()->withPermissions(['admin.access', 'sales.view'])->create());

        $html = $this->get(route('admin.pages.sales'))->assertOk()->getContent();

        expect(route('admin.pages.sales'))->toEndWith('/admin/sales')
            ->and($html)->toContain('data-test="page-sales"')
            ->and($html)->toContain('data-widget="hello"')
            ->and($html)->toContain('Hello-Title')
            ->and(app(Pages::class)->find('dashboard')?->class)->toBe(Dashboard::class);
    });
});

it('passes the filters form state to every widget and updates them when a filter changes', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $page = Livewire::test(SiteDashboard::class)
        ->assertSet('filters', ['period' => '7d'])
        ->assertSee('Filters:{"period":"7d"}');

    // each widget drawn already is handed the new state for its reactive `pageFilters` when the page re-renders
    // (Livewire then updates it in the same round trip, without a reload)
    $passed = [];
    $off = on('mount.stub', function ($tag, $id, array $params) use (&$passed): void {
        $passed[] = $params['pageFilters'] ?? null;
    });

    try {
        $page->set('filters.period', '30d')->assertSet('filters', ['period' => '30d'])->assertHasNoErrors();
    } finally {
        $off();
    }

    expect($passed)->toBe([['period' => '30d'], ['period' => '30d']]);

    Livewire::test(FiltersWidget::class, ['pageFilters' => ['period' => '30d']])->assertSee('Filters:{"period":"30d"}');
});

it('keeps the filters in the session per dashboard', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    Livewire::test(SiteDashboard::class)->set('filters.period', '30d');

    expect(session('hata.dashboard.admin.dashboard.filters'))->toBe(['period' => '30d']);

    Livewire::test(SiteDashboard::class)
        ->assertSet('filters', ['period' => '30d'])
        ->assertSee('Filters:{"period":"30d"}');

    // another dashboard keeps its own
    expect((new SalesDashboard)->filtersSessionKey())->toBe('hata.dashboard.admin.sales.filters');
});

it('drops a kept filter value that is no longer an option', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    session()->put('hata.dashboard.admin.dashboard.filters', ['period' => '90d', 'gone' => 'x']);

    Livewire::test(SiteDashboard::class)
        ->assertSet('filters', ['period' => '7d'])
        ->assertHasNoErrors()
        ->assertSee('Filters:{"period":"7d"}')
        // a forged value is dropped too, and not kept
        ->set('filters.period', 'forever')
        ->assertSet('filters', ['period' => '7d'])
        ->assertHasNoErrors();

    expect(session('hata.dashboard.admin.dashboard.filters'))->toBe(['period' => '7d']);
});

it('draws no filters bar when filtersForm is empty', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-test="dashboard-filters"', false);
    Livewire::test(Dashboard::class)->assertSet('filters', []);
});

it('refuses a filter field a filters bar cannot hold', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $page = new class extends Dashboard
    {
        public function filtersForm(): array
        {
            return [RichEditor::make('note')];
        }
    };

    expect(fn () => $page->getFiltersForm())->toThrow(InvalidArgumentException::class, 'The field [note] of the filters of the dashboard [dashboard] is formatted text');
});
