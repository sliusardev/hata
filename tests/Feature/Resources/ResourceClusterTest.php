<?php

use App\Models\User;
use Hata\Hata;
use Hata\Pages\Cluster;
use Hata\Pages\Pages;
use Hata\Pages\ResourceClusterEntry;
use Hata\Resources\Resources;
use Hata\Resources\UserResource;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Tests\Fixtures\Pages\Clusters\ReportsCluster;
use Tests\Fixtures\Pages\Clusters\SalesReportPage;
use Tests\Fixtures\Pages\Clusters\StockReportPage;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * The machines, as a tab of the reports cluster, between the sales (10) and the stock (20) reports.
 */
class FleetResource extends MachineResource
{
    public function key(): string
    {
        return 'fleet';
    }

    public function cluster(): ?string
    {
        return ReportsCluster::class;
    }

    public function navigationSort(): int
    {
        return 15;
    }

    public function pluralModelLabel(): string
    {
        return 'Fleet';
    }

    public function modelLabel(): string
    {
        return 'Machine';
    }
}

class ResourceClusterProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->remove('reports')->add(SalesReportPage::class)->add(StockReportPage::class);
        Hata::resources()->register(new FleetResource);
    }
}

/**
 * A cluster that holds the resource alone.
 */
class GarageCluster extends Cluster
{
    public function title(): string
    {
        return 'Garage';
    }
}

class GarageResource extends MachineResource
{
    public function key(): string
    {
        return 'garage-machines';
    }

    public function cluster(): ?string
    {
        return GarageCluster::class;
    }

    public function slug(): string
    {
        return 'machines';
    }
}

class ResourceAloneClusterProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::resources()->register(new GarageResource);
    }
}

class OwnPathToolsCluster extends Cluster
{
    public function key(): string
    {
        return 'own-tools';
    }

    public function title(): string
    {
        return 'Tools';
    }

    public function path(): ?string
    {
        return 'tools';
    }
}

class ClusterResourceProvider extends ServiceProvider
{
    public static ?Closure $register = null;

    public function boot(): void
    {
        Hata::pages()->remove('reports')->add(SalesReportPage::class);
        (self::$register)();
    }
}

/**
 * @param  list<string>  $actions
 */
function fleetUser(array $actions = ['view', 'create', 'edit', 'delete'], array $more = []): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "fleet.{$action}", $actions), ...$more])->create();
    test()->actingAs($user);

    return $user;
}

it('serves the resource\'s pages under its cluster, under the cluster\'s route names, never at its kind\'s address', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        $fleet = app(Resources::class)->get('fleet');
        $machine = Machine::query()->forceCreate(['name' => 'Drill']);

        expect(route('admin.reports.fleet.index', absolute: false))->toBe('/admin/reports/fleet')
            ->and(route('admin.reports.fleet.create', absolute: false))->toBe('/admin/reports/fleet/create')
            ->and(route('admin.reports.fleet.edit', ['record' => $machine->id], absolute: false))->toBe("/admin/reports/fleet/{$machine->id}/edit")
            ->and($fleet->routeName('index'))->toBe('admin.reports.fleet.index')
            ->and($fleet->getUrl())->toBe(url('/admin/reports/fleet'))
            ->and($fleet->getUrl('edit', ['record' => $machine]))->toBe(url("/admin/reports/fleet/{$machine->id}/edit"))
            ->and($fleet->hasPage('create'))->toBeTrue()
            ->and($fleet->clusterInstance())->toBeInstanceOf(ReportsCluster::class)
            ->and(app(Resources::class)->pattern())->not->toContain('fleet')
            ->and(app(Resources::class)->inCluster('reports'))->toBe([$fleet])
            ->and(array_map(fn ($entry) => $entry->tabId(), app(Pages::class)->entriesOf('reports')))->toBe(['sales-report', 'resources.fleet', 'stock-report']);

        fleetUser();

        test()->get('/admin/reports/fleet')->assertOk()->assertSee('Drill');
        test()->get('/admin/reports/fleet/create')->assertOk();
        test()->get("/admin/reports/fleet/{$machine->id}/edit")->assertOk();
        test()->get('/admin/resources/fleet')->assertNotFound();
    });
});

it('draws the cluster\'s tabs the user may open and the cluster\'s title on the list and the forms', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        fleetUser(more: ['stock-report.view']);

        $list = test()->get('/admin/reports/fleet')->assertOk()
            ->assertSee('data-test="cluster-tabs"', false)
            ->assertSee('data-test="cluster-tab-resources.fleet"', false)
            ->assertSee('data-test="cluster-tab-stock-report"', false)
            ->assertDontSee('data-test="cluster-tab-sales-report"', false)
            ->assertSee('data-test="page-cluster"', false);

        expect(fleetTag($list->getContent(), 'data-test="cluster-tab-resources.fleet"'))->toContain('data-current="')
            ->and(fleetTag($list->getContent(), 'data-test="cluster-tab-stock-report"'))->not->toContain('data-current="');

        test()->get('/admin/reports/fleet/create')->assertOk()->assertSee('data-test="cluster-tab-resources.fleet"', false);
        test()->get('/admin/reports/stock')->assertOk()->assertSee('data-test="cluster-tab-resources.fleet"', false);
    });
});

