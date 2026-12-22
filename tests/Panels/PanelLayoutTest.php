<?php

use App\Hata\Resources\OrderResource;
use App\Models\User;
use Hata\Hata;
use Hata\Models\Media;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panels;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Support\Admin\ContentWidth;
use Hata\Support\Assets\HataAssets;
use Illuminate\Foundation\Vite;
use Illuminate\Foundation\ViteFonts;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
});

it('draws the partner panel with its own brand and menu, not the admin\'s', function () {
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $this->get('/partners')
        ->assertOk()
        ->assertSee('Partners')
        ->assertSee('- Partners'."\n</title>", false)
        ->assertSee('href="'.route('partners.dashboard').'"', false)
        ->assertSee('href="/partners/stats"', false)
        ->assertSee('data-menu-group', false)
        ->assertDontSee('href="/admin/media"', false)
        ->assertDontSee('data-test="panel-top-navigation"', false)
        // no desktop top bar: the partner panel has no top bar items and no bell
        ->assertDontSee('data-test="admin-topbar"', false);
});

it('draws the admin for an admin as before', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get('/admin')
        ->assertOk()
        ->assertSee(config('app.name'))
        ->assertSee('href="'.route('admin.dashboard').'"', false)
        ->assertSee('href="/admin/media"', false)
        ->assertSee('data-test="admin-topbar"', false)
        ->assertDontSee('href="/partners/stats"', false)
        ->assertDontSee('data-test="panel-top-navigation"', false);
});

it('draws the account pages in the first panel the user may enter', function () {
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $this->get(route('account.profile'))
        ->assertOk()
        ->assertSee('Partners')
        ->assertSee('href="'.route('partners.dashboard').'"', false)
        ->assertSee('href="/partners/stats"', false)
        ->assertDontSee('href="/admin/media"', false);

    // nothing is remembered: the request is outside every panel
    expect(app(CurrentPanel::class)->get())->toBeNull();
});

it('draws the account pages of a user with no panel with the site\'s brand and no menu', function () {
    $this->actingAs(User::factory()->create(['email' => 'someone@example.test']));

    $this->get(route('account.profile'))
        ->assertOk()
        ->assertSee(site_name())
        ->assertSee('href="'.home_url().'"', false)
        ->assertDontSee('data-menu-group', false)
        ->assertDontSee('data-test="admin-topbar"', false)
        ->assertDontSee('href="/partners/stats"', false);
});

it('puts the menu across the top for a panel with top navigation', function () {
    app(Panels::class)->get('partners')->topNavigation();
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $this->get('/partners')
        ->assertOk()
        ->assertSee('data-test="panel-top-navigation"', false)
        ->assertSee('href="/partners/stats"', false)
        ->assertSee('Partners')
        ->assertDontSee('href="/admin/media"', false);
});

it('shows a menu badge in the top navigation, in a dropdown too', function () {
    app(Panels::class)->get('partners')->topNavigation();
    Hata::panel('partners')->menu()->group('extra', 'Extra', 900)
        ->add(new AdminMenuItem('one', 'One', 'star', 'partners.dashboard', null, 'extra', badge: fn (): int => 41))
        ->add(new AdminMenuItem('two', 'Two', 'star', 'partners.dashboard', null, 'extra', parent: 'one', badge: fn (): int => 42));
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $html = (string) $this->get('/partners')->assertOk()->getContent();
    $top = substr($html, 0, (int) strpos($html, '<!-- Mobile menu -->'));

    expect($top)->toMatch('~>\s*41\s*</span>~')->toMatch('~>\s*42\s*</span>~');
});

it('prints the panel\'s colours, and the site\'s scheme elsewhere', function () {
    config(['hata.panel.colors.scheme' => 'rose']);
    app(Panels::class)->get('partners')->colors(['accent' => 'emerald']);
    $this->actingAs(User::factory()->withRole('super-admin')->create(['email' => 'ann@partner.test']));

    $this->get('/partners')->assertOk()->assertSee('--color-accent:#059669;', false)->assertDontSee('--color-accent:#e11d48;', false);
    $this->get('/admin')->assertOk()->assertSee('--color-accent:#e11d48;', false)->assertDontSee('--color-accent:#059669;', false);
});

it('takes a custom accent and gray as the panel\'s colours', function () {
    app(Panels::class)->get('partners')->colors(['accent' => '#123456', 'gray' => 'slate']);
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $this->get('/partners')->assertOk()->assertSee('--color-accent:#123456;', false)->assertSee('--color-zinc-50:#f8fafc;', false);
});

