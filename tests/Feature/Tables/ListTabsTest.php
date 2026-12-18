<?php

use App\Models\User;
use Hata\Enums\EntryStatus;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Settings\SiteSettings;
use Hata\Tables\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\ViewException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductCategoryResource;
use Tests\Fixtures\Resources\ProductResource;

/**
 * The products' resource (publishing, a trash) with the tabs map, the default tab and the automatic tabs a test
 * gives it.
 */
class ListTabsTestProductResource extends ProductResource
{
    /**
     * @var (Closure(): array<string, mixed>)|null
     */
    public static ?Closure $tabs = null;

    public static ?string $defaultTab = null;

    /**
     * Whether the list sends its view to another address (as a block type's list does).
     */
    public static bool $redirects = false;

    public function key(): string
    {
        return 'products';
    }

    public function getTabs(): array
    {
        return self::$tabs === null ? [] : (self::$tabs)();
    }

    public function getDefaultActiveTab(): ?string
    {
        return self::$defaultTab;
    }

    public function getListRedirectUrl(array $query = []): ?string
    {
        return self::$redirects ? '/elsewhere?'.http_build_query($query) : null;
    }
}

/**
 * The same resource whose tabs are its map alone.
 */
class ListTabsTestOwnTabsResource extends ListTabsTestProductResource
{
    protected static bool $automaticTabs = false;
}

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    ListTabsTestProductResource::$tabs = null;
    ListTabsTestProductResource::$defaultTab = null;
    ListTabsTestProductResource::$redirects = false;
    app(Resources::class)->register(new ProductCategoryResource);
    Cache::put('resources.prune_trash.products', true, now()->addHour());
    Carbon::setTestNow('2026-12-10 10:00:00');
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'products.view', 'products.edit', 'products.delete'])->create());
});

/**
 * @param  array<string, mixed>  $more
 */
function tabsProduct(string $name, array $more = []): Product
{
    /** @var Product */
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'search_index' => mb_strtolower($name), 'locale' => 'en', ...$more]);
}

/**
 * A product of each tab: published (Drill, Driver), a draft (Saw), scheduled (Plane) and trashed (Rasp).
 *
 * @return array<string, Product>
 */
function tabsProducts(): array
{
    return [
        'drill' => tabsProduct('Drill', ['status' => EntryStatus::Published, 'published_at' => now()->subDay()]),
        'driver' => tabsProduct('Driver', ['status' => EntryStatus::Published, 'published_at' => now()->subDay()]),
        'saw' => tabsProduct('Saw'),
        'plane' => tabsProduct('Plane', ['status' => EntryStatus::Published, 'published_at' => now()->addWeek()]),
        'rasp' => tabsProduct('Rasp', ['deleted_at' => now()->subDay()]),
    ];
}

/**
 * @param  array<string, mixed>  $query
 */
function tabsList(array $query = [], string $class = ListTabsTestProductResource::class): Testable
{
    if (app(Resources::class)->find('products') === null) {
        app(Resources::class)->register(new $class);
    }

    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => 'products']);
}

function tabsContext(Testable $list): ListContext
{
    /** @var ListContext */
    return (fn () => $this->listContext())->call($list->instance());
}

it('makes the built-in tabs tabs, counted as today', function () {
    tabsProducts();

    $list = tabsList();
    $tabs = $list->instance()->tabs();

    expect(array_keys($tabs))->toBe(['all', 'published', 'drafts', 'scheduled', 'trash'])
        ->and($tabs)->each->toBeInstanceOf(Tab::class)
        ->and($tabs['trash']->isTrash())->toBeTrue()
        ->and($tabs['all']->getLabel())->toBe(__('hata::resources.list.tabs.all'))
        ->and($list->instance()->counts())->toBe(['all' => 4, 'published' => 2, 'drafts' => 1, 'scheduled' => 1, 'trash' => 1]);

    $list->assertSeeHtml('data-test="tab-all"')->assertSeeHtml('data-test="tab-badge-trash"');
});

