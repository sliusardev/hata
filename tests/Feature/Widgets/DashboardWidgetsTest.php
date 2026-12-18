<?php

use App\Models\User;
use Hata\Hata;
use Hata\Support\Admin\DashboardWidgets;
use Hata\Widgets\ContentWidget;
use Hata\Widgets\DashboardWidget;
use Hata\Widgets\NoticeWidget;
use Hata\Widgets\RecentChangesWidget;
use Hata\Widgets\WidgetGrid;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\Fixtures\Widgets\BrokenTitleWidget;
use Tests\Fixtures\Widgets\BrokenWidget;
use Tests\Fixtures\Widgets\EchoWidget;
use Tests\Fixtures\Widgets\HelloWidget;
use Tests\Fixtures\Widgets\HiddenWidget;
use Tests\Fixtures\Widgets\PollingWidget;
use Tests\Fixtures\Widgets\StillWidget;
use Tests\Fixtures\Widgets\WideWidget;

beforeEach(function () {
    seedRolesAndPermissions();
    HelloWidget::register();
});

it('renders the widgets the user may see, in order and column span', function () {
    Hata::dashboard()
        ->add(new DashboardWidget('late', 'test-hello-widget', 'users.view', 3, 50))
        ->add(new DashboardWidget('hello', 'test-hello-widget', columnSpan: 2, order: 5));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();

    expect($html)->toContain('--hata-span:2;')
        ->and(substr_count($html, 'data-test="widget"'))->toBe(1)
        ->and($html)->not->toContain('--hata-span:3;');
});

it('orders the widgets by their order', function () {
    Hata::dashboard()
        ->add(new DashboardWidget('b', 'test-hello-widget', order: 20, columnSpan: 'full'))
        ->add(new DashboardWidget('a', 'test-hello-widget', order: 10, columnSpan: 2));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = $this->get(route('admin.dashboard'))->getContent();

    expect(strpos($html, 'data-widget="a"'))->toBeLessThan(strpos($html, 'data-widget="b"'))
        ->and($html)->toContain('--hata-span:12;');
});

it('shows the empty state when no widget is visible', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get(route('admin.dashboard'))->assertOk()
        ->assertSee(__('hata::dashboard.empty.heading'))
        ->assertDontSee('data-test="widget-grid"', false);
});

it('loads a widget lazily and bundles all of them in one request', function () {
    Hata::dashboard()
        ->add(new DashboardWidget('one', 'test-hello-widget'))
        ->add(new DashboardWidget('two', 'test-hello-widget'));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = $this->get(route('admin.dashboard'))->getContent();

    expect($html)->not->toContain('Hello-Body')->toContain('Hello-Title')
        ->and($html)->toContain('animate-pulse')
        ->and(substr_count($html, 'lazyIsolated&quot;:false'))->toBe(2)
        // loaded right after the page, not when scrolled into view
        ->and(substr_count($html, 'x-init="$wire.__lazyLoad('))->toBe(2)
        ->and($html)->not->toContain('x-intersect="$wire.__lazyLoad(')
        ->and(substr_count($html, 'data-test="widget"'))->toBe(2);
});

it('renders the heading and the body of a widget', function () {
    Livewire::test(HelloWidget::class)->assertSee('Hello-Title')->assertSee('Hello-Body FROM-THE-COMPONENT');
});

it('surfaces a broken widget in testing', function () {
    try {
        Livewire::test(BrokenWidget::class);
    } catch (Throwable $exception) {
        expect($exception->getMessage())->toContain('the data source is down');

        return;
    }

    $this->fail('The broken widget did not throw.');
});

it('shows an error card for a broken widget in production', function () {
    $this->app['env'] = 'production';
    Log::spy();

    Livewire::test(BrokenWidget::class)
        ->assertSee(__('hata::dashboard.widget_failed'))
        ->assertSee('Broken-Title');

    Log::shouldHaveReceived('warning')->with(Mockery::on(fn (string $message): bool => str_starts_with($message, 'The widget ['.BrokenWidget::class.'] failed: ')), Mockery::any())->once();
});

