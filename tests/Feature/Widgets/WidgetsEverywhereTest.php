<?php

use App\Models\User;
use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Hata;
use Hata\Livewire\Account\SecurityPage;
use Hata\Models\Entry;
use Hata\Pages\Page;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Hata\Widgets\PageWidgetsFallback;
use Hata\Widgets\WidgetEntry;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Pages\BareViewWidgetsPage;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\WidgetMachineResource;
use Tests\Fixtures\Widgets\EchoWidget;
use Tests\Fixtures\Widgets\FooterNoteWidget;
use Tests\Fixtures\Widgets\HiddenWidget;

beforeEach(function () {
    seedRolesAndPermissions();
    app(ContentTypes::class)
        ->register(new TextBlock)
        ->register(new ContactsBlock)
        ->register(new SliderBlock)
        ->register(new MenuBlock);
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
        'theme' => 'blocks',
    ]);
    WidgetMachineResource::$header = [];
    WidgetMachineResource::$footer = [];
    WidgetMachineResource::$recordHeader = [];
    WidgetMachineResource::$recordFooter = [];
    app(Resources::class)->register(new WidgetMachineResource);
    $this->actingAs(User::factory()->withRole('super-admin')->create());
});

/**
 * Every admin screen, with the target `Hata::widgets()` aims at it and its address (made when the test runs), or the
 * component and its parameters for a screen opened as a component (a resource registered by the test, a page behind
 * the password confirmation).
 *
 * @return array<string, array{string, Closure(): (string|array{string, array<string, mixed>})}>
 */
function everyWidgetScreen(): array
{
    return [
        'a resource list' => ['resources.widget-machines', fn () => ['hata::admin.resources.index', ['resource' => 'widget-machines']]],
        'a resource create page' => ['resources.widget-machines.create', fn () => ['hata::admin.resources.create', ['resource' => 'widget-machines']]],
        'a resource edit page' => ['resources.widget-machines.record', fn () => ['hata::admin.resources.edit', ['resource' => 'widget-machines', 'record' => Machine::query()->forceCreate(['name' => 'Press'])->id]]],
        'the users list' => ['resources.users', fn () => route('admin.users.index')],
        'the roles create page' => ['resources.roles.create', fn () => route('admin.roles.create')],
        'a content list' => ['content.pages', fn () => route('admin.content.index', ['resource' => 'pages'])],
        'a content create page' => ['content.pages.create', fn () => route('admin.content.create', ['resource' => 'pages'])],
        'a content edit page' => ['content.pages.record', fn () => route('admin.content.edit', ['resource' => 'pages', 'record' => Entry::factory()->create(['type' => 'pages'])->id])],
        'all blocks' => ['content.@blocks', fn () => route('admin.blocks.all.index')],
        'block positions' => ['pages.block-positions', fn () => route('admin.pages.block-positions')],
        'themes' => ['pages.themes', fn () => route('admin.pages.themes')],
        'a theme\'s settings' => ['pages.theme-settings', fn () => route('admin.pages.themes.settings', ['key' => 'full'])],
        'site settings' => ['pages.site-settings', fn () => route('admin.pages.site-settings')],
        'access settings' => ['pages.access-settings', fn () => route('admin.pages.access-settings')],
        'appearance settings' => ['pages.appearance-settings', fn () => route('admin.pages.appearance-settings')],
        'mail settings' => ['pages.mail-settings', fn () => route('admin.pages.mail-settings')],
        'media settings' => ['pages.media-settings', fn () => route('admin.pages.media-settings')],
        'languages settings' => ['pages.languages-settings', fn () => route('admin.pages.languages-settings')],
        'content types settings' => ['pages.content-types-settings', fn () => route('admin.pages.content-types-settings')],
        'maintenance actions' => ['pages.maintenance-actions', fn () => route('admin.pages.maintenance-actions')],
        'maintenance journal' => ['pages.maintenance-journal', fn () => route('admin.pages.maintenance-journal')],
        'maintenance logs' => ['pages.maintenance-logs', fn () => route('admin.pages.maintenance-logs')],
        'the account profile' => ['pages.profile', fn () => route('account.profile')],
        'the account security' => ['pages.security', fn () => [SecurityPage::class, []]],
        'the account appearance' => ['pages.appearance', fn () => route('account.appearance')],
        'the account language' => ['pages.language', fn () => route('account.language')],
        'a site page with its own view' => ['pages.own-view-form', fn () => route('admin.pages.own-view-form')],
    ];
}

dataset('every widget screen', fn () => everyWidgetScreen());

/**
 * The HTML of a screen: its page, or its component.
 *
 * @param  string|array{string, array<string, mixed>}  $screen
 */
function widgetScreenHtml(string|array $screen): string
{
    return is_string($screen)
        ? (string) test()->get($screen)->assertOk()->getContent()
        : Livewire::test($screen[0], $screen[1])->html();
}