it('shows the panel\'s logo in place of the site\'s', function () {
    app(Panels::class)->get('partners')->brandLogo(fn (): string => 'https://cdn.example.test/partners.svg');
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $this->get('/partners')->assertOk()->assertSee('src="https://cdn.example.test/partners.svg"', false);
});

it('prints only the current panel\'s assets', function () {
    foreach (['admin-only', 'partners-only'] as $module) {
        File::ensureDirectoryExists(public_path("vendor/{$module}"));
        File::put(public_path("vendor/{$module}/manifest.json"), json_encode([
            "resources/css/{$module}.css" => ['file' => "assets/{$module}.css", 'src' => "resources/css/{$module}.css", 'isEntry' => true],
        ]));
    }

    Hata::assets()->add('vendor/admin-only', ['resources/css/admin-only.css']);
    Hata::panel('partners')->assets()->add('vendor/partners-only', ['resources/css/partners-only.css']);
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get('/partners')->assertOk()->assertSee('partners-only', false)->assertDontSee('admin-only', false);
    $this->get('/admin')->assertOk()->assertSee('admin-only', false)->assertDontSee('partners-only', false);
});

it('takes the panel\'s width and alignment between a page\'s own and the config', function () {
    config(['hata.panel.max_content_width' => '5xl', 'hata.panel.content_alignment' => 'left']);
    app(Panels::class)->get('partners')->maxContentWidth('3xl')->contentAlignment('center');

    expect(ContentWidth::panel('orders')->size)->toBe('5xl');

    app(CurrentPanel::class)->set(Hata::panel('partners'));

    $width = ContentWidth::panel('orders');
    $own = ContentWidth::resolve('orders', '7xl', 'left');

    expect([$width->size, $width->state])->toBe(['3xl', 'center'])
        ->and([$own->size, $own->state])->toBe(['7xl', 'left']);

    app(Panels::class)->get('partners')->maxContentWidth('huge');

    expect(fn () => ContentWidth::panel('orders'))->toThrow(InvalidArgumentException::class, 'The panel [partners] maxContentWidth() is [huge]');
});

it('chooses the chrome: the current panel, else the first the user may enter, else none', function () {
    $panels = app(Panels::class);
    $partner = User::factory()->create(['email' => 'ann@partner.test']);
    $admin = User::factory()->withRole('super-admin')->create();

    expect($panels->chromeFor(null))->toBeNull()
        ->and($panels->chromeFor(User::factory()->create()))->toBeNull()
        ->and($panels->chromeFor($partner)?->getId())->toBe('partners')
        ->and($panels->chromeFor($admin)?->getId())->toBe('admin');

    app(CurrentPanel::class)->set(Hata::panel('partners'));

    expect($panels->chromeFor($admin)?->getId())->toBe('partners');
});

it('links the media picker to the library in the admin only', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $media = Media::factory()->image()->create(['name' => 'photo.webp']);

    app(CurrentPanel::class)->set(Hata::panel('admin'));
    Livewire::test('hata::media-picker', ['accept' => 'image'])
        ->call('openPicker')
        ->call('pick', $media->id)
        ->assertSee('data-test="media-picker-library-link"', false);

    app(CurrentPanel::class)->set(Hata::panel('partners'));
    Livewire::test('hata::media-picker', ['accept' => 'image'])
        ->call('openPicker')
        ->call('pick', $media->id)
        ->assertSet('linksToLibrary', false)
        ->assertDontSee('data-test="media-picker-library-link"', false);
});

it('takes a group the partner panel never declared from the admin\'s menu', function () {
    Hata::menu()->group('catalog', 'Catalogue', 15, collapsible: true);
    OrderResource::$group = 'catalog';
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $menu = Hata::panel('partners')->menu()->for(auth()->user());

    expect($menu['catalog'] ?? null)->toMatchArray(['label' => 'Catalogue', 'collapsible' => true]);

    $this->get('/partners')->assertOk()->assertSee('data-menu-group="catalog"', false)->assertSee('Catalogue');
});

it('makes a group no menu declared on the fly in the partner panel, after its own groups', function () {
    OrderResource::$group = 'sales-desk';
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $menu = Hata::panel('partners')->menu()->for(auth()->user());

    expect(array_key_last($menu))->toBe('sales-desk')
        ->and($menu['sales-desk'])->toMatchArray(['label' => 'Sales Desk', 'collapsible' => false]);

    $this->get('/partners')->assertOk()->assertSee('Sales Desk');

    app(Panels::class)->get('partners')->topNavigation();
    $this->get('/partners')->assertOk()->assertSee('Sales Desk');
});