it('treats a widget whose component does not exist as a registration mistake', function () {
    Hata::dashboard()->add(new DashboardWidget('ghost', 'no-such-widget'));

    app(DashboardWidgets::class)->all();
})->throws(LogicException::class, 'ghost');

it('rejects a column span that is not 1 to 12, full or per breakpoint', function (mixed $span, string $message) {
    Hata::dashboard()->add(new DashboardWidget('wide', 'test-hello-widget', columnSpan: $span));

    expect(fn () => app(DashboardWidgets::class)->all())->toThrow(LogicException::class, $message);
})->with([
    'a word' => ['huge', 'column span [huge]'],
    'too many' => [13, 'column span [13]'],
    'a bad breakpoint' => [['tv' => 2], 'breakpoint [tv]'],
    'a bad span at a breakpoint' => [['md' => 0], 'column span [0] at md'],
]);

it('keeps the dashboard when a widget heading throws in production', function () {
    $this->app['env'] = 'production';
    Log::spy();
    Hata::dashboard()->add(new DashboardWidget('bad-title', BrokenTitleWidget::class));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get(route('admin.dashboard'))->assertOk();

    Log::shouldHaveReceived('warning')->with(Mockery::on(fn (string $message): bool => str_contains($message, 'The widget ['.BrokenTitleWidget::class.'] heading failed: ')), Mockery::any())->atLeast()->once();
});

it('renders a widget registered by its class name', function () {
    Hata::dashboard()->add(new DashboardWidget('orders', HelloWidget::class));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();

    expect($html)->toContain('Hello-Title')->and(substr_count($html, 'data-test="widget"'))->toBe(1);
});

it('lists a widget registered by its class with its sort, span and canView', function () {
    Hata::dashboard()->add(WideWidget::class)->add(new DashboardWidget('hello', HelloWidget::class, order: 10));
    $entry = app(DashboardWidgets::class)->find('wide');

    expect($entry)->not->toBeNull()
        ->and($entry->key)->toBe('wide')
        ->and($entry->component)->toBe(WideWidget::class)
        ->and($entry->order)->toBe(5)
        ->and($entry->columnSpan)->toBe(['md' => 1, 'xl' => 2]);

    $editor = User::factory()->withPermissions(['admin.access', 'users.view'])->create();
    $other = User::factory()->withPermissions(['admin.access'])->create();

    // canView() is asked as the user the registry is read for, whoever is signed in
    $this->actingAs($other);
    expect(array_map(fn (DashboardWidget $widget): string => $widget->key, Hata::dashboard()->for($editor)))->toBe(['wide', 'hello'])
        ->and(array_map(fn (DashboardWidget $widget): string => $widget->key, Hata::dashboard()->for($other)))->toBe(['hello'])
        ->and(auth()->user()?->is($other))->toBeTrue();

    $this->actingAs($editor);
    $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();

    expect(strpos($html, 'data-widget="wide"'))->toBeLessThan(strpos($html, 'data-widget="hello"'))
        ->and($html)->toContain('Wide-Description');
});

it('refuses a Livewire request to a widget whose canView is false', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    Livewire::test(HiddenWidget::class)->assertForbidden();

    // drawn for a user who may see it, then updated by one who may not
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());
    $widget = Livewire::test(WideWidget::class)->assertOk()->assertSee('Wide-Body');

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $widget->call('$refresh')->assertForbidden();
});

it('leaves out of the grid a widget whose class hides it, whatever its entry says', function () {
    Hata::dashboard()->add(new DashboardWidget('hidden', HiddenWidget::class))->add(new DashboardWidget('hello', HelloWidget::class));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain('Hidden-Title')->toContain('Hello-Title');
});

