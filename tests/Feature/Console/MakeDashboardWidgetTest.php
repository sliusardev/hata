<?php

use App\Hata\Widgets\SalesWidget;
use App\Models\User;
use Hata\Hata;
use Hata\Widgets\DashboardWidget;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->originalBase = $this->app->basePath();
    $this->originalApp = $this->app->path();
    $this->root = sys_get_temp_dir().'/make-widget-'.Str::random(12);
    File::ensureDirectoryExists($this->root.'/app');

    $this->app->setBasePath($this->root);
    $this->app->useAppPath($this->root.'/app');
});

afterEach(function () {
    $this->app->setBasePath($this->originalBase);
    $this->app->useAppPath($this->originalApp);
    File::deleteDirectory($this->root);
});

test('it writes the widget class and its view and prints the line to register', function () {
    $this->artisan('hata:dashboard-widget', ['name' => 'RecentOrders'])
        ->expectsOutputToContain("Hata::dashboard()->add(new DashboardWidget('recent-orders', \\App\\Hata\\Widgets\\RecentOrdersWidget::class, width: 'third'));")
        ->expectsOutputToContain('did not edit')
        ->assertSuccessful();

    $class = $this->root.'/app/Hata/Widgets/RecentOrdersWidget.php';
    $view = $this->root.'/resources/views/hata/widgets/recent-orders.blade.php';

    expect($class)->toBeFile()
        ->and($view)->toBeFile();

    $code = file_get_contents($class);

    expect($code)->toContain('namespace App\Hata\Widgets;')
        ->and($code)->toContain('class RecentOrdersWidget extends Widget')
        ->and($code)->toContain("__('Recent orders')")
        ->and($code)->toContain("view('hata.widgets.recent-orders')");

    exec('php -l '.escapeshellarg($class).' 2>&1', $output, $status);
    expect($status)->toBe(0);
});

test('it does not double the Widget suffix and takes the width', function () {
    $this->artisan('hata:dashboard-widget', ['name' => 'OrdersWidget', '--width' => 'full'])
        ->expectsOutputToContain("new DashboardWidget('orders', \\App\\Hata\\Widgets\\OrdersWidget::class, width: 'full')")
        ->assertSuccessful();

    expect($this->root.'/app/Hata/Widgets/OrdersWidget.php')->toBeFile();
});

test('it refuses to overwrite and rejects a bad width', function () {
    $this->artisan('hata:dashboard-widget', ['name' => 'Orders'])->assertSuccessful();
    $path = $this->root.'/app/Hata/Widgets/OrdersWidget.php';
    file_put_contents($path, 'mine');

    $this->artisan('hata:dashboard-widget', ['name' => 'Orders'])->assertFailed();
    expect(file_get_contents($path))->toBe('mine');

    $this->artisan('hata:dashboard-widget', ['name' => 'Other', '--width' => 'huge'])->assertFailed();
    expect($this->root.'/app/Hata/Widgets/OtherWidget.php')->not->toBeFile();
});

test('the widget it writes renders from app/Hata/Widgets, by its class name on the dashboard', function () {
    $this->artisan('hata:dashboard-widget', ['name' => 'Sales'])->assertSuccessful();
    require_once $this->root.'/app/Hata/Widgets/SalesWidget.php';
    file_put_contents($this->root.'/resources/views/hata/widgets/sales.blade.php', '<div>Sales-Body</div>');
    View::addLocation($this->root.'/resources/views');

    Livewire::test(SalesWidget::class)->assertSee('Sales')->assertSee('Sales-Body');

    $this->app->setBasePath($this->originalBase);
    $this->app->useAppPath($this->originalApp);
    seedRolesAndPermissions();
    Hata::dashboard()->add(new DashboardWidget('sales', SalesWidget::class));
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    expect($this->get(route('admin.dashboard'))->assertOk()->getContent())->toContain('data-widget="sales"', 'Sales');
});
