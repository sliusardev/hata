<?php

use App\Models\User;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Pages\Dashboard;
use Hata\Pages\Page;
use Hata\Pages\Pages;
use Hata\Support\Settings\SiteSettings;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\SelectFilter;
use Hata\Widgets\DashboardWidget;
use Hata\Widgets\WidgetEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use Tests\Fixtures\Pages\Clusters\ReportsCluster;
use Tests\Fixtures\Pages\CompanyPage;
use Tests\Fixtures\Pages\OwnViewFormPage;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Pages\SalesDashboard;
use Tests\Fixtures\Pages\SiteDashboard;
use Tests\Fixtures\Widgets\EchoWidget;
use Tests\Fixtures\Widgets\FiltersWidget;
use Tests\Fixtures\Widgets\HelloWidget;
use Tests\Fixtures\Widgets\HiddenWidget;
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
    // a site reads them as it boots
    app(SiteSettings::class)->stored();
    Hata::dashboard()->add(new DashboardWidget('hello', HelloWidget::class));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    DB::enableQueryLog();
    $html = $this->get('/admin')->assertOk()->getContent();
    $queries = DB::getQueryLog();

    // the auth middleware's permissions and roles of the user, as before the dashboard was a page, and the bell's
    // unread count (the admin has database notifications)
    expect($queries)->toHaveCount(3)
        ->and($html)->toContain('data-test="page-dashboard"')
        ->and($html)->toContain('Hello-Title')
        ->and(route('admin.dashboard'))->toEndWith('/admin')
        ->and(Route::has('admin.pages.dashboard'))->toBeFalse()
        ->and(app(Pages::class)->find('dashboard'))->toBeNull()
        ->and(app(Pages::class)->dashboardFor('admin'))->toBe(Dashboard::class);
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

        expect(app(Pages::class)->dashboardFor('admin'))->toBe(SiteDashboard::class);

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-test="dashboard-filters"', false)
            ->assertSee('Filters:{&quot;period&quot;:&quot;7d&quot;}', false)
            ->assertSee('Hello-Title');
    });
});

it('draws the header and footer widgets of a second dashboard, as any page', function () {
    withSitePages($this, [SalesDashboard::class], function (): void {
        Hata::widgets('pages.sales')->add(WidgetEntry::make(EchoWidget::class));
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'sales.view'])->create());

        $html = $this->get(route('admin.pages.sales'))->assertOk()->getContent();

        expect($html)->toContain('data-test="widget-grid"')
            ->and($html)->toContain('data-widget="echo"')
            ->and($html)->toContain('data-widget="hello"');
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
            ->and(app(Pages::class)->dashboardFor('admin'))->toBe(Dashboard::class);
    });
});

it('passes the filters form state to every widget and updates them when a filter changes', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $page = Livewire::test(SiteDashboard::class)
        ->assertSet('filters', ['period' => '7d'])
        ->assertSee('Filters:{"period":"7d"}');

    // the widget rendered with the page is handed the new state for its reactive `pageFilters` (Livewire updates it in
    // the same round trip, without a reload); the lazy one is drawn anew under a key of the new state, so it mounts with
    // it whether it had loaded or not
    $stubbed = [];
    $mounted = [];
    $offStub = on('mount.stub', function ($tag, $id, array $params) use (&$stubbed): void {
        $stubbed[] = $params['pageFilters'] ?? null;
    });
    $offMount = on('mount', function ($component, array $params, $key) use (&$mounted): void {
        $mounted[$component::class] = [$params['pageFilters'] ?? null, $key];
    });

    try {
        $page->set('filters.period', '30d')->assertSet('filters', ['period' => '30d'])->assertHasNoErrors();
    } finally {
        $offStub();
        $offMount();
    }

    expect($stubbed)->toBe([['period' => '30d']])
        ->and(array_keys($mounted))->toBe([HelloWidget::class])
        ->and($mounted[HelloWidget::class][0])->toBe(['period' => '30d'])
        ->and($mounted[HelloWidget::class][1])->toStartWith('widget-hello-');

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

it('keeps a nested filter by its dotted name, drops what no field names and keeps the default of one left out', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    session()->put('hata.dashboard.admin.dashboard.filters', ['range' => ['from' => 'kept', 'evil' => 'x'], 'gone' => 'y']);

    $page = new class extends Dashboard
    {
        public function filtersForm(): array
        {
            return [TextInput::make('range.from')->default('start'), TextInput::make('range.to')->default('end')];
        }
    };
    $page->mountHasFiltersForm();

    expect($page->filters)->toBe(['range' => ['from' => 'kept', 'to' => 'end']]);
});

