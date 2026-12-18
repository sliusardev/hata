<?php

use App\Models\Order;
use App\Models\User;
use Hata\Actions\Action;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Set;
use Hata\Hata;
use Hata\Panels\CurrentPanel;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Testing\AssertsListQueries;
use Hata\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Tests\Fixtures\Widgets\LatestOrdersWidget;
use Tests\Fixtures\Widgets\PlanetsTableWidget;
use Tests\Fixtures\Widgets\RecordNotesWidget;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    LatestOrdersWidget::$pages = 5;
    LatestOrdersWidget::$allowArchive = true;
    LatestOrdersWidget::$only = null;
    LatestOrdersWidget::$limit = null;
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

it('re-orders the same limited rows when a sort is chosen on an unpaged widget, never reading other ones', function () {
    LatestOrdersWidget::$pages = false;
    LatestOrdersWidget::$limit = 3;
    // Order-10 is the newest: by title it would sort first among all of them, and must not come in
    widgetOrders(10);

    Livewire::test(LatestOrdersWidget::class)
        ->assertSeeInOrder(['Order-10', 'Order-9', 'Order-8'])
        ->call('sortBy', 'title')
        ->assertSet('tableSortColumn', 'title')
        ->assertSeeInOrder(['Order-10', 'Order-8', 'Order-9'])
        ->assertDontSee('Order-1<', false)
        ->call('sortBy', 'title')
        ->assertSeeInOrder(['Order-9', 'Order-8', 'Order-10'])
        ->assertDontSee('Order-7<', false);
});

it('orders the rows of an unpaged widget in the language\'s order, Cyrillic included', function () {
    LatestOrdersWidget::$pages = false;
    foreach (['Ярослав', 'Іван', 'абетка', 'Борис'] as $title) {
        Order::query()->create(['title' => $title]);
    }

    $html = Livewire::test(LatestOrdersWidget::class)->call('sortBy', 'title')->html();

    $at = array_map(fn (string $title): int|false => preg_match('/>\s*'.$title.'\s*</u', $html, $m, PREG_OFFSET_CAPTURE) === 1 ? $m[0][1] : false, ['абетка', 'Борис', 'Іван', 'Ярослав']);
    expect($at)->not->toContain(false)
        ->and($at)->toBe(collect($at)->sort()->values()->all());
});

it('orders Ukrainian and Russian letters by the alphabet without ext-intl too', function () {
    $compare = new ReflectionMethod(TableWidget::class, 'compareSortValues');
    $words = ['Ярослав', 'Їжак', 'Іван', 'Євген', 'ґанок', 'Борис', 'Эдуард', 'абетка', 'Zeta', 'alpha'];

    usort($words, fn (string $a, string $b): int => $compare->invoke(null, $a, $b, null));

    expect($words)->toBe(['alpha', 'Zeta', 'абетка', 'Борис', 'ґанок', 'Євген', 'Іван', 'Їжак', 'Эдуард', 'Ярослав']);
});

it('sorts the rows of an unpaged widget by an enum\'s value, a date\'s time and markup\'s text', function () {
    $sortValue = new ReflectionMethod(TableWidget::class, 'sortValue');
    $column = fn (string $key, ?Closure $value = null) => new TableColumn($key, $key, $value ?? fn () => null, sort: fn () => null);
    $context = new ListContext('widgets.test', null);
    $record = new Order(['title' => 'x']);
    $record->setRawAttributes(['title' => 'x', 'created_at' => '2026-12-17 10:00:00']);

    expect($sortValue->invoke(null, $record, $column('created_at'), $context))->toEqual(strtotime('2026-12-17 10:00:00 UTC'))
        ->and($sortValue->invoke(null, $record, $column('state', fn () => WidgetSortState::Open), $context))->toBe('open')
        ->and($sortValue->invoke(null, $record, $column('badge', fn () => new HtmlString('<b>Bold &amp; tall</b>')), $context))->toBe('Bold & tall')
        ->and($sortValue->invoke(null, $record, $column('empty', fn () => ''), $context))->toBeNull();
});

enum WidgetSortState: string
{
    case Open = 'open';
}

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
        ->callAction('archive', record: $order->id)
        ->assertNotified();

    expect(LatestOrdersWidget::$archived)->toBe([[$order->id, LatestOrdersWidget::class]]);

    LatestOrdersWidget::$allowArchive = false;

    Livewire::test(LatestOrdersWidget::class)
        ->callAction('archive', record: $order->id)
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

it('has no search, filters bar or bulk bar', function () {
    widgetOrders(2);

    Livewire::test(LatestOrdersWidget::class)
        ->assertDontSeeHtml('data-test="list-search"')
        ->assertDontSeeHtml('data-test="list-filter-')
        ->assertDontSeeHtml('data-test="bulk-bar"')
        ->assertDontSeeHtml('data-test="select-all"');
});

