<?php

use App\Models\User;
use Hata\Hata;
use Hata\Models\Media;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panels;
use Hata\Support\Admin\ContentWidth;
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
        // the admin's top bar (the link to the site) is the admin's only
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
