<?php

use App\Models\User;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Hata;
use Hata\Http\Middleware\ServePanel;
use Hata\Pages\Page;
use Hata\Pages\Pages;
use Hata\Panels\AdminPanelProvider;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminAssets;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminTopbar;
use Hata\Support\Admin\DashboardWidgets;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Pages\ToolPage;
use Tests\Fixtures\Panels\PartnerPanelProvider;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\NoteResource;

beforeEach(function () {
    PartnerPanelProvider::$calls = 0;
    PartnerPanelProvider::$allows = true;
    config(['hata.panels' => [AdminPanelProvider::class, PartnerPanelProvider::class]]);
    app()->forgetInstance(Panels::class);
});

it('builds the panels of the config, in its order, by id', function () {
    $panels = Hata::panels()->all();

    expect(array_keys($panels))->toBe(['admin', 'partners'])
        ->and($panels['admin']->getPath())->toBe('admin')
        ->and($panels['admin']->provider())->toBeInstanceOf(AdminPanelProvider::class)
        ->and($panels['partners']->provider())->toBeInstanceOf(PartnerPanelProvider::class)
        ->and(Hata::panel('partners'))->toBe($panels['partners'])
        ->and(Hata::panels()->admin())->toBe($panels['admin'])
        ->and(Hata::panels()->find('nope'))->toBeNull()
        ->and(fn () => Hata::panel('nope'))->toThrow(InvalidArgumentException::class, 'nope');
});

it('resolves each provider\'s panel() once per request, and only when the panels are used', function () {
    expect(PartnerPanelProvider::$calls)->toBe(0);

    Hata::panels()->all();
    Hata::panels()->get('partners');
    Hata::panels()->all();

    expect(PartnerPanelProvider::$calls)->toBe(1);
});

it('lists a resource only in the panels that list it', function () {
    Hata::panels()->all();
    $resources = app(Resources::class);

    expect($resources->in('partners'))->toHaveKeys(['notes', 'makers'])
        ->and($resources->in('admin'))->not->toHaveKey('notes')
        ->and($resources->in('admin'))->toHaveKeys(['users', 'roles', 'makers', 'machines', 'offices'])
        ->and($resources->in('partners'))->not->toHaveKey('machines')
        ->and($resources->panelsOf('notes'))->toBe(['partners'])
        ->and($resources->all())->toHaveKey('notes');
});

it('keeps one definition and one set of permissions for a resource in two panels', function () {
    $resources = app(Resources::class);
    $maker = $resources->get('makers');
    $permissions = app(PermissionRegistry::class)->groups()['makers'];

    Hata::panels()->all();

    expect($resources->get('makers'))->toBe($maker)
        ->and($resources->panelsOf('makers'))->toBe(['admin', 'partners'])
        ->and($resources->panelsOf(MakerResource::class))->toBe(['admin', 'partners'])
        ->and($resources->panelsOf($maker))->toBe(['admin', 'partners'])
        ->and($resources->panelsOf(new NoteResource))->toBe(['partners'])
        ->and(app(PermissionRegistry::class)->groups()['makers'])->toBe($permissions);
});

it('still refuses another class under a taken key', function () {
    $other = new class extends MakerResource
    {
        public function key(): string
        {
            return 'makers';
        }
    };

    expect(fn () => app(Resources::class)->register($other, 'partners'))->toThrow(ResourceRegistrationException::class, 'already taken');
});

it('refuses a resource or a page registered twice for the same panel, as before panels', function () {
    Hata::panels()->all();
    $resources = app(Resources::class);
    $pages = app(Pages::class);

    expect(fn () => $resources->register(new MakerResource))->toThrow(ResourceRegistrationException::class, 'The resource key [makers] is already taken')
        ->and(fn () => $resources->register(new MakerResource, 'partners'))->toThrow(ResourceRegistrationException::class, 'The resource key [makers] is already taken')
        ->and(fn () => $pages->add(ReportsPage::class))->toThrow(InvalidArgumentException::class, 'its key [reports] is already the page '.ReportsPage::class.' in the panel [admin]')
        ->and(fn () => $pages->add(ToolPage::class, 'partners'))->toThrow(InvalidArgumentException::class, 'in the panel [partners]')
        ->and($resources->panelsOf('makers'))->toBe(['admin', 'partners'])
        ->and($pages->panelsOf('reports'))->toBe(['admin']);
});

it('refuses another panel\'s page keyed like an admin section for the real reason: keys are the same in every panel', function () {
    $page = new class extends Page
    {
        public function key(): string
        {
            return 'content';
        }
    };

    expect(fn () => app(Pages::class)->add($page::class, 'partners'))
        ->toThrow(InvalidArgumentException::class, 'cannot be registered in the panel [partners]: its key [content] is taken by an admin section, and a page\'s key is the same in every panel.');
});