it('refuses a filter, a bulk action or a form card aimed at a table widget, which reads none', function (string $registry) {
    Hata::{$registry}('widgets.latest-orders');
})->with(['filters', 'bulkActions', 'formCards'])->throws(LogicException::class, 'a table widget reads only its columns, record actions and toolbar actions');

it('runs nothing for a record outside its query', function () {
    widgetOrders(2);
    LatestOrdersWidget::$only = 'Order-1';
    $outside = Order::query()->where('title', 'Order-2')->first();

    Livewire::test(LatestOrdersWidget::class)
        ->assertDontSee('Order-2')
        ->callAction('archive', record: $outside->id)
        ->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));

    expect(LatestOrdersWidget::$archived)->toBe([]);
});

it('reaches only the records the panel lets it, its table empty and a row action refused', function () {
    widgetOrders(2);
    $order = Order::query()->firstOrFail();
    $owners = [];
    // the seam tenancy will use: every record query of the engine in the admin finds nothing
    Hata::panel('admin')->modifyRecordQueryUsing(function ($query, $owner) use (&$owners) {
        $owners[] = $owner::class;

        return $query->whereRaw('1 = 0');
    });

    // as the admin's route and Livewire's update route (persistent `ServePanel`) set it
    app(CurrentPanel::class)->set(Hata::panel('admin'));

    try {
        Livewire::test(LatestOrdersWidget::class)
            ->assertDontSee('Order-1')
            ->assertDontSee('Order-2')
            ->assertSee(__('hata::resources.table.empty.title'))
            ->callAction('archive', record: $order->id)
            ->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
    } finally {
        Hata::panel('admin')->modifyRecordQueryUsing(null);
    }

    expect(LatestOrdersWidget::$archived)->toBe([])
        ->and(array_unique($owners))->toBe([LatestOrdersWidget::class]);
});

it('runs a row action a module adds under widgets.<key>', function () {
    widgetOrders(1);
    $order = Order::query()->first();
    $ran = [];
    Hata::recordActions('widgets.latest-orders')->add(Action::make('ping')->label('Ping-Action')->icon('bolt')->action(function (Model $record) use (&$ran): string {
        $ran[] = $record->getKey();

        return 'Pinged';
    }));

    Livewire::test(LatestOrdersWidget::class)
        ->assertSee('Ping-Action')
        ->callAction('ping', record: $order->id)
        ->assertNotified();

    expect($ran)->toBe([$order->id]);
});

it('names the mounted row\'s record in its modal among several rows, and runs a live field\'s hook in its form', function () {
    widgetOrders(3);
    $third = Order::query()->where('title', 'Order-3')->firstOrFail();
    Hata::recordActions('widgets.latest-orders')
        ->add(Action::make('describe')->requiresConfirmation()->modalDescription(fn (Model $record): string => 'About '.$record->getAttribute('title'))->action(fn () => null))
        ->add(Action::make('rename')
            ->schema([
                TextInput::make('title')->live()->afterStateUpdated(fn (?string $state, Set $set) => $set('code', strtoupper((string) $state))),
                TextInput::make('code')->required(fn (?Model $record): bool => $record !== null),
            ])
            ->action(fn () => null));

    $component = Livewire::test(LatestOrdersWidget::class)->mountAction('describe', record: $third->id);

    expect($component->html())->toContain('About Order-3')->not->toContain('About Order-1')->not->toContain('About Order-2');

    $component->callMountedAction()
        ->mountAction('rename', record: $third->id)
        ->callMountedAction()
        ->assertHasActionErrors(['code'])
        ->set('mountedActionsData.0.title', 'abc')
        ->assertSet('mountedActionsData.0.code', 'ABC');
});

it('reads its columns for each instance, so two of one widget show their own record', function () {
    Order::query()->create(['title' => 'Row']);
    [$first, $second] = [Order::query()->create(['title' => 'A']), Order::query()->create(['title' => 'B'])];

    Livewire::test(RecordNotesWidget::class, ['record' => $first])->assertSee('Row@record-'.$first->id);
    Livewire::test(RecordNotesWidget::class, ['record' => $second])
        ->assertSee('Row@record-'.$second->id)
        ->assertDontSee('Row@record-'.$first->id);
});

it('reads its rows with the same queries whatever their number', function () {
    LatestOrdersWidget::$pages = false;

    $this->assertListQueriesStable(
        fn (int $count) => widgetOrders($count, Order::query()->count() + 1),
        fn () => Livewire::test(LatestOrdersWidget::class)->html(),
    );
});
