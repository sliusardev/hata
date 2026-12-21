<?php

use App\Models\User;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Hata;
use Hata\Livewire\Account\ProfilePage;
use Hata\Models\Entry;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Forms\PersonalExtension;
use Tests\Fixtures\Pages\ModalSectionsPage;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductResource;

/**
 * A page with a side column and a target for form cards, to draw a `modal` card where a page draws one.
 */
class ModalCardsPage extends Page
{
    public function key(): string
    {
        return 'modal-cards';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [TextInput::make('name'), TextInput::make('note')->aside()];
    }

    public function formCardTarget(): ?string
    {
        return 'pages.modal-cards';
    }

    public function save(): void
    {
        $this->form->getState();
    }
}

/**
 * The same form under a view of the page's own.
 */
class OwnViewModalPage extends ModalSectionsPage
{
    public function key(): string
    {
        return 'own-view-modal';
    }

    public function render(): View
    {
        return view()->file(dirname(__DIR__, 2).'/fixtures/views/pages/own-view-form.blade.php');
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * Registers, under `modal-machines`, a resource over the machines whose `Specs` section (the model, the power and
 * the specs' rows) opens in a dialog, with a `Hidden` section whose every field is hidden, also in a dialog.
 */
function registerModalMachines(): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'modal-machines';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                Section::make('Specs')->icon('cube')->collapsible()->inModal()->aside()->schema([
                    TextInput::make('model')->required(),
                    TextInput::make('power')->numeric(),
                    Repeater::make('specs')->relationship()->schema([
                        TextInput::make('name')->required(),
                        TextInput::make('value')->required(),
                        TextInput::make('unit'),
                    ])->orderColumn('position'),
                ]),
                Section::make('Hidden')->inModal()->schema([Toggle::make('featured')->hidden()]),
            ];
        }

        public function table(): array
        {
            return [];
        }
    };

    app(Resources::class)->register($resource);

    return $resource;
}

/**
 * @param  list<string>  $actions
 */
function actingAsModalEditor(array $actions = ['view', 'create', 'edit'], string $key = 'modal-machines'): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "{$key}.{$action}", $actions)])->create();
    test()->actingAs($user);

    return $user;
}

function modalMachine(string $name): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, 'model' => 'X-1'])->save();

    return $machine;
}

function modalMachineEdit(Machine $machine): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'modal-machines', 'record' => $machine->id]);
}

/**
 * The flyout of the given name, from its opening to the next flyout or the form's end.
 */
function modalFlyout(string $html, string $name): string
{
    $start = strpos($html, 'data-test="side-modal-'.$name.'"');

    if ($start === false) {
        return '';
    }

    $next = strpos($html, 'data-test="side-modal-', $start + 1);
    $end = $next !== false ? $next : (int) strpos($html, '</form>', $start);

    return substr($html, $start, $end - $start);
}

/**
 * The opening tag of the element whose `data-test` is given.
 */
function modalTag(string $html, string $test): string
{
    preg_match('/<[a-z-]+\b(?:(?!>).)*data-test="'.preg_quote($test, '/').'"(?:(?!>).)*>/s', $html, $match);

    return $match[0] ?? '';
}

function modalReopens(string $html, string $name, int $round = 1): bool
{
    return (bool) preg_match('/<span hidden wire:key="record-side-'.preg_quote($name, '/').'-errors-'.$round.'-[0-9a-f]{32}" x-init="\$flux\.modal\(\'record-side-'.preg_quote($name, '/').'\'\)\.show\(\)"><\/span>/', $html);
}