it('lists a page only in the panels that list it', function () {
    Hata::panels()->all();
    $pages = app(Pages::class);

    expect($pages->in('partners'))->toHaveKey('tool')
        ->and($pages->in('admin'))->not->toHaveKey('tool')
        ->and($pages->in('admin'))->toHaveKey('reports')
        ->and($pages->panelsOf('tool'))->toBe(['partners'])
        ->and($pages->panelsOf('reports'))->toBe(['admin']);

    $pages->add(ReportsPage::class, 'partners');

    expect($pages->panelsOf('reports'))->toBe(['admin', 'partners'])
        ->and($pages->in('partners'))->toHaveKeys(['tool', 'reports'])
        ->and($pages->in('partners')['tool']->class)->toBe(ToolPage::class);
});

it('gives the pages of a cluster with its own path no panel', function () {
    $pages = app(Pages::class);

    expect($pages->panelsOf('profile'))->toBe([])
        ->and($pages->in('admin'))->not->toHaveKey('profile');

    $pages->add($pages->find('profile')->class, 'partners');

    expect($pages->panelsOf('profile'))->toBe([])
        ->and($pages->in('partners'))->not->toHaveKey('profile');
});

it('finds the first panel, in config order, a user may enter', function () {
    seedRolesAndPermissions();

    $admin = User::factory()->withPermissions(['admin.access'])->create();
    $plain = User::factory()->create();
    $super = User::factory()->withRole('super-admin')->create();

    expect(Hata::panels()->firstFor($admin)?->getId())->toBe('admin')
        ->and(Hata::panels()->firstFor($plain)?->getId())->toBe('partners')
        ->and(Hata::panels()->firstFor($super)?->getId())->toBe('admin');

    PartnerPanelProvider::$allows = false;

    expect(Hata::panels()->firstFor($plain))->toBeNull()
        ->and(Hata::panels()->firstFor($super)?->getId())->toBe('admin');
});

it('gives each panel its own menu, topbar, dashboard and assets, the admin\'s being Hata\'s', function () {
    $panels = Hata::panels();

    expect($panels->menu('admin'))->toBe(Hata::menu())->toBe(app(AdminMenu::class))
        ->and($panels->topbar('admin'))->toBe(Hata::topbar())
        ->and($panels->dashboard('admin'))->toBe(Hata::dashboard())
        ->and($panels->assets('admin'))->toBe(Hata::assets())
        ->and($panels->menu('partners'))->toBeInstanceOf(AdminMenu::class)->not->toBe(Hata::menu())
        ->and($panels->menu('partners'))->toBe($panels->menu('partners'))
        ->and($panels->topbar('partners'))->toBeInstanceOf(AdminTopbar::class)->not->toBe(Hata::topbar())
        ->and($panels->dashboard('partners'))->toBeInstanceOf(DashboardWidgets::class)->not->toBe(Hata::dashboard())
        ->and($panels->assets('partners'))->toBeInstanceOf(AdminAssets::class)->not->toBe(Hata::assets())
        ->and(Hata::panel('partners')->menu())->toBe($panels->menu('partners'))
        ->and(PartnerPanelProvider::$calls)->toBe(1);
});

it('creates a panel\'s menu without building the panels', function () {
    Hata::panels()->menu('partners');

    expect(PartnerPanelProvider::$calls)->toBe(0);
});

it('serves a route in its panel, closed to a user the panel refuses', function () {
    Route::middleware(['web', 'auth', ServePanel::class.':partners'])
        ->get('panel-probe', fn () => Hata::currentPanel()?->getId());

    seedRolesAndPermissions();
    $this->actingAs(User::factory()->create());

    $this->get('/panel-probe')->assertOk()->assertSeeText('partners');

    PartnerPanelProvider::$allows = false;

    $this->get('/panel-probe')->assertForbidden();

    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get('/panel-probe')->assertOk();
});

it('keeps the current panel for one request', function () {
    expect(Hata::currentPanel())->toBeNull();

    $panel = Hata::panel('partners');
    app(CurrentPanel::class)->set($panel);

    expect(Hata::currentPanel())->toBe($panel);

    app()->forgetScopedInstances();

    expect(Hata::currentPanel())->toBeNull();

    app(CurrentPanel::class)->set($panel);
    app(CurrentPanel::class)->clear();

    expect(Hata::currentPanel())->toBeNull()
        ->and($panel)->toBeInstanceOf(Panel::class);
});