it('drops a built-in tab with false', function () {
    ListTabsTestProductResource::$tabs = fn (): array => ['scheduled' => false];
    tabsProducts();

    tabsList()
        ->assertDontSeeHtml('data-test="tab-scheduled"')
        ->assertSeeHtml('data-test="tab-drafts"');

    expect(array_keys(tabsList()->instance()->tabs()))->toBe(['all', 'published', 'drafts', 'trash']);
});

it('changes a built-in tab with a closure', function () {
    ListTabsTestProductResource::$tabs = fn (): array => [
        'published' => fn (Tab $tab) => $tab->icon('check-circle'),
        'drafts' => function (Tab $tab): void {
            $tab->label('Not yet');
        },
        'missing' => fn (Tab $tab) => $tab->icon('x-mark'),
    ];

    $list = tabsList();
    $tabs = $list->instance()->tabs();

    expect($tabs['published']->getIcon())->toBe('check-circle')
        ->and($tabs['drafts']->getLabel())->toBe('Not yet')
        ->and($tabs)->not->toHaveKey('missing');

    $list->assertSee('Not yet');
});

it('narrows the list in an added tab, placed before the trash', function () {
    ListTabsTestProductResource::$tabs = fn (): array => [
        'dr' => Tab::make('Starts with Dr')->modifyQueryUsing(fn (Builder $query) => $query->where('name', 'like', 'Dr%')),
    ];
    $products = tabsProducts();

    $list = tabsList();

    expect(array_keys($list->instance()->tabs()))->toBe(['all', 'published', 'drafts', 'scheduled', 'dr', 'trash'])
        // not counted without badge()
        ->and($list->instance()->counts())->not->toHaveKey('dr');

    $list->assertSee('Starts with Dr')
        ->assertDontSeeHtml('data-test="tab-badge-dr"')
        ->set('activeTab', 'dr')
        ->assertSet('activeTab', 'dr')
        ->assertSeeHtml('data-test="list-row-'.$products['drill']->id.'"')
        ->assertSeeHtml('data-test="list-row-'.$products['driver']->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$products['saw']->id.'"');

    // a row action reaches only the tab's records
    tabsList(['tab' => 'dr'])->callAction('unpublish', record: $products['saw']->id)->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
});

it('counts a tab with badge() in the list\'s one count query', function () {
    ListTabsTestProductResource::$tabs = fn (): array => [
        'dr' => Tab::make('Starts with Dr')->modifyQueryUsing(fn (Builder $query) => $query->where('name', 'like', 'Dr%'))->badge(),
        'fixed' => Tab::make('Fixed')->badge(7)->badgeColor('amber'),
    ];
    tabsProducts();
    $list = tabsList();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $counts = $list->instance()->counts();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($counts)->toBe(['all' => 4, 'published' => 2, 'drafts' => 1, 'scheduled' => 1, 'dr' => 2, 'trash' => 1])
        ->and($queries)->toHaveCount(1)
        ->and($queries[0]['query'])->toContain('like');

    $list->assertSeeHtml('data-test="tab-badge-dr"')->assertSeeHtml('data-test="tab-badge-fixed"');
});

it('makes the map the whole list without automatic tabs', function () {
    ListTabsTestProductResource::$tabs = fn (): array => [
        'dr' => Tab::make('Starts with Dr')->modifyQueryUsing(fn (Builder $query) => $query->where('name', 'like', 'Dr%')),
        'rest' => Tab::make()->modifyQueryUsing(fn (Builder $query) => $query->where('name', 'not like', 'Dr%')),
    ];
    $products = tabsProducts();

    $list = tabsList([], ListTabsTestOwnTabsResource::class);

    expect(array_keys($list->instance()->tabs()))->toBe(['dr', 'rest'])
        ->and($list->instance()->tabs()['rest']->getLabel())->toBe('Rest');

    $list->assertSet('activeTab', 'dr')
        ->assertSeeHtml('data-test="list-row-'.$products['drill']->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$products['saw']->id.'"')
        ->assertDontSeeHtml('data-test="tab-trash"');
});