it('lays an inModal() section out apart from both columns, aside or not', function () {
    $name = TextInput::make('name');
    $note = TextInput::make('note')->aside();
    $specs = Section::make('Specs')->inModal()->aside()->schema([TextInput::make('model')]);
    $more = Section::make('More')->inModal()->schema([TextInput::make('power')]);
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /**
         * @var list<mixed>
         */
        public static array $fields = [];

        public function form(): array
        {
            return self::$fields;
        }

        public function table(): array
        {
            return [];
        }
    };
    $resource::$fields = [$name, $specs, $note, $more];

    $form = ResourceForm::for($resource);

    expect($form->layout())->toBe(['main' => [$name], 'side' => [$note], 'modal' => [$specs, $more]])
        ->and($form->groups('modal'))->toBe([
            ['container' => $specs, 'fields' => $specs->fields],
            ['container' => $more, 'fields' => $more->fields],
        ])
        ->and(array_map(fn ($field) => $field->name, $form->fields()))->toBe(['name', 'model', 'note', 'power'])
        ->and(Section::make('A')->isInModal())->toBeFalse()
        // inMenu() implies inModal()
        ->and(Section::make('A')->inMenu()->isInModal())->toBeTrue()
        ->and(Section::make('A')->inMenu()->inMenu)->toBeTrue()
        ->and(Section::make('A')->inMenu(false)->isInModal())->toBeTrue()
        ->and(Section::make('A')->inModal()->inMenu)->toBeNull()
        ->and(Section::make('A')->icon(' ')->icon)->toBeNull();
});

it('opens an inModal() section in a flyout from a header button, the side column gone', function () {
    registerModalMachines();
    actingAsModalEditor();

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'modal-machines'])->html();
    $flyout = modalFlyout($html, 'section-0');
    preg_match('/<form id="record-form".*?<\/form>/s', $html, $form);

    expect($html)->toContain('data-test="side-button-section-specs"')
        ->and(strpos($html, 'data-test="side-button-section-specs"'))->toBeLessThan(strpos($html, 'data-test="save-record"'))
        ->and(modalTag($html, 'side-button-section-specs'))->toContain('aria-haspopup="dialog"')
        // inside the form, so its Save saves the section's fields
        ->and($form[0] ?? '')->toContain('data-test="side-modal-section-0"')
        ->and($flyout)->toContain('data-test="form-section-specs"')
        ->toContain('wire:model="data.model"')
        // never folded there
        ->and(modalTag($flyout, 'form-section-specs'))->not->toContain('data-collapsible')
        // drawn only in the flyout, and nothing is left for a side column
        ->and(substr_count($html, 'wire:model="data.model"'))->toBe(1)
        ->and($html)->not->toContain('data-test="form-side"')
        // a section whose every field is hidden gets no button and no flyout
        ->not->toContain('side-button-section-hidden')
        ->not->toContain('data-test="side-modal-section-1"');
});

it('saves an inModal() section\'s fields with the form\'s Save', function () {
    registerModalMachines();
    actingAsModalEditor();
    $machine = modalMachine('Press');

    modalMachineEdit($machine)
        ->assertSet('data.model', 'X-1')
        ->set('data.model', 'X-2')
        ->set('data.power', '40')
        ->call('save')
        ->assertHasNoErrors();

    $machine->refresh();

    expect($machine->model)->toBe('X-2')
        ->and((int) $machine->power)->toBe(40);
});

it('opens the flyout again after a refused save with an error of its fields, a relationship Repeater\'s rows too', function () {
    registerModalMachines();
    actingAsModalEditor();
    $machine = modalMachine('Press');

    $page = modalMachineEdit($machine)->set('data.model', '')->call('save')->assertHasErrors('data.model');

    expect(modalReopens($page->html(), 'section-0'))->toBeTrue();

    $page = modalMachineEdit($machine)
        ->set('children.specs', [['id' => null, 'name' => '', 'value' => '', 'unit' => '']])
        ->call('save')
        ->assertHasErrors('children.specs.0.name')
        ->assertHasNoErrors('data.model');

    expect(modalReopens($page->html(), 'section-0'))->toBeTrue();

    // an error elsewhere opens nothing
    $page = modalMachineEdit($machine)->set('data.name', '')->call('save')->assertHasErrors('data.name');

    expect(modalReopens($page->html(), 'section-0'))->toBeFalse();
});

