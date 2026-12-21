<?php

use App\Models\Order;
use App\Models\User;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use Tests\Fixtures\Widgets\LatestOrdersWidget;
use Tests\Fixtures\Widgets\OrdersStatsWidget;
use Tests\Fixtures\Widgets\PlanetsTableWidget;
use Tests\Fixtures\Widgets\SalesChartWidget;
use Tests\Fixtures\Widgets\ServiceNoticeWidget;

beforeEach(function () {
    seedRolesAndPermissions();
    LatestOrdersWidget::$pages = 5;
    LatestOrdersWidget::$allowArchive = true;
    LatestOrdersWidget::$only = null;
    LatestOrdersWidget::$limit = null;
    LatestOrdersWidget::$archived = [];
    PlanetsTableWidget::$rows = ['mars' => ['name' => 'Mars', 'moons' => 2, 'secret' => 'Hidden-Base']];
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

it('refuses the browser a table widget\'s records and declaration, as Livewire refuses a missing one', function (string $widget, string $method) {
    Order::query()->create(['title' => 'Order-1']);

    expect(fn () => Livewire::test($widget)->call($method))->toThrow(MethodNotFoundException::class);
})->with([LatestOrdersWidget::class, PlanetsTableWidget::class])->with([
    'records', 'getTableRecords', 'getEloquentQuery', 'table', 'recordActions', 'newModel', 'recordClass', 'perPage',
    'tableRecords', 'tableRecordsAll', 'tableSort', 'listColumns', 'listFilters', 'actionsIn', 'visibleActionsIn', 'listRecordActions', 'listHasActions', 'listActionContext', 'mountedActionModals', 'claimActionModals', 'findActionRecord', 'mountedActionStack', 'getPage',
    'getHeading', 'render', 'placeholder', 'bootAuthorizesWidget', 'updatedFilters',
]);

it('refuses the browser the public methods of every other widget base', function (string $widget, string $method) {
    expect(fn () => Livewire::test($widget)->call($method))->toThrow(MethodNotFoundException::class);
})->with([
    'a chart' => [SalesChartWidget::class, 'getHeading'],
    'a chart\'s render' => [SalesChartWidget::class, 'render'],
    'stats' => [OrdersStatsWidget::class, 'getDescription'],
    'stats\' polling' => [OrdersStatsWidget::class, 'getPollingInterval'],
    'a notice\'s message' => [ServiceNoticeWidget::class, 'getMessage'],
    'a notice\'s actions' => [ServiceNoticeWidget::class, 'getActions'],
]);

it('still lets the browser sort, page and run a table widget\'s row actions', function () {
    foreach (range(1, 7) as $i) {
        Order::query()->create(['title' => "Order-{$i}"]);
    }
    $order = Order::query()->firstOrFail();

    Livewire::test(LatestOrdersWidget::class)
        ->call('sortBy', 'title')->assertOk()
        ->call('nextPage')->assertOk()
        ->call('previousPage')->assertOk()
        ->call('gotoPage', 2)->assertOk()
        ->call('setPage', 1)->assertOk()
        ->call('resetPage')->assertOk()
        ->mountAction('archive', record: $order->id)->assertOk()
        ->callAction('archive', record: $order->id)->assertOk()
        ->call('$refresh')->assertOk();

    // archive asks for no confirmation, so mounting it runs it as callAction does
    expect(LatestOrdersWidget::$archived)->toHaveCount(2);
});

it('still lets the browser change a chart\'s filter', function () {
    Livewire::test(SalesChartWidget::class)->set('filter', 'week')->assertOk()->assertSet('filter', 'week');
});