it('redirects the cluster address to the first tab the user may open, the resource\'s list included', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        fleetUser(['view'], ['stock-report.view']);
        test()->get('/admin/reports')->assertRedirect(url('/admin/reports/fleet'));

        fleetUser([], ['admin.access']);
        test()->get('/admin/reports')->assertForbidden();
        test()->get('/admin/reports/fleet')->assertForbidden();
    });
});

it('shows the resource in the cluster\'s menu entry, current on its pages, never as an item of its own', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        $items = collect(app(AdminMenu::class)->all())->keyBy(fn (AdminMenuItem $item): string => $item->key);

        expect($items->has('resources.fleet'))->toBeFalse()
            ->and($items->get('reports')?->activePattern)->toContain('admin.reports.fleet.*');

        // a user who may open the resource alone sees the entry, current on its list
        $user = fleetUser(['view']);
        $keys = collect(app(AdminMenu::class)->for($user))->flatMap(fn (array $group): array => $group['items'])->map(fn (AdminMenuItem $item): string => $item->key);

        expect($keys)->toContain('reports')
            ->and(fleetTag(test()->get('/admin/reports/fleet')->assertOk()->getContent(), 'wire:key="nav-reports"'))->toContain('data-current="');
    });
});

it('gives a cluster of resources alone its redirect and menu entry', function () {
    withClusterModules($this, [ResourceAloneClusterProvider::class], function () {
        test()->actingAs(User::factory()->withPermissions(['admin.access', 'garage-machines.view'])->create());

        expect(route('admin.clusters.garage', absolute: false))->toBe('/admin/garage')
            ->and(app(Pages::class)->clustersIn('admin'))->toHaveKey('garage');

        test()->get('/admin/garage')->assertRedirect(url('/admin/garage/machines'));
        test()->get('/admin/garage/machines')->assertOk();
    });
});

it('refuses a core resource, a cluster with its own path, a bad slug and a slug taken in the cluster', function (Closure $register, string $message) {
    ClusterResourceProvider::$register = $register;

    try {
        expect(fn () => withClusterModules($this, [ClusterResourceProvider::class], fn () => null))->toThrow(InvalidArgumentException::class, $message);
    } finally {
        ClusterResourceProvider::$register = null;
    }
})->with([
    'a slug a page has' => [fn () => Hata::resources()->register(new class extends FleetResource
    {
        public function slug(): string
        {
            return 'sales';
        }
    }), 'its slug [sales] is already the page '.SalesReportPage::class],
    'a bad slug' => [fn () => Hata::resources()->register(new class extends FleetResource
    {
        public function slug(): string
        {
            return 'Bad Slug';
        }
    }), 'its slug [Bad Slug] is not lowercase letters'],
    'a cluster with its own path' => [fn () => Hata::resources()->register(new class extends FleetResource
    {
        public function cluster(): ?string
        {
            return OwnPathToolsCluster::class;
        }
    }), 'has a path of its own'],
    'two resources at one slug' => [function () {
        Hata::resources()->register(new FleetResource);
        Hata::resources()->register(new class extends GarageResource
        {
            public function cluster(): ?string
            {
                return ReportsCluster::class;
            }

            public function slug(): string
            {
                return 'fleet';
            }
        });
    }, 'its slug [fleet] is already the resource '.FleetResource::class],
    'a page added at a resource\'s slug' => [function () {
        Hata::resources()->register(new class extends FleetResource
        {
            public function slug(): string
            {
                return 'stock';
            }
        });
        Hata::pages()->add(StockReportPage::class);
    }, 'its address [reports/stock] is already'],
]);

it('refuses a core resource in a cluster', function () {
    $users = new class extends UserResource
    {
        public function cluster(): ?string
        {
            return ReportsCluster::class;
        }
    };

    // a registry of its own: the users' key is taken in the app's
    expect(fn () => (new Resources(app(PermissionRegistry::class)))->register($users))->toThrow(InvalidArgumentException::class, 'a core resource and a content type keep their own routes');
});

it('costs the list no query more than outside a cluster', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        Machine::query()->forceCreate(['name' => 'Drill']);
        Machine::query()->forceCreate(['name' => 'Saw']);
        fleetUser(more: ['machines.view', 'machines.edit', 'machines.create', 'machines.delete']);

        // warm the permission cache and the views first
        test()->get('/admin/reports/fleet')->assertOk();
        test()->get('/admin/resources/machines')->assertOk();

        $count = function (string $address): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            test()->get($address)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        expect($count('/admin/reports/fleet'))->toBe($count('/admin/resources/machines'));
    });
});

it('is a tab of the cluster as an entry', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        $entry = new ResourceClusterEntry(app(Resources::class)->get('fleet'));

        expect($entry->tabId())->toBe('resources.fleet')
            ->and($entry->order())->toBe(15)
            ->and($entry->label())->toBe('Fleet')
            ->and($entry->panelIds())->toBe(['admin'])
            ->and($entry->tabUrl())->toBe(url('/admin/reports/fleet'));

        Livewire::test('hata::admin.resources.index', ['resource' => 'fleet']);
    });
});

function fleetTag(string $html, string $attribute): string
{
    return preg_match('/<[a-z]+[^>]*'.preg_quote($attribute, '/').'[^>]*>/', $html, $match) === 1 ? $match[0] : '';
}
