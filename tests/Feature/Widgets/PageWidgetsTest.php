<?php

use App\Models\User;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Admin\PageWidgets;
use Hata\Widgets\WidgetEntry;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Pages\WidgetsPage;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\WidgetMachineResource;
use Tests\Fixtures\Widgets\EchoWidget;
use Tests\Fixtures\Widgets\FooterNoteWidget;
use Tests\Fixtures\Widgets\HelloWidget;

beforeEach(function () {
    seedRolesAndPermissions();
    HelloWidget::register();
    WidgetMachineResource::$header = [];
    WidgetMachineResource::$footer = [];
    WidgetMachineResource::$recordHeader = [];
    WidgetMachineResource::$recordFooter = [];
    app(Resources::class)->register(new WidgetMachineResource);
});

function widgetAdmin(): User
{
    $user = User::factory()->withRole('super-admin')->create();
    test()->actingAs($user);

    return $user;
}

/**
 * The number of queries a callback runs.
 */
function pageWidgetQueries(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();
    DB::flushQueryLog();

    return $count;
}

it('draws a resource list\'s header and footer widgets, around its table, each told the active filters', function () {
    WidgetMachineResource::$header = [EchoWidget::class];
    WidgetMachineResource::$footer = [FooterNoteWidget::class];
    widgetAdmin();
    Machine::query()->forceCreate(['name' => 'Press', 'featured' => true]);

    $html = Livewire::withQueryParams(['filter' => ['featured' => '1', 'bogus' => 'x']])
        ->test('hata::admin.resources.index', ['resource' => 'widget-machines'])
        ->html();

    expect($html)->toContain('Echo-Filters:featured=1|')
        ->and($html)->toContain('Echo-Record:none')
        ->and(strpos($html, 'Echo-Heading'))->toBeLessThan(strpos($html, 'data-test="list-table"'))
        ->and(strpos($html, 'data-test="list-table"'))->toBeLessThan(strpos($html, 'Footer-Body'))
        ->and(substr_count($html, 'data-test="widget-grid"'))->toBe(2)
        ->and($html)->toContain('--hata-cols-lg:2;');
});

it('draws an edit page\'s record widgets, each given the record; the create page draws none', function () {
    WidgetMachineResource::$recordHeader = [EchoWidget::class];
    WidgetMachineResource::$recordFooter = [FooterNoteWidget::class];
    widgetAdmin();
    $machine = Machine::query()->forceCreate(['name' => 'Press']);

    $html = Livewire::test('hata::admin.resources.edit', ['resource' => 'widget-machines', 'record' => $machine->id])->html();

    $form = substr($html, strpos($html, '<form id="record-form" wire:submit="save"'));
    $form = substr($form, 0, strpos($form, '</form>'));

    expect($html)->toContain('Echo-Record:'.$machine->id)
        ->and($html)->toContain('Footer-Body')
        ->and(strpos($html, 'Echo-Heading'))->toBeLessThan(strpos($html, '<form id="record-form" wire:submit="save"'))
        ->and(strpos($html, 'data-test="save-record"'))->toBeLessThan(strpos($html, 'Echo-Heading'))
        ->and($form)->not->toContain('data-test="widget-grid"')
        ->and($form)->not->toContain('Echo-Heading');

    Livewire::test('hata::admin.resources.create', ['resource' => 'widget-machines'])
        ->assertDontSee('Echo-Heading')
        ->assertDontSeeHtml('data-test="widget-grid"');
});

it('keeps the list\'s widgets off its edit page and the record widgets off its list', function () {
    WidgetMachineResource::$header = [FooterNoteWidget::class];
    WidgetMachineResource::$recordHeader = [EchoWidget::class];
    widgetAdmin();
    $machine = Machine::query()->forceCreate(['name' => 'Press']);

    Livewire::test('hata::admin.resources.index', ['resource' => 'widget-machines'])
        ->assertSee('Footer-Body')
        ->assertDontSee('Echo-Heading');
    Livewire::test('hata::admin.resources.edit', ['resource' => 'widget-machines', 'record' => $machine->id])
        ->assertSee('Echo-Heading')
        ->assertDontSee('Footer-Body');
});

it('draws a Hata page\'s header and footer widgets in their own columns', function () {
    Hata::pages()->add(WidgetsPage::class);
    widgetAdmin();

    $html = Livewire::test(WidgetsPage::class)->html();

    expect($html)->toContain('Echo-Heading')
        ->and($html)->toContain('Footer-Body')
        ->and($html)->toContain('--hata-cols-lg:3;')
        ->and(strpos($html, 'Echo-Heading'))->toBeLessThan(strpos($html, 'Footer-Body'));
});