it('opens a collapsible section holding a relationship Repeater on its rows\' error', function () {
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'folded-machines';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                Section::make('Rows')->collapsible()->collapsed()->schema([
                    Repeater::make('specs')->relationship()->schema([TextInput::make('name')->required(), TextInput::make('value')])->orderColumn('position'),
                ]),
            ];
        }

        public function table(): array
        {
            return [];
        }
    };
    app(Resources::class)->register($resource);
    actingAsModalEditor(key: 'folded-machines');
    $machine = modalMachine('Press');

    $html = Livewire::test('hata::admin.resources.edit', ['resource' => 'folded-machines', 'record' => $machine->id])
        ->set('children.specs', [['id' => null, 'name' => '', 'value' => '']])
        ->call('save')
        ->assertHasErrors('children.specs.0.name')
        ->html();

    expect(modalTag($html, 'form-section-rows'))->toContain('data-collapsed="false"')->toContain('data-errored');
});

it('disables an inModal() section\'s fields on a read-only form and on a record in the trash', function () {
    registerModalMachines();
    actingAsModalEditor(['view']);
    $machine = modalMachine('Press');

    $flyout = modalFlyout(modalMachineEdit($machine)->html(), 'section-0');

    expect(modalTag($flyout, 'field-model'))->not->toBe('')
        ->and($flyout)->toMatch('/<input\b[^>]*wire:model="data\.model"[^>]*\sdisabled/');

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new class extends ProductResource
    {
        public function key(): string
        {
            return 'modal-products';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                TextInput::make('slug')->required(),
                Section::make('More')->inModal()->schema([TextInput::make('summary')]),
            ];
        }
    });
    Cache::put('resources.prune_trash.modal-products', true, now()->addHour());
    actingAsModalEditor(['view', 'edit', 'delete', 'restore'], 'modal-products');
    /** @var Product $product */
    $product = Product::query()->create(['name' => 'Drill', 'slug' => 'drill-'.Str::lower(Str::random(4)), 'search_index' => 'drill', 'locale' => 'en']);
    $product->delete();

    $flyout = modalFlyout(Livewire::test('hata::admin.resources.edit', ['resource' => 'modal-products', 'record' => $product->id])->html(), 'section-0');

    expect($flyout)->toMatch('/<input\b[^>]*wire:model="data\.summary"[^>]*\sdisabled/');
});

it('offers an inMenu() section only as an item of "⋮", and inMenu(false) only as a button', function () {
    app(Resources::class)->register(new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'menu-machines';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                Section::make('Specs')->inMenu()->schema([TextInput::make('model')]),
                Section::make('Power')->inMenu(false)->schema([TextInput::make('power')]),
            ];
        }

        public function table(): array
        {
            return [];
        }
    });
    actingAsModalEditor(key: 'menu-machines');

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'menu-machines'])->html();

    expect($html)->not->toContain('side-button-section-specs')
        ->toContain('data-test="side-button-section-power"')
        ->and(modalTag($html, 'side-button-section-power'))->not->toContain('max-sm:')
        ->and(modalTag($html, 'menu-side-section-specs'))->not->toBe('')->not->toContain('sm:hidden')
        ->toContain('$flux.modal(\'record-side-section-0\').show()')
        ->and($html)->not->toContain('menu-side-section-power')
        ->toContain('data-test="side-modal-section-0"')
        ->toContain('data-test="side-modal-section-1"');

    Livewire::test('hata::admin.resources.create', ['resource' => 'menu-machines'])
        ->set('data.name', 'Press')
        ->set('data.model', 'X-9')
        ->call('save')
        ->assertHasNoErrors();

    expect(Machine::query()->where('name', 'Press')->value('model'))->toBe('X-9');
});

it('refuses inModal() in a tab', function () {
    expect(fn () => Tab::make('Main')->schema([Section::make('Specs')->inModal()->schema([TextInput::make('model')])]))
        ->toThrow(InvalidArgumentException::class, 'The tab [Main] holds no inModal() section: [Specs]');
});

