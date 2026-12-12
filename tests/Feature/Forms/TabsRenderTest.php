<?php

use App\Models\User;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Hata;
use Hata\Resources\Resource;
use Illuminate\Support\MessageBag;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Pages\TabbedFormPage;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    seedRolesAndPermissions();
    TabbedFormPage::$components = null;
    TabbedFormPage::$configure = null;
    Hata::pages()->add(TabbedFormPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'tabbed-form.view', 'tab-desks.view', 'tab-desks.create'])->create());
});

/**
 * The configs of every `formTabs` in the HTML, in order.
 *
 * @return list<array<string, mixed>>
 */
function formTabsConfigs(string $html): array
{
    preg_match_all("/formTabs\\(JSON\\.parse\\('(.*?)'\\)\\)/", html_entity_decode($html, ENT_QUOTES), $matches);

    return array_map(fn (string $js): array => json_decode(json_decode('"'.$js.'"'), true), $matches[1]);
}

/**
 * The bar item of the tab `$id`, from its opening tag to its end.
 */
function formTabItem(string $html, string $id): string
{
    preg_match('/<(a|button)\b[^>]*data-test="form-tab-'.preg_quote($id, '/').'"[^>]*>.*?<\/\1>/s', $html, $match);

    return $match[0] ?? '';
}

/**
 * The page with the tabbed form, as the tests draw it.
 */
function tabbedPage(): Testable
{
    return Livewire::test(TabbedFormPage::class);
}

it('draws every tab panel with its fields in one form', function () {
    $page = tabbedPage()->assertOk();
    $html = $page->html();

    foreach (['x', 'y', 'z'] as $id) {
        $page->assertSeeHtml('data-test="form-tab-'.$id.'"')
            ->assertSeeHtml('data-tab-panel="'.$id.'"');
    }

    foreach (['a', 'b', 'c', 'd'] as $name) {
        expect(substr_count($html, 'data-test="field-'.$name.'"'))->toBe(1);
    }

    expect(substr_count($html, '<form id="page-form"'))->toBe(1)
        ->and($html)->toContain('data-test="form-tabs-x"')
        ->and($html)->toContain('data-test="form-tabs-z"')
        ->and($html)->toContain('data-test="form-section-s"');
});

it('opens the active tab on the server and hides the others until Alpine takes over', function () {
    $html = tabbedPage()->html();

    expect($html)->toMatch('/data-tab-panel="x"(?![^>]*display: none)[^>]*>/')
        ->and($html)->toMatch('/data-tab-panel="y"[^>]*style="display: none;"/')
        ->and(formTabItem($html, 'x'))->toMatch('/\sdata-current[\s=>]/')
        ->and(formTabItem($html, 'y'))->not->toMatch('/\sdata-current[\s=>]/');
});

it('marks the tabs that hold an error after a failed save, outer tabs included', function () {
    $page = tabbedPage()->call('save')->assertHasErrors(['data.d'])->assertDispatched('record-form-invalid');
    $html = $page->html();

    expect($html)->toMatch('/data-test="form-tab-y"[^>]*data-tab-errors="1"/')
        ->and($html)->toMatch('/data-test="form-tab-z"[^>]*data-tab-errors="1"/')
        ->and($html)->toMatch('/data-test="form-tab-x"[^>]*data-tab-errors="0"/')
        ->and($html)->toMatch('/data-tab-panel="y"[^>]*data-tab-errors="1"/')
        ->and(formTabItem($html, 'y'))->toContain(trans_choice('hata::forms.tabs.errors', 1))
        ->and(formTabItem($html, 'x'))->not->toContain(trans_choice('hata::forms.tabs.errors', 1));
});

it('keeps the tabs\' root and config through the re-render of a failed save, so the morph keeps the open tab', function () {
    $page = tabbedPage();
    $before = $page->html();
    $after = $page->call('save')->html();

    preg_match_all('/wire:key="([^"]*tabs[^"]*)"/', $before, $keysBefore);
    preg_match_all('/wire:key="([^"]*tabs[^"]*)"/', $after, $keysAfter);

    expect(formTabsConfigs($after))->toBe(formTabsConfigs($before))
        ->and($keysAfter[1])->toBe($keysBefore[1])
        ->and($keysAfter[1])->not->toBe([]);
});

it('leaves the open tab to the browser on a re-render: no panel hidden, no item current, whatever the address', function () {
    TabbedFormPage::$configure = fn (Tabs $tabs) => $tabs->persistTabInQueryString();

    foreach (['set' => fn (Testable $page) => $page->set('data.a', 'changed'), 'failed save' => fn (Testable $page) => $page->call('save')] as $update) {
        $html = $update(Livewire::withQueryParams(['tab' => 'y'])->test(TabbedFormPage::class))->html();

        expect($html)->not->toContain('display: none')
            ->and(preg_match_all('/<(?:a|button)\b[^>]*\sdata-current[\s=>]/', $html))->toBe(0)
            ->and($html)->toContain("x-show=\"open === 'x'\"")
            ->and(formTabItem($html, 'y'))->toContain("x-bind:data-current=\"open === 'y'\"");
    }
});

