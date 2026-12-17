<?php

use App\Hata\Widgets\SalesWidget;
use App\Models\User;
use Hata\Hata;
use Hata\Widgets\ChartWidget;
use Hata\Widgets\NoticeWidget;
use Hata\Widgets\StatsOverviewWidget;
use Hata\Widgets\TableWidget;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->originalBase = $this->app->basePath();
    $this->originalApp = $this->app->path();
    $this->root = sys_get_temp_dir().'/make-widget-'.Str::random(12);
    $this->classes = [];
    File::ensureDirectoryExists($this->root.'/app');
    // what Laravel reads the app's namespace from, once the base path is the temporary site's
    File::put($this->root.'/composer.json', '{"autoload": {"psr-4": {"App\\\\": "app/"}}}');

    $this->app->setBasePath($this->root);
    $this->app->useAppPath($this->root.'/app');
});

afterEach(function () {
    $this->app->setBasePath($this->originalBase);
    $this->app->useAppPath($this->originalApp);
    File::deleteDirectory($this->root);
});

test('it writes the widget class and its view and prints the line to register', function () {
    $this->artisan('hata:widget', ['name' => 'RecentOrders'])
        ->expectsOutputToContain('Hata::dashboard()->add(\\App\\Hata\\Widgets\\RecentOrdersWidget::class);')
        ->expectsOutputToContain('did not edit')
        ->assertSuccessful();

    $class = $this->root.'/app/Hata/Widgets/RecentOrdersWidget.php';
    $view = $this->root.'/resources/views/hata/widgets/recent-orders.blade.php';

    expect($class)->toBeFile()
        ->and($view)->toBeFile();

    $code = file_get_contents($class);

    expect($code)->toContain('namespace App\Hata\Widgets;')
        ->and($code)->toContain('class RecentOrdersWidget extends Widget')
        ->and($code)->toContain("protected ?string \$heading = 'Recent orders';")
        ->and($code)->toContain("view('hata.widgets.recent-orders')");

    exec('php -l '.escapeshellarg($class).' 2>&1', $output, $status);
    expect($status)->toBe(0);
});

test('it does not double the Widget suffix', function () {
    $this->artisan('hata:widget', ['name' => 'OrdersWidget'])
        ->expectsOutputToContain('Hata::dashboard()->add(\\App\\Hata\\Widgets\\OrdersWidget::class);')
        ->assertSuccessful();

    expect($this->root.'/app/Hata/Widgets/OrdersWidget.php')->toBeFile();
});

test('it refuses to overwrite and rejects a bad name', function () {
    $this->artisan('hata:widget', ['name' => 'Orders'])->assertSuccessful();
    $path = $this->root.'/app/Hata/Widgets/OrdersWidget.php';
    file_put_contents($path, 'mine');

    $this->artisan('hata:widget', ['name' => 'Orders'])->assertFailed();
    expect(file_get_contents($path))->toBe('mine');

    $this->artisan('hata:widget', ['name' => '9lives'])->assertFailed();
    expect($this->root.'/app/Hata/Widgets/9livesWidget.php')->not->toBeFile();
});

test('the widget it writes renders from app/Hata/Widgets, by its class name on the dashboard', function () {
    $this->artisan('hata:widget', ['name' => 'Sales'])->assertSuccessful();
    require_once $this->root.'/app/Hata/Widgets/SalesWidget.php';
    file_put_contents($this->root.'/resources/views/hata/widgets/sales.blade.php', '<div>Sales-Body</div>');
    View::addLocation($this->root.'/resources/views');

    Livewire::test(SalesWidget::class)->assertSee('Sales')->assertSee('Sales-Body');

    $this->app->setBasePath($this->originalBase);
    $this->app->useAppPath($this->originalApp);
    seedRolesAndPermissions();
    Hata::dashboard()->add(SalesWidget::class);
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    expect($this->get(route('admin.dashboard'))->assertOk()->getContent())->toContain('data-widget="sales"', 'Sales');
});

/**
 * Writes a widget of a kind under a fresh name and loads its class.
 *
 * @return class-string
 */
function makeWidgetOfKind(string $name, array $options = []): string
{
    test()->artisan('hata:widget', ['name' => $name, ...$options])->assertSuccessful();
    require_once test()->root."/app/Hata/Widgets/{$name}Widget.php";

    return "App\\Hata\\Widgets\\{$name}Widget";
}

test('each ready kind writes a class of its kind that renders, with no view', function (string $flag, string $base, string $seen) {
    $name = 'Kind'.ucfirst($flag).Str::random(6);
    $class = makeWidgetOfKind($name, ["--{$flag}" => true]);
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    expect(is_subclass_of($class, $base))->toBeTrue()
        ->and($this->root.'/resources/views/hata/widgets')->not->toBeDirectory();

    Livewire::test($class)->assertSeeHtml($seen);
})->with([
    'stats' => ['stats', StatsOverviewWidget::class, 'data-columns='],
    'chart' => ['chart', ChartWidget::class, 'x-data="hataChart"'],
    'table' => ['table', TableWidget::class, 'data-test="table-widget"'],
]);

test('it refuses two kinds together and writes nothing', function () {
    $this->artisan('hata:widget', ['name' => 'Both', '--stats' => true, '--chart' => true])
        ->expectsOutputToContain('Choose one kind')
        ->assertFailed();

    expect($this->root.'/app/Hata/Widgets/BothWidget.php')->not->toBeFile();
});

test('with --resource it prints the line for the resource\'s getHeaderWidgets()', function () {
    $this->artisan('hata:widget', ['name' => 'Team', '--stats' => true, '--resource' => 'users'])
        ->expectsOutputToContain('getHeaderWidgets()')
        ->expectsOutputToContain('return [\\App\\Hata\\Widgets\\TeamWidget::class];')
        ->doesntExpectOutputToContain('Hata::dashboard()')
        ->assertSuccessful();
});

test('with --resource it prints the resource\'s own widget target, a content type\'s too', function (string $resource, string $target) {
    $this->artisan('hata:widget', ['name' => 'Target'.Str::random(5), '--resource' => $resource])
        ->expectsOutputToContain("Hata::widgets('{$target}')")
        ->assertSuccessful();
})->with([
    'a resource' => ['users', 'resources.users'],
    'a content type' => ['pages', 'content.pages'],
]);

test('with an unknown --resource it writes nothing', function () {
    $this->artisan('hata:widget', ['name' => 'Ghost', '--resource' => 'ghosts'])->assertFailed();

    expect($this->root.'/app/Hata/Widgets/GhostWidget.php')->not->toBeFile();
});

test('--notice writes a notice that renders', function () {
    $class = makeWidgetOfKind('Maintenance'.Str::random(6), ['--notice' => true]);
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    expect(is_subclass_of($class, NoticeWidget::class))->toBeTrue()
        ->and($this->root.'/resources/views/hata/widgets')->not->toBeDirectory();

    Livewire::test($class)->assertSeeHtml('data-test="notice"')->assertSeeHtml('data-test="notice-dismiss"');
});

test('--notice with another kind is refused', function () {
    $this->artisan('hata:widget', ['name' => 'Both', '--notice' => true, '--table' => true])->assertFailed();
});