it('refuses inModal() in every form but a resource\'s and a page\'s', function (FormPlace $place) {
    expect(fn () => Form::make([Section::make('Specs')->inModal()->schema([TextInput::make('model')])], $place))
        ->toThrow(InvalidArgumentException::class, "The section [Specs] of a {$place->value} form uses inModal()");
})->with([
    'a theme\'s settings' => FormPlace::ThemeSettings,
    'a relation manager' => FormPlace::RelationManager,
    'a relation pivot' => FormPlace::RelationPivot,
    'an action' => FormPlace::Action,
    'dashboard filters' => FormPlace::DashboardFilters,
]);

it('opens a page\'s inModal() sections from the page header, also under a view of its own', function (string $page, string $save) {
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    Hata::pages()->add($page);

    $html = Livewire::test($page)->html();
    preg_match('/<form id="page-form".*?<\/form>/s', $html, $form);
    $flyout = modalFlyout($html, 'section-1');

    expect(strpos($html, 'data-test="side-button-section-bank"'))->toBeLessThan(strpos($html, $save))
        ->and(modalTag($html, 'side-button-section-bank'))->toContain('aria-haspopup="dialog"')
        // by the width: a button and, on a phone, an item of "⋮"
        ->and($html)->toContain('data-test="menu-side-section-bank"')
        // inMenu(): only an item; inMenu(false): only a button
        ->toContain('data-test="menu-side-section-notes"')
        ->not->toContain('data-test="side-button-section-notes"')
        ->toContain('data-test="side-button-section-contacts"')
        ->not->toContain('data-test="menu-side-section-contacts"')
        // every field hidden: neither a button nor a flyout
        ->not->toContain('section-hidden')
        ->not->toContain('data-test="side-modal-section-0"')
        // no side column left, each field drawn once, in its flyout, inside the form
        ->not->toContain('data-test="form-side"')
        ->and(substr_count($html, 'wire:model="data.iban"'))->toBe(1)
        ->and($flyout)->toContain('wire:model="data.iban"')
        ->and(modalTag($flyout, 'form-section-bank'))->not->toContain('data-collapsible')
        ->and($form[0] ?? '')->toContain('data-test="side-modal-section-1"')
        ->toContain('data-test="side-modal-section-2"')
        ->toContain('data-test="side-modal-section-3"');
})->with([
    'the default view' => [ModalSectionsPage::class, 'data-test="save-page"'],
    'its own view' => [OwnViewModalPage::class, 'form="page-form"'],
]);

it('saves a page\'s inModal() fields with its Save, and opens the flyout again on their error', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    Hata::pages()->add(ModalSectionsPage::class);

    $page = Livewire::test(ModalSectionsPage::class)->set('data.name', 'Hata')->call('save')->assertHasErrors('data.iban');

    expect(modalReopens($page->html(), 'section-1'))->toBeTrue()
        ->and(modalReopens($page->html(), 'section-2'))->toBeFalse();

    $page->set('data.iban', 'UA1')->set('data.note', 'Later')->call('save')->assertHasNoErrors();

    expect($page->get('saved'))->toMatchArray(['name' => 'Hata', 'iban' => 'UA1', 'note' => 'Later']);
});

it('opens the Profile page\'s flyout again on every refused save with the same error', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $class = new class extends ProfilePage
    {
        public function form(): array
        {
            return [Section::make('More')->inModal()->schema([TextInput::make('name')->required()])];
        }
    };

    $page = Livewire::test($class::class)->set('data.name', '')->call('save')->assertHasErrors('data.name');
    expect(modalReopens($page->html(), 'section-0', 1))->toBeTrue();

    $page->call('save')->assertHasErrors('data.name');
    expect(modalReopens($page->html(), 'section-0', 2))->toBeTrue();
});

