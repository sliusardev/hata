<?php

use App\Models\Order;
use App\Models\User;
use Hata\Hata;
use Hata\Support\Admin\Lists\BulkAction;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Testing\AssertsListQueries;
use Livewire\Livewire;
use Tests\Fixtures\Widgets\LatestOrdersWidget;
use Tests\Fixtures\Widgets\PlanetsTableWidget;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    LatestOrdersWidget::$pages = 5;
    LatestOrdersWidget::$allowArchive = true;
    LatestOrdersWidget::$archived = [];
    PlanetsTableWidget::$rows = [];
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

/**
 * Orders titled `Order-1` … `Order-<count>`, the last one the newest.
 */
function widgetOrders(int $count, int $from = 1): void
{
    foreach (range($from, $from + $count - 1) as $i) {
        Order::query()->create(['title' => "Order-{$i}"]);
    }
}

it('draws its columns and the newest rows of its query in the card, five to a page', function () {
    widgetOrders(7);

    Livewire::test(LatestOrdersWidget::class)
        ->assertSee('Latest-Orders')
        ->assertSee('Order-Title')
        ->assertSee('Placed-At')
        ->assertSeeInOrder(['Order-7', 'Order-6', 'Order-3'])
        ->assertDontSee('Order-2<', false)
        ->assertSeeHtml('wire:click="nextPage(\'page\')"')
        ->call('nextPage')
        ->assertSee('Order-2')
        ->assertDontSee('Order-7');
});

it('keeps its sort and page out of the address', function () {
    widgetOrders(7);

    Livewire::withQueryParams(['sort' => 'title', 'dir' => 'asc', 'page' => 2])->test(LatestOrdersWidget::class)
        ->assertSeeInOrder(['Order-7', 'Order-6'])
        ->call('sortBy', 'title')
        ->assertSeeInOrder(['Order-1', 'Order-2'])
        ->assertSet('tableSortColumn', 'title');
});

it('shows every row without pagination when perPage() is false', function () {
    LatestOrdersWidget::$pages = false;
    widgetOrders(7);

    Livewire::test(LatestOrdersWidget::class)
        ->assertSee('Order-1')
        ->assertSee('Order-7')
        ->assertDontSeeHtml('nextPage(');
});

it('draws records() that are not rows, and its own empty state', function () {
    Livewire::test(PlanetsTableWidget::class)
        ->assertSee('No-Planets-Heading')
        ->assertSee('No-Planets-Text');

    PlanetsTableWidget::$rows = ['mars' => ['name' => 'Mars', 'moons' => 2], 'earth' => ['name' => 'Earth', 'moons' => 1]];

    Livewire::test(PlanetsTableWidget::class)
        ->assertSeeInOrder(['Planet-Name', 'Mars', 'Earth'])
        ->assertDontSee('No-Planets-Heading');
});

it('links the first column to getRecordUrl()', function () {
    widgetOrders(1);
    $order = Order::query()->first();

    Livewire::test(LatestOrdersWidget::class)
        ->assertSeeHtml('href="https://example.com/orders/'.$order->id.'"');
});

it('runs a record action on the live widget, and refuses it where it is not allowed', function () {
    widgetOrders(2);
    $order = Order::query()->first();

    Livewire::test(LatestOrdersWidget::class)
        ->assertSee('Archive-Action')
        ->call('runRowAction', 'archive', $order->id)
        ->assertDispatched('toast-show');

    expect(LatestOrdersWidget::$archived)->toBe([[$order->id, LatestOrdersWidget::class]]);

    LatestOrdersWidget::$allowArchive = false;

    Livewire::test(LatestOrdersWidget::class)
        ->call('runRowAction', 'archive', $order->id)
        ->assertForbidden();

    expect(LatestOrdersWidget::$archived)->toHaveCount(1);
});

it('compiles its columns under widgets.<key>, where a module adds one', function () {
    widgetOrders(1);
    Hata::columns('widgets.latest-orders')->add(new TableColumn('channel', 'Channel-Column', fn (): string => 'Channel-Value', order: 15));

    Livewire::test(LatestOrdersWidget::class)
        ->assertSeeInOrder(['Order-Title', 'Channel-Column', 'Placed-At'])
        ->assertSee('Channel-Value');
});

it('lets a module change and remove its own columns by key', function () {
    widgetOrders(1);
    Hata::columns('widgets.latest-orders')
        ->modify('title', fn (TableColumn $column): TableColumn => $column->with(label: 'Renamed-Title'))
        ->remove('created_at');

    Livewire::test(LatestOrdersWidget::class)
        ->assertSee('Renamed-Title')
        ->assertDontSee('Placed-At');
});

it('has no search, filters bar or bulk bar, even when a module aims one at it', function () {
    widgetOrders(2);
    Hata::filters('widgets.latest-orders')->add(new TableFilter('mine', 'Mine', fn (): array => ['1' => 'Yes'], fn () => null));
    Hata::bulkActions('widgets.latest-orders')->add(new BulkAction('wipe', 'Wipe', 'trash', 'App\\Wipe'));

    Livewire::test(LatestOrdersWidget::class)
        ->assertDontSeeHtml('data-test="list-search"')
        ->assertDontSeeHtml('data-test="list-filter-mine"')
        ->assertDontSeeHtml('data-test="bulk-bar"')
        ->assertDontSeeHtml('data-test="select-all"');
});

it('reads its rows with the same queries whatever their number', function () {
    LatestOrdersWidget::$pages = false;

    $this->assertListQueriesStable(
        fn (int $count) => widgetOrders($count, Order::query()->count() + 1),
        fn () => Livewire::test(LatestOrdersWidget::class)->html(),
    );
});