it('leaves the default tab out of the address', function () {
    ListTabsTestProductResource::$tabs = fn (): array => ['dr' => Tab::make('Dr')->modifyQueryUsing(fn (Builder $query) => $query->where('name', 'like', 'Dr%'))];
    ListTabsTestProductResource::$defaultTab = 'dr';
    $products = tabsProducts();

    $list = tabsList();
    $list->assertSet('activeTab', 'dr')->assertDontSeeHtml('data-test="list-row-'.$products['saw']->id.'"');
    expect($list->effects['url']['activeTab'])->toMatchArray(['as' => 'tab', 'except' => 'dr']);

    // another tab is in the address
    $all = tabsList(['tab' => 'all']);
    $all->assertSet('activeTab', 'all')->assertSeeHtml('data-test="list-row-'.$products['saw']->id.'"');
    expect($all->effects['url']['activeTab']['except'])->toBe('dr');

    // without a default of its own the first tab is the default
    ListTabsTestProductResource::$defaultTab = null;
    expect(tabsList()->effects['url']['activeTab']['except'])->toBe('all');
});

it('falls back to the default tab for an unknown one', function () {
    tabsList(['tab' => 'nope'])->assertSet('activeTab', 'all');
    tabsList()->set('activeTab', 'nope')->assertSet('activeTab', 'all');

    // an old link to a dropped All opens the first tab, without an error
    ListTabsTestProductResource::$tabs = fn (): array => ['all' => false];
    $list = tabsList(['tab' => 'all'])->assertOk()->assertSet('activeTab', 'published');
    expect($list->effects['url']['activeTab']['except'])->toBe('published');
});

it('lets a module add, change and remove a tab by key', function () {
    Hata::tabs('resources.products')
        ->add('dr', fn (): Tab => Tab::make('Module Dr')->modifyQueryUsing(fn (Builder $query) => $query->where('name', 'like', 'Dr%'))->badge())
        ->modify('published', fn (Tab $tab): Tab => $tab->icon('globe-alt'))
        ->remove('scheduled');
    // after the resource's own map
    ListTabsTestProductResource::$tabs = fn (): array => ['scheduled' => fn (Tab $tab) => $tab->label('Later')];
    tabsProducts();

    $list = tabsList();
    $tabs = $list->instance()->tabs();

    expect(array_keys($tabs))->toBe(['all', 'published', 'drafts', 'dr', 'trash'])
        ->and($tabs['published']->getIcon())->toBe('globe-alt')
        ->and($list->instance()->counts()['dr'])->toBe(2);

    $list->assertSee('Module Dr');
});

it('refuses a module tab that is not made by a closure', function () {
    expect(fn () => Hata::tabs('resources.products')->add('dr'))->toThrow(LogicException::class, 'list tab [dr]');
});

it('refuses a map entry that is no tab', function () {
    ListTabsTestProductResource::$tabs = fn (): array => ['dr' => 'Dr'];

    expect(fn () => tabsList())->toThrow(ViewException::class, 'The tab [dr] of [resources.products] is string');
});

it('follows Tab::trash() for the trash, whatever its key', function () {
    ListTabsTestProductResource::$tabs = fn (): array => [
        'live' => Tab::make('Live'),
        'bin' => Tab::trash('Bin'),
    ];
    $products = tabsProducts();

    $list = tabsList([], ListTabsTestOwnTabsResource::class);
    expect(tabsContext($list)->isTrash())->toBeFalse();

    $list->set('activeTab', 'bin')
        ->assertSeeHtml('data-test="list-row-'.$products['rasp']->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$products['drill']->id.'"');

    expect(tabsContext($list))->tab->toBe('bin')->isTrash()->toBeTrue();
    $list->assertActionVisible('emptyTrash', placement: 'toolbar');
});