it('draws a modal form card as a side card on a page\'s form, the profile page and registration', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    view()->addNamespace('form-fixtures', dirname(__DIR__, 3).'/workbench/resources/views/forms');
    Hata::pages()->add(ModalCardsPage::class);
    Hata::formCards('pages.modal-cards')->add(FormCard::info('stock', 'form-fixtures::info', area: 'modal', heading: 'Stock'));

    $html = Livewire::test(ModalCardsPage::class)->html();

    expect(strpos($html, 'data-test="form-card-stock"'))->toBeGreaterThan(strpos($html, 'data-test="form-side"'))
        ->and($html)->not->toContain('side-button-card-')
        ->not->toContain('side-modal-');

    PersonalExtension::register();
    Hata::formCards('profile')->add(new FormCard(key: 'personal', extension: PersonalExtension::class, area: 'modal', heading: 'Personal'));

    expect(Livewire::test(ProfilePage::class)->html())->toContain('data-test="form-card-personal"')
        ->toContain('wire:model="extensions.personal.birthday"')
        ->not->toContain('side-modal-');

    auth()->logout();
    config(['hata.panel.registration_enabled' => true]);
    Hata::formCards('register')->add(new FormCard(key: 'personal', extension: PersonalExtension::class, area: 'modal', heading: 'Personal'));

    $this->get(route('register'))->assertOk()
        ->assertSee('data-test="form-card-personal"', false)
        ->assertSee('name="extensions[personal][birthday]"', false);
});

it('names each flyout by its place among the inModal() sections, so one that comes and goes moves no other', function () {
    app(Resources::class)->register(new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'shifting-machines';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                Section::make('Kept')->inModal()->schema([Toggle::make('featured')->hidden(fn (string $operation): bool => $operation === 'create')]),
                Section::make('Power')->inModal()->schema([TextInput::make('power')]),
            ];
        }

        public function table(): array
        {
            return [];
        }
    });
    actingAsModalEditor(key: 'shifting-machines');
    $machine = modalMachine('Press');

    $create = Livewire::test('hata::admin.resources.create', ['resource' => 'shifting-machines'])->html();
    $edit = Livewire::test('hata::admin.resources.edit', ['resource' => 'shifting-machines', 'record' => $machine->id])->html();

    expect($create)->not->toContain('data-test="side-modal-section-0"')
        ->and(modalFlyout($create, 'section-1'))->toContain('wire:model="data.power"')
        ->and($create)->toContain('wire:key="record-side-section-1"')
        ->and(modalFlyout($edit, 'section-0'))->toContain('data.featured')
        ->and(modalFlyout($edit, 'section-1'))->toContain('wire:model="data.power"');
});

it('marks a side flyout data-record-side for Ctrl/Cmd+S, and no other dialog of the form', function () {
    registerModalMachines();
    actingAsModalEditor();

    $html = modalMachineEdit(modalMachine('Press'))->html();

    // the flyout's <ui-modal> only (the form's leave dialog and any other stay unmarked, so they block the shortcut)
    expect(modalTag($html, 'side-modal-section-0'))->toContain('data-record-side')
        ->and(preg_match_all('/\sdata-record-side\b/', $html))->toBe(1);
});

it('opens an inModal() section of a content type\'s fields in a flyout', function () {
    app(ContentTypes::class)->register(new class extends BannersBlockType
    {
        public function key(): string
        {
            return 'modal-banners';
        }

        public function fields(): array
        {
            return [Section::make('More')->inModal()->schema([TextInput::make('caption')])];
        }
    });
    test()->actingAs(User::factory()->withRole('super-admin')->create());
    $banner = Entry::factory()->create(['type' => 'modal-banners', 'title' => 'Sale', 'fields' => ['caption' => 'Up to 50%']]);

    $html = Livewire::test('hata::admin.resources.edit', ['resource' => 'modal-banners', 'record' => $banner->id])->html();
    $flyout = modalFlyout($html, 'section-0');

    expect($html)->toContain('data-test="side-button-section-more"')
        ->and($flyout)->toContain('caption')
        ->and(substr_count($html, 'data.caption'))->toBeLessThanOrEqual(substr_count($flyout, 'data.caption'));
});