it('counts errors per tab path, nested tabs counted into their outer tab', function () {
    $form = Form::make([
        TextInput::make('a'),
        Tabs::make()->tabs([
            Tab::make('X')->schema([TextInput::make('b'), Repeater::make('rows')->schema([TextInput::make('city')])]),
            Tab::make('Y')->schema([Tabs::make()->tabs([Tab::make('Z')->schema([TextInput::make('d')])])]),
        ]),
    ]);

    $errors = new MessageBag([
        'data.a' => ['A'],
        'data.b' => ['B', 'B again'],
        'data.rows.0.city' => ['City'],
        'data.d' => ['D'],
        'other' => ['Other'],
    ]);

    expect($form->tabErrors($errors))->toBe(['x' => 2, 'y' => 1, 'y.z' => 1])
        ->and($form->tabErrors(new MessageBag))->toBe([])
        ->and(Form::make([TextInput::make('a')])->tabErrors($errors))->toBe([]);
});

it('passes the query key, the active tab and the ids to the browser', function () {
    TabbedFormPage::$configure = fn (Tabs $tabs) => $tabs->persistTabInQueryString('section')->activeTab(2);

    $configs = formTabsConfigs(tabbedPage()->html());

    expect($configs[0])->toBe(['ids' => ['x', 'y'], 'active' => 'y', 'queryKey' => 'section'])
        ->and($configs[1])->toBe(['ids' => ['z'], 'active' => 'z', 'queryKey' => null]);
});

it('opens the first tab when the active tab is out of range', function () {
    TabbedFormPage::$configure = fn (Tabs $tabs) => $tabs->activeTab(9);

    expect(formTabsConfigs(tabbedPage()->html())[0]['active'])->toBe('x');
});

it('opens the tab named in the query string, and the active one for an unknown name', function () {
    TabbedFormPage::$configure = fn (Tabs $tabs) => $tabs->persistTabInQueryString();

    $known = Livewire::withQueryParams(['tab' => 'y'])->test(TabbedFormPage::class)->html();
    $unknown = Livewire::withQueryParams(['tab' => 'nope'])->test(TabbedFormPage::class)->html();

    expect($known)->toMatch('/data-tab-panel="y"(?![^>]*display: none)[^>]*>/')
        ->and($known)->toMatch('/data-tab-panel="x"[^>]*style="display: none;"/')
        ->and($unknown)->toMatch('/data-tab-panel="x"(?![^>]*display: none)[^>]*>/');
});

it('draws a vertical bar as a list from md up', function () {
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'tab-desks';
        }

        public function form(): array
        {
            return [
                Tabs::make()->vertical()->tabs([
                    Tab::make('Main')->schema([TextInput::make('name')]),
                    Tab::make('More')->schema([TextInput::make('model')]),
                ]),
            ];
        }

        public function table(): array
        {
            return [];
        }
    };
    Hata::resources()->register($resource);

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'tab-desks'])->assertOk()->html();

    expect($html)->toContain('data-tabs-vertical')
        ->and($html)->toContain('data-flux-navlist')
        ->and($html)->toContain('data-test="form-tab-main"')
        ->and(substr_count($html, 'data-test="form-tab-main"'))->toBe(1)
        ->and(substr_count($html, 'data-test="field-name"'))->toBe(1);
});

it('draws a badge and a contained frame', function () {
    TabbedFormPage::$components = [
        Tabs::make()->tabs([
            Tab::make('X')->badge(fn () => 3)->schema([TextInput::make('b')]),
            Tab::make('Y')->schema([Section::make('S')->schema([TextInput::make('c')])]),
        ]),
    ];

    $html = tabbedPage()->html();

    expect(formTabItem($html, 'x'))->toMatch('/>\s*3\s*<\/span>/')
        ->and($html)->toMatch('/data-test="form-tabs-x"[^>]*data-tabs-contained/');

    TabbedFormPage::$components[0]->contained(false);
    $bare = tabbedPage()->html();

    expect($bare)->not->toContain('data-tabs-contained')
        ->and($bare)->toContain('data-test="form-section-s"');
});

it('gives tabs with an empty or repeated slug their place as id in the HTML', function () {
    TabbedFormPage::$components = [
        Tabs::make()->persistTabInQueryString()->tabs([
            Tab::make('Prices')->schema([TextInput::make('a')]),
            Tab::make('Prices')->schema([TextInput::make('b')]),
            Tab::make('—')->schema([TextInput::make('c')]),
        ]),
    ];

    $page = tabbedPage();

    foreach (['prices', '2', '3'] as $id) {
        $page->assertSeeHtml('data-test="form-tab-'.$id.'"');
    }

    expect(formTabsConfigs($page->html())[0]['ids'])->toBe(['prices', '2', '3']);
});

it('refuses two tabs with the same id', function () {
    Tabs::make('Main')->tabs([Tab::make('A')->id('same'), Tab::make('B')->id('same')]);
})->throws(InvalidArgumentException::class, 'The tabs [Main] hold two tabs with the id [same].');

it('gives a tab whose slug another tab holds as its id its place instead', function () {
    expect(Tabs::make()->tabs([Tab::make('Prices'), Tab::make('Other')->id('prices')])->ids())->toBe(['1', 'prices']);
});
