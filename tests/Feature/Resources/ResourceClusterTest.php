<?php

use App\Models\User;
use Hata\Hata;
use Hata\Pages\Cluster;
use Hata\Pages\ClusterNavigation;
use Hata\Pages\Pages;
use Hata\Pages\ResourceClusterEntry;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Resources\UserResource;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Content\TeasersBlockType;
use Tests\Fixtures\Pages\Clusters\ReportsCluster;
use Tests\Fixtures\Pages\Clusters\SalesReportPage;
use Tests\Fixtures\Pages\Clusters\StockReportPage;
use Tests\Fixtures\Resources\FleetResource;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\PromoBlocksResource;

beforeEach(function () {
    seedRolesAndPermissions();
});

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

/**
 * The fleet, claiming the company page for the cluster's menu entry.
 */
class ClaimingFleetResource extends FleetResource
{
    public function activatesClusterMenu(Request $request): bool
    {
        return $request->is('admin/company');
    }
}

class ClaimingFleetProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->remove('reports')->add(SalesReportPage::class)->add(StockReportPage::class);
        Hata::resources()->register(new ClaimingFleetResource);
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

class PagesKeyCluster extends Cluster
{
    public function key(): string
    {
        return 'pages';
    }

    public function title(): string
    {
        return 'Pages';
    }
}

class ClustersKeyCluster extends Cluster
{
    public function key(): string
    {
        return 'clusters';
    }

    public function title(): string
    {
        return 'Clusters';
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

it('refuses a cluster with its own path or a route-name key, a bad slug and a slug taken in the cluster', function (Closure $register, string $message) {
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
    'a cluster keyed pages' => [fn () => Hata::resources()->register(new class extends FleetResource
    {
        public function cluster(): ?string
        {
            return PagesKeyCluster::class;
        }
    }), 'its cluster\'s key [pages] names the routes of the pages and clusters'],
    'a cluster keyed clusters' => [fn () => Hata::resources()->register(new class extends FleetResource
    {
        public function cluster(): ?string
        {
            return ClustersKeyCluster::class;
        }
    }), 'its cluster\'s key [clusters] names the routes of the pages and clusters'],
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

it('refuses a content type in a cluster', function () {
    $type = new class extends BannersBlockType
    {
        public function key(): string
        {
            return 'garage-banners';
        }

        public function cluster(): ?string
        {
            return GarageCluster::class;
        }
    };

    expect(fn () => app(ContentTypes::class)->register($type))->toThrow(InvalidArgumentException::class, 'a core resource and a content type keep their own routes');
});

it('lets a content group that is no content type join a cluster, with its list under it', function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    app(ContentTypes::class)->register(new TeasersBlockType);

    $group = new class extends PromoBlocksResource
    {
        public function key(): string
        {
            return 'garage-promos';
        }

        public function kind(): ResourceKind
        {
            return ResourceKind::Content;
        }

        public function cluster(): ?string
        {
            return GarageCluster::class;
        }
    };

    app(Resources::class)->register($group);

    expect($group->kind())->toBe(ResourceKind::Content)
        ->and($group->contentType())->toBeNull()
        ->and($group->clusterInstance()?->key())->toBe('garage')
        ->and($group->routeName('index'))->toBe('admin.garage.garage-promos.index');
});

it('sends a user who may open only a page of the cluster to it, with no tab of the resource', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        test()->actingAs(User::factory()->withPermissions(['admin.access', 'stock-report.view'])->create());

        test()->get('/admin/reports')->assertRedirect(url('/admin/reports/stock'));
        test()->get('/admin/reports/stock')->assertOk()->assertDontSee('data-test="cluster-tab-resources.fleet"', false);
        test()->get('/admin/reports/fleet')->assertForbidden();
    });
});

it('refuses the resource\'s create page under the cluster to a user who may only view, and shows its edit page read-only', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        $machine = Machine::query()->forceCreate(['name' => 'Drill']);
        fleetUser(['view']);

        test()->get('/admin/reports/fleet')->assertOk();
        test()->get('/admin/reports/fleet/create')->assertForbidden();
        // as outside a cluster: a record the user may view but not edit opens read-only
        test()->get("/admin/reports/fleet/{$machine->id}/edit")->assertOk()->assertSee('data-test="read-only-callout"', false);

        fleetUser([], ['admin.access']);
        test()->get("/admin/reports/fleet/{$machine->id}/edit")->assertForbidden();
    });
});

it('keeps the cluster\'s menu entry and the resource\'s tab current on its create and edit pages', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        $machine = Machine::query()->forceCreate(['name' => 'Drill']);
        fleetUser(more: ['stock-report.view']);

        foreach (['/admin/reports/fleet/create', "/admin/reports/fleet/{$machine->id}/edit"] as $address) {
            $html = test()->get($address)->assertOk()->getContent();

            expect(fleetTag($html, 'wire:key="nav-reports"'))->toContain('data-current="')
                ->and(fleetTag($html, 'data-test="cluster-tab-resources.fleet"'))->toContain('data-current="')
                ->and(fleetTag($html, 'data-test="cluster-tab-stock-report"'))->not->toContain('data-current="');
        }
    });
});

it('makes the cluster\'s menu entry current where a resource of it says so, beyond its own routes', function () {
    withClusterModules($this, [ResourceClusterProvider::class], function () {
        $item = collect(app(AdminMenu::class)->all())->keyBy(fn (AdminMenuItem $item): string => $item->key)->get('reports');
        fleetUser(more: ['stock-report.view', 'company.view']);

        // the fleet does not claim the company page: not current there
        expect(fleetTag(test()->get('/admin/company')->assertOk()->getContent(), 'wire:key="nav-reports"'))->not->toContain('data-current="')
            ->and($item?->current)->not->toBeNull();
    });

    withClusterModules($this, [ClaimingFleetProvider::class], function () {
        fleetUser(more: ['stock-report.view', 'company.view']);

        expect(fleetTag(test()->get('/admin/company')->assertOk()->getContent(), 'wire:key="nav-reports"'))->toContain('data-current="');
    });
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

        fleetUser();
        Livewire::test('hata::admin.resources.index', ['resource' => 'fleet'])->assertOk();

        // the list handed its tab to the request's cluster navigation as it rendered
        expect(app(ClusterNavigation::class)->cluster()?->key())->toBe('reports');
    });
});

function fleetTag(string $html, string $attribute): string
{
    return preg_match('/<[a-z]+[^>]*'.preg_quote($attribute, '/').'[^>]*>/', $html, $match) === 1 ? $match[0] : '';
}