it('empties only what a narrowed trash tab shows', function () {
    ListTabsTestProductResource::$tabs = fn (): array => [
        'trash' => fn (Tab $tab) => $tab->modifyQueryUsing(fn (Builder $query) => $query->where('name', 'like', 'R%')),
    ];
    $products = tabsProducts();
    $old = tabsProduct('Old saw', ['deleted_at' => now()->subDay()]);

    $list = tabsList(['tab' => 'trash'])
        ->assertSeeHtml('data-test="list-row-'.$products['rasp']->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$old->id.'"');

    expect($list->instance()->trashCount())->toBe(1)
        ->and($list->instance()->counts()['trash'])->toBe(1);

    $list->mountAction('emptyTrash', placement: 'toolbar')->callAction('emptyTrash', placement: 'toolbar');

    expect(Product::withTrashed()->find($products['rasp']->id))->toBeNull()
        ->and(Product::withTrashed()->find($old->id))->not->toBeNull();
});

it('refuses a trash tab on a resource without a trash', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'machines.view'])->create());
    Hata::tabs('resources.machines')->add('bin', fn (): Tab => Tab::trash());

    expect(fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'machines']))
        ->toThrow(ViewException::class, 'The tab [bin] of [resources.machines] is a Tab::trash(), but its records have no trash');
});

it('shows a tab only to the users its visible() and hidden() let see it', function () {
    ListTabsTestProductResource::$tabs = fn (): array => [
        'mine' => Tab::make('Mine')->visible(fn (User $user): bool => false),
        'theirs' => Tab::make('Theirs')->hidden(fn (User $user): bool => false),
        'nobody' => Tab::make('Nobody')->hidden(fn (User $user): bool => true),
    ];

    $list = tabsList(['tab' => 'mine']);

    expect(array_keys($list->instance()->tabs()))->toBe(['all', 'published', 'drafts', 'scheduled', 'theirs', 'trash']);
    // a hidden tab's key in the address opens the default tab
    $list->assertSet('activeTab', 'all')->assertDontSee('Mine')->assertSee('Theirs');
});

it('opens the first tab when the default tab is dropped', function () {
    ListTabsTestProductResource::$tabs = fn (): array => ['all' => false];
    ListTabsTestProductResource::$defaultTab = 'all';

    expect(tabsList()->assertSet('activeTab', 'published')->effects['url']['activeTab']['except'])->toBe('published');
});

it('renders a list with a counted tab of its own in one count query', function () {
    ListTabsTestProductResource::$tabs = fn (): array => [
        'dr' => Tab::make('Dr')->modifyQueryUsing(fn (Builder $query) => $query->where('name', 'like', 'Dr%'))->badge(),
    ];
    tabsProducts();
    app(Resources::class)->register(new ListTabsTestProductResource);

    DB::flushQueryLog();
    DB::enableQueryLog();
    tabsList()->assertSeeHtml('data-test="tab-badge-dr"');
    $counts = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'tab_0'));
    DB::disableQueryLog();

    expect($counts)->toHaveCount(1)
        ->and(array_values($counts)[0]['query'])->toContain('tab_5');
});

it('leaves the default tab out of the address it redirects to', function () {
    ListTabsTestProductResource::$redirects = true;
    app(Resources::class)->register(new ListTabsTestProductResource);

    Livewire::withQueryParams(['tab' => 'all', 'q' => 'saw'])->test('hata::admin.resources.index', ['resource' => 'products'])
        ->assertRedirect('/elsewhere?q=saw');
    Livewire::withQueryParams(['tab' => 'drafts'])->test('hata::admin.resources.index', ['resource' => 'products'])
        ->assertRedirect('/elsewhere?tab=drafts');
});