it('draws a module\'s header widget under the header and its footer widget after the content of every admin screen', function (string $target, Closure $url) {
    Hata::widgets($target)
        ->add(WidgetEntry::make(EchoWidget::class))
        ->add(WidgetEntry::make(FooterNoteWidget::class)->footer());

    $html = widgetScreenHtml($url());
    $header = strpos($html, 'data-test="page-header"');
    $echo = strpos($html, 'Echo-Heading');
    $footer = strpos($html, 'Footer-Note');

    expect(substr_count($html, 'data-test="widget-grid"'))->toBe(2)
        ->and($header)->not->toBeFalse()
        ->and($echo)->toBeGreaterThan($header)
        ->and($footer)->toBeGreaterThan($echo)
        // each drawn once, whichever of the shared header, the central area or the fallback drew it
        ->and(substr_count($html, 'Echo-Heading'))->toBe(1)
        ->and(substr_count($html, 'Footer-Note'))->toBe(1);
})->with('every widget screen');

it('keeps every admin screen without widgets at its queries, and draws no grid', function (string $target, Closure $url) {
    $address = $url();
    widgetScreenHtml($address);

    DB::enableQueryLog();
    $html = widgetScreenHtml($address);
    $before = count(DB::getQueryLog());
    DB::flushQueryLog();

    // widgets on another screen only
    Hata::widgets('pages.reports')->add(WidgetEntry::make(EchoWidget::class));
    widgetScreenHtml($address);
    $after = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($after)->toBe($before)
        ->and($html)->not->toContain('data-test="widget-grid"');
})->with('every widget screen');

it('draws the widgets of a site page with a bare view of its own in its root element, with no call', function () {
    Hata::pages()->add(BareViewWidgetsPage::class);

    $html = Livewire::test(BareViewWidgetsPage::class)->html();

    expect($html)->toContain('data-test="bare-view"')
        ->and(substr_count($html, 'data-test="widget-grid"'))->toBe(2)
        ->and(strpos($html, 'data-test="header-widgets"'))->toBeLessThan(strpos($html, 'Bare-Heading'))
        ->and(strpos($html, 'Bare-Body'))->toBeLessThan(strpos($html, 'data-test="footer-widgets"'))
        ->and(strrpos($html, '</section>'))->toBeGreaterThan(strpos($html, 'Footer-Note'));
});

it('draws no grid for a header or footer widget no one may see', function () {
    Hata::widgets('pages.themes')
        ->add(WidgetEntry::make(HiddenWidget::class))
        ->add(new WidgetEntry('hidden-footer', HiddenWidget::class, position: 'footer'));

    $html = $this->get(route('admin.pages.themes'))->assertOk()->getContent();

    expect($html)->not->toContain('data-test="widget-grid"')
        ->and($html)->not->toContain('Hidden-Title');
});

it('keeps the key of the theme settings\' widget target from a page', function () {
    $page = new class extends Page
    {
        public function key(): string
        {
            return 'theme-settings';
        }
    };

    Hata::pages()->add($page::class);
})->throws(InvalidArgumentException::class, "its key [theme-settings] is the theme settings' widget target (pages.theme-settings).");

it('keeps the dashboard\'s widgets its own', function () {
    Hata::widgets('pages.dashboard');
})->throws(LogicException::class, 'a dashboard is widgets in one grid of its own');

it('puts the widgets in the root element, past a > in a quoted attribute, and leaves HTML without a root as it is', function () {
    expect(PageWidgetsFallback::insert('<div wire:id="1" x-data="{ a: 1 > 0 }"><p>x</p></div>', 'H', 'F'))
        ->toBe('<div wire:id="1" x-data="{ a: 1 > 0 }"><div class="hata-widget-area mb-6" data-test="header-widgets">H</div><p>x</p><div class="hata-widget-area mt-6" data-test="footer-widgets">F</div></div>')
        ->and(PageWidgetsFallback::insert('plain text', 'H', null))->toBe('plain text');
});

it('puts the footer before the root\'s own closing tag, not into markup after it or a nested element of its name', function () {
    expect(PageWidgetsFallback::insert('<div id="root"><div>inner</div></div><!-- after --><span>tail</span>', null, 'F'))
        ->toBe('<div id="root"><div>inner</div><div class="hata-widget-area mt-6" data-test="footer-widgets">F</div></div><!-- after --><span>tail</span>')
        ->and(PageWidgetsFallback::insert('<section><br/><section>x</section></section><section>second</section>', null, 'F'))
        ->toBe('<section><br/><section>x</section><div class="hata-widget-area mt-6" data-test="footer-widgets">F</div></section><section>second</section>')
        ->and(PageWidgetsFallback::insert('<div>never closed', 'H', 'F'))->toBe('<div>never closed')
        ->and(PageWidgetsFallback::insert('<div><!-- <div> --><script>let a = "<div>"</script><style>/* </div> */</style></div><p>after</p>', null, 'F'))
        ->toBe('<div><!-- <div> --><script>let a = "<div>"</script><style>/* </div> */</style><div class="hata-widget-area mt-6" data-test="footer-widgets">F</div></div><p>after</p>');
});