it('shows a module\'s widget over the users list, removable by key, for those its permission lets through', function () {
    Hata::widgets('resources.users')->add(WidgetEntry::make(EchoWidget::class));
    Hata::widgets('resources.users')->add(new WidgetEntry('guarded', FooterNoteWidget::class, permission: 'roles.edit'));
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());

    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])
        ->assertSee('Echo-Heading')
        ->assertDontSee('Footer-Note');

    Hata::widgets('resources.users')->remove('echo');

    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])
        ->assertDontSee('Echo-Heading')
        ->assertDontSeeHtml('data-test="widget-grid"');
});

it('puts a module\'s footer widget under the list, and a resource\'s own widget is removed and changed by key', function () {
    WidgetMachineResource::$header = [EchoWidget::class];
    Hata::widgets('resources.widget-machines')
        ->add(WidgetEntry::make(FooterNoteWidget::class)->footer())
        ->modify('footer-note', fn (WidgetEntry $entry): WidgetEntry => $entry->with(columnSpan: 'full'))
        ->remove('echo');
    widgetAdmin();

    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'widget-machines'])->html();

    expect($html)->not->toContain('Echo-Heading')
        ->and($html)->toContain('Footer-Body')
        ->and(strpos($html, 'data-test="list-table"'))->toBeLessThan(strpos($html, 'Footer-Body'))
        ->and($html)->toContain('--hata-span:12;');
});

it('aims record widgets at resources.<key>.record and a content list at content.<type>', function () {
    Hata::widgets('resources.widget-machines.record')->add(WidgetEntry::make(EchoWidget::class));
    Hata::widgets('content.pages')->add(WidgetEntry::make(FooterNoteWidget::class));
    widgetAdmin();
    $machine = Machine::query()->forceCreate(['name' => 'Press']);

    Livewire::test('hata::admin.resources.index', ['resource' => 'widget-machines'])->assertDontSee('Echo-Heading');
    Livewire::test('hata::admin.resources.edit', ['resource' => 'widget-machines', 'record' => $machine->id])->assertSee('Echo-Record:'.$machine->id);
    $this->get(route('admin.content.index', ['resource' => 'pages']))->assertOk()->assertSee('Footer-Body');
});

it('refuses a target that is not a page, a list or an edit page', function () {
    Hata::widgets('widgets.latest-orders');
})->throws(LogicException::class, 'page widget target [widgets.latest-orders] is not valid');

it('keeps a list and a page without widgets at their queries, and draws no grid', function () {
    widgetAdmin();
    Machine::query()->forceCreate(['name' => 'Press']);
    $list = fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'widget-machines'])->html();
    $page = fn () => $this->get(route('admin.pages.reports'))->assertOk()->getContent();
    $list();
    $page();

    $listBefore = pageWidgetQueries($list);
    $pageBefore = pageWidgetQueries($page);
    // widgets elsewhere: another list, another page
    Hata::widgets(['resources.users', 'pages.widgets'])->add(WidgetEntry::make(EchoWidget::class));

    expect(pageWidgetQueries($list))->toBe($listBefore)
        ->and(pageWidgetQueries($page))->toBe($pageBefore)
        ->and($list())->not->toContain('data-test="widget-grid"')
        ->and($page())->not->toContain('data-test="widget-grid"');
});

it('refuses the same widget twice on one page, naming its class', function () {
    app(PageWidgets::class)->for(widgetAdmin(), 'resources.widget-machines', [EchoWidget::class], [EchoWidget::class]);
})->throws(LogicException::class, EchoWidget::class);

it('asks a widget\'s canView() once when it lists the page\'s widgets', function () {
    widgetAdmin();
    EchoWidget::$canViewCalls = 0;

    app(PageWidgets::class)->grids(auth()->user(), 'resources.widget-machines', [EchoWidget::class], [], 2, 2, fn (): array => []);

    expect(EchoWidget::$canViewCalls)->toBe(1);
});

it('asks no query to list the widgets of a list', function () {
    WidgetMachineResource::$header = [EchoWidget::class];
    widgetAdmin();
    Hata::widgets('resources.widget-machines')->add(WidgetEntry::make(FooterNoteWidget::class));

    expect(pageWidgetQueries(fn () => app(PageWidgets::class)->for(auth()->user(), 'resources.widget-machines', [EchoWidget::class], [])))->toBe(0);
});

it('lists the page widgets in hata:admin', function () {
    Hata::widgets('resources.users')->add(WidgetEntry::make(EchoWidget::class));

    $this->artisan('hata:admin')
        ->expectsOutputToContain('Page widgets [resources.users]')
        ->assertSuccessful();
});