it('draws no filters bar when filtersForm is empty', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-test="dashboard-filters"', false);
    Livewire::test(Dashboard::class)->assertSet('filters', []);
});

it('refuses a filter field a filters bar cannot hold', function (Closure $field, string $message) {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $page = new class extends Dashboard
    {
        public static ?Closure $field = null;

        public function filtersForm(): array
        {
            return [(self::$field)()];
        }
    };
    $page::$field = $field;

    expect(fn () => $page->getFiltersForm())->toThrow(InvalidArgumentException::class, 'The field [note] of the filters of the dashboard [dashboard] '.$message);
})->with([
    'rich text' => [fn () => RichEditor::make('note'), 'is formatted text'],
    'a media file' => [fn () => MediaFile::make('note'), 'holds media files'],
    'a gallery' => [fn () => Gallery::make('note'), 'holds media files'],
    'a repeater' => [fn () => Repeater::make('note')->schema([TextInput::make('city')]), 'holds rows (Repeater)'],
    'a builder' => [fn () => Builder::make('note')->blocks([Block::make('hero')->schema([TextInput::make('title')])]), 'holds rows (Builder)'],
    'menu items' => [fn () => MenuItems::make('note'), 'holds rows (MenuItems)'],
]);

it('shows the empty state when every listed widget is hidden by its class', function () {
    Hata::dashboard()->add(new DashboardWidget('hidden', HiddenWidget::class));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get(route('admin.dashboard'))->assertOk()
        ->assertSee(__('hata::dashboard.empty.heading'))
        ->assertDontSee('data-test="widget-grid"', false);
});

it('lists only the widgets the user may see by default', function () {
    Hata::dashboard()->add(new DashboardWidget('hello', HelloWidget::class))->add(new DashboardWidget('users', HelloWidget::class, 'users.view'));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    expect(array_map(fn (DashboardWidget $widget): string => $widget->key, (new Dashboard)->getWidgets()))->toBe(['hello']);
});

it('refuses a dashboard that declares a table or table filters', function (string $class) {
    expect(fn () => Hata::pages()->add($class))->toThrow(InvalidArgumentException::class, "The dashboard [{$class}] cannot be registered: it declares table() columns or filters()");
})->with([
    'table columns' => [TableDashboard::class],
    'table filters' => [TableFiltersDashboard::class],
]);

it('refuses a page that takes the key dashboard without being a dashboard', function () {
    expect(fn () => Hata::pages()->add(NotADashboardPage::class))->toThrow(InvalidArgumentException::class, "its key [dashboard] is the panels' dashboard");
});

class TableDashboard extends Dashboard
{
    public function key(): string
    {
        return 'table-board';
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }
}

class TableFiltersDashboard extends Dashboard
{
    public function filters(): array
    {
        return [SelectFilter::make('state')->options(['a' => 'A'])];
    }
}

class NotADashboardPage extends Page
{
    public function key(): string
    {
        return 'dashboard';
    }
}

it('refuses a dashboard replacement that would not open to every user at the panel root, and the dashboard\'s remove or modify', function (Closure $call, string $message) {
    expect($call)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a permission' => [fn () => app(Pages::class)->add((new class extends Dashboard
    {
        public function permission(): ?string
        {
            return 'reports.view';
        }
    })::class), 'declares no permission() and no cluster()'],
    'a cluster' => [fn () => app(Pages::class)->add((new class extends Dashboard
    {
        public function cluster(): ?string
        {
            return ReportsCluster::class;
        }
    })::class), 'declares no permission() and no cluster()'],
    'the same class twice' => [fn () => app(Pages::class)->add(SiteDashboard::class)->add(SiteDashboard::class), 'it is its dashboard already'],
    'remove' => [fn () => app(Pages::class)->remove('dashboard'), 'The dashboard cannot be removed'],
    'modify' => [fn () => app(Pages::class)->modify('dashboard', fn ($entry) => $entry), 'The dashboard cannot be modified'],
]);

it('refuses the browser the dashboard\'s own public methods, as for every engine base', function (string $method) {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    expect(fn () => Livewire::test(SiteDashboard::class)->call($method))
        ->toThrow(MethodNotFoundException::class);
})->with(['getWidgets', 'visibleWidgets', 'getColumns', 'filtersSessionKey']);