it('keeps the admin\'s menu strict about undeclared groups', function () {
    Hata::menu()->add(new AdminMenuItem('stray', 'Stray', 'star', 'admin.dashboard', null, 'nowhere'));

    expect(fn () => Hata::menu()->for(User::factory()->withRole('super-admin')->create()))
        ->toThrow(LogicException::class, 'its group [nowhere] was never declared');
});

it('links the media picker to the library outside every panel only for a user who may enter the admin', function () {
    expect(app(CurrentPanel::class)->get())->toBeNull();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'media.view'])->create());
    Livewire::test('hata::media-picker', ['accept' => 'image'])->assertSet('linksToLibrary', true);

    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));
    Livewire::test('hata::media-picker', ['accept' => 'image'])->assertSet('linksToLibrary', false);
});

describe('a panel\'s own look', function () {
    afterEach(function () {
        File::delete([public_path(HataAssets::DIRECTORY.'/fonts-manifest.json'), ...File::glob(public_path(HataAssets::DIRECTORY.'/assets/fonts-*.css'))]);
        app(ViteFonts::class)->flush();
    });

    it('prints the panel\'s CSS, font and favicon on its pages only, the admin\'s head untouched', function () {
        // Vite keeps each manifest it read for the whole process: drop one an earlier test of the run left behind
        (new ReflectionProperty(Vite::class, 'manifests'))->setValue(null, []);
        File::ensureDirectoryExists(public_path('build'));
        File::put(public_path('build/manifest.json'), json_encode([
            'resources/css/panels/partners.css' => ['file' => 'assets/partners-look.css', 'src' => 'resources/css/panels/partners.css', 'isEntry' => true],
        ]));
        // Hata's own font, as a published build has it (removed after each test of this group)
        File::ensureDirectoryExists(public_path(HataAssets::DIRECTORY.'/assets'));
        File::copy(Hata::path('dist/fonts-manifest.json'), public_path(HataAssets::DIRECTORY.'/fonts-manifest.json'));

        foreach (File::glob(Hata::path('dist/assets/fonts-*.css')) as $fontCss) {
            File::copy($fontCss, public_path(HataAssets::DIRECTORY.'/assets/'.basename($fontCss)));
        }

        app(Panels::class)->get('partners')
            ->viteTheme('resources/css/panels/partners.css')
            ->font('Inter')
            ->favicon('/partners-icon.svg');
        $this->actingAs(User::factory()->withRole('super-admin')->create(['email' => 'ann@partner.test']));

        $this->get('/partners')->assertOk()
            ->assertSee('build/assets/partners-look.css', false)
            ->assertSee('<link rel="preconnect" href="https://fonts.bunny.net">', false)
            ->assertSee('<link rel="stylesheet" href="https://fonts.bunny.net/css?family=inter:400,500,600">', false)
            ->assertSee(":root { --font-sans: 'Inter', ui-sans-serif", false)
            ->assertSee('<link rel="icon" href="/partners-icon.svg">', false)
            ->assertDontSee('favicon.ico', false)
            ->assertDontSee('Instrument Sans', false);

        $this->get('/admin')->assertOk()
            ->assertDontSee('partners-look', false)
            ->assertDontSee('fonts.bunny.net', false)
            ->assertDontSee('--font-sans:', false)
            ->assertDontSee('partners-icon', false)
            ->assertSee('favicon.ico', false)
            ->assertSee('Instrument Sans', false);
    });

    it('takes a self-hosted font stylesheet without the Bunny preconnect', function () {
        app(Panels::class)->get('partners')->font('Inter', '/fonts/inter.css');
        $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

        $this->get('/partners')->assertOk()
            ->assertSee('<link rel="stylesheet" href="/fonts/inter.css">', false)
            ->assertDontSee('fonts.bunny.net', false);
    });

    it('draws a light-only panel with no dark class, and its stored appearance kept off', function () {
        app(Panels::class)->get('partners')->darkMode(false);
        $this->actingAs(User::factory()->withRole('super-admin')->create(['email' => 'ann@partner.test']));

        $this->get('/partners')->assertOk()
            ->assertSee('data-hata-light>', false)
            ->assertDontSee('class="dark"', false)
            ->assertSee("hasAttribute('data-hata-light')", false);

        // the admin and the account pages (drawn in the first panel's chrome) follow the user's own choice
        foreach (['/admin', route('account.profile')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('class="dark"', false)
                ->assertDontSee('data-hata-light>', false)
                ->assertSee("window.localStorage.getItem('flux.appearance')", false);
        }
    });

    it('adds no appearance script while every panel may be dark', function () {
        $this->actingAs(User::factory()->withRole('super-admin')->create());

        $this->get('/admin')->assertOk()->assertSee('class="dark"', false)->assertDontSee('data-hata-light', false);
    });
});