it('draws the grid columns and spans as CSS variables', function () {
    Hata::dashboard()->add(new DashboardWidget('wide', HelloWidget::class, columnSpan: ['md' => 1, 'xl' => 2]));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();

    expect($html)->toContain('class="hata-widget-grid" style="--hata-cols-md:2;--hata-cols-xl:3;"')
        ->and($html)->toContain('style="--hata-span-md:1;--hata-span-xl:2;"');
});

it('polls only when the widget sets a polling interval', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    Livewire::test(PollingWidget::class)->assertSeeHtml('wire:poll.10s');
    Livewire::test(HelloWidget::class)->assertDontSeeHtml('wire:poll');
});

it('never polls from the placeholder', function () {
    Hata::dashboard()->add(new DashboardWidget('polling', PollingWidget::class));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();

    // the widget's own interval; the page's other poll is the bell's (30 s)
    expect($html)->toContain('Polling-Title')->not->toContain('wire:poll.10s');
});

it('keeps the card when a widget description or polling interval throws in production', function () {
    $this->app['env'] = 'production';
    Log::spy();

    $widget = new class extends HelloWidget
    {
        protected ?string $pollingInterval = 'often';

        public function getDescription(): ?string
        {
            throw new RuntimeException('no description today');
        }
    };

    Livewire::test($widget::class)->assertSee('Hello-Title')->assertSee('Hello-Body')->assertDontSeeHtml('wire:poll');
    expect($widget->placeholder())->toContain('Hello-Title');

    // the description and the polling interval, each named, in the render and the placeholder
    Log::shouldHaveReceived('warning')->with(Mockery::on(fn (string $message): bool => str_contains($message, '] description failed: no description today')), Mockery::any())->twice();
    Log::shouldHaveReceived('warning')->with(Mockery::on(fn (string $message): bool => str_contains($message, '] polling interval failed: ') && str_contains($message, '[often]')), Mockery::any())->once();
});

it('asks a widget\'s canView() once while the dashboard lists, draws and mounts it', function () {
    Hata::dashboard()->add(EchoWidget::class);
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    EchoWidget::$canViewCalls = 0;

    $this->get(route('admin.dashboard'))->assertOk()->assertSee('Echo-Heading');

    expect(EchoWidget::$canViewCalls)->toBe(1);
});

it('keys a lazy widget by the filters it is told, and tells a widget that ignores them none, under a key of its own', function () {
    $grid = fn (array $filters) => new WidgetGrid(2, [
        DashboardWidget::make(HelloWidget::class),
        DashboardWidget::make(StillWidget::class),
    ], ['pageFilters' => $filters, 'tableFilters' => ['state' => 'on']]);
    [$week, $month] = [$grid(['period' => '7d']), $grid(['period' => '30d'])];
    $hello = DashboardWidget::make(HelloWidget::class);
    $still = DashboardWidget::make(StillWidget::class);

    // a widget that reads the filters is drawn anew when they change, with them
    expect($week->cell($hello)['key'])->toStartWith('widget-hello-')
        ->and($week->cell($hello)['key'])->not->toBe($month->cell($hello)['key'])
        ->and($month->cell($hello)['params']['pageFilters'])->toBe(['period' => '30d'])
        ->and($month->cell($hello)['params']['tableFilters'])->toBe(['state' => 'on'])
        // one that ignores them keeps its key, and so its own state, and is told no filters (nothing to re-render for)
        ->and($week->cell($still)['key'])->toBe('widget-still')
        ->and($month->cell($still)['key'])->toBe('widget-still')
        ->and($month->cell($still)['params']['pageFilters'])->toBe([])
        ->and($month->cell($still)['params']['tableFilters'])->toBe([])
        ->and($month->cell($still)['params']['lazy.bundle'])->toBe('on-load');

    // Hata's own widgets that read no filters opt out
    expect(ContentWidget::reactsToFilters())->toBeFalse()
        ->and(RecentChangesWidget::reactsToFilters())->toBeFalse()
        ->and(NoticeWidget::reactsToFilters())->toBeFalse()
        ->and(HelloWidget::reactsToFilters())->toBeTrue();
});
