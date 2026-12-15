<?php

use Hata\Content\ContentType;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Concerns\InteractsWithForm;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Livewire\Component;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;

/**
 * `[a, Tabs[x[b, Section s[c]], y[Tabs[z[d]]]]]`.
 *
 * @return list<Field|Section|Tabs>
 */
function tabsTree(): array
{
    return [
        TextInput::make('a'),
        Tabs::make('Main')->tabs([
            Tab::make('X')->schema([TextInput::make('b'), Section::make('S')->schema([TextInput::make('c')])]),
            Tab::make('Y')->schema([
                Tabs::make()->tabs([Tab::make('Z')->schema([TextInput::make('d')])]),
            ]),
        ]),
    ];
}

/**
 * A form that keeps only the fields `$keep` accepts, as a resource or a module narrows one.
 *
 * @param  array<mixed>  $components
 * @param  Closure(Field): bool  $keep
 */
function narrowedTabsForm(array $components, Closure $keep): Form
{
    return new class($components, $keep) extends Form
    {
        /**
         * @param  array<mixed>  $components
         * @param  Closure(Field): bool  $keep
         */
        public function __construct(array $components, private Closure $keep)
        {
            parent::__construct($components, FormPlace::Page);
        }

        protected function bind(): void
        {
            if ($this->fields === null) {
                $this->arrange($this->keep);
            }
        }
    };
}

/**
 * A content type (`tab-notes`) whose fields are `$fields`.
 *
 * @param  list<mixed>  $fields
 */
function tabsContentType(array $fields): ContentType
{
    $type = new class extends ContentType
    {
        /** @var list<mixed> */
        public array $declared = [];

        public function key(): string
        {
            return 'tab-notes';
        }

        public function modelLabel(): string
        {
            return 'Note';
        }

        public function navigationIcon(): string
        {
            return 'document';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'tab-notes';
        }

        public function fields(): array
        {
            /** @var list<Field> */
            return $this->declared;
        }
    };
    $type->declared = $fields;

    return $type;
}

/**
 * A resource of machines (`tab-machines`) whose form is `$form`.
 *
 * @param  list<mixed>  $form
 */
function tabsResource(array $form): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $declared = [];

        public function key(): string
        {
            return 'tab-machines';
        }

        public function form(): array
        {
            /** @var list<Field|Section|Tabs> */
            return $this->declared;
        }

        public function table(): array
        {
            return [];
        }
    };
    $resource->declared = $form;

    return $resource;
}

it('lists the fields of every tab, nested ones too, in order', function () {
    $form = Form::make(tabsTree());

    expect(array_map(fn (Field $field) => $field->name, $form->fields()))->toBe(['a', 'b', 'c', 'd'])
        ->and(array_map(fn (Field $field) => $field->name, $form->declaredFields()))->toBe(['a', 'b', 'c', 'd'])
        ->and(array_keys($form->rules()))->toBe(['data.a', 'data.b', 'data.c', 'data.d'])
        ->and($form->stateFor(null))->toBe(['a' => '', 'b' => '', 'c' => '', 'd' => '']);
});

it('puts tabs in the main column as a group of their own', function () {
    $tree = tabsTree();
    $form = Form::make([...$tree, TextInput::make('e')]);
    $groups = $form->groups('main');

    expect($form->layout()['main'])->toBe([...$tree, $form->field('e')])
        ->and($form->layout()['side'])->toBe([])
        ->and($groups)->toHaveCount(3)
        ->and($groups[0])->toBe(['container' => null, 'fields' => [$tree[0]]])
        ->and($groups[1]['container'])->toBe($tree[1])
        ->and(array_map(fn (Field $field) => $field->name, $groups[1]['fields']))->toBe(['b', 'c', 'd'])
        ->and($groups[2])->toBe(['container' => null, 'fields' => [$form->field('e')]]);
});

it('drops a field the form does not keep, then an empty tab, then empty tabs', function () {
    $form = narrowedTabsForm(tabsTree(), fn (Field $field): bool => $field->name !== 'd');
    $tabs = $form->layout()['main'][1];

    expect(array_map(fn (Field $field) => $field->name, $form->fields()))->toBe(['a', 'b', 'c'])
        ->and($tabs)->toBeInstanceOf(Tabs::class)
        ->and(array_map(fn (Tab $tab) => $tab->labelText(), $tabs->tabs))->toBe(['X'])
        ->and($tabs->ids())->toBe(['x'])
        ->and($form->tabPaths())->toBe(['b' => ['x'], 'c' => ['x']]);

    $only = narrowedTabsForm(tabsTree(), fn (Field $field): bool => $field->name === 'a');

    expect($only->layout()['main'])->toHaveCount(1)
        ->and($only->tabPaths())->toBe([]);

    // The declared tree stays whole.
    expect(tabsTree()[1]->tabs)->toHaveCount(2);
});

it('drops a section of a tab that keeps none of its fields', function () {
    $form = narrowedTabsForm(tabsTree(), fn (Field $field): bool => $field->name !== 'c');
    $tab = $form->layout()['main'][1]->tabs[0];

    expect(array_map(fn ($item) => $item->name, $tab->components))->toBe(['b']);
});

it('keeps a tab\'s id when an earlier tab is dropped', function () {
    $form = narrowedTabsForm([
        Tabs::make()->tabs([
            Tab::make('Prices')->schema([TextInput::make('a')]),
            Tab::make('Prices')->schema([TextInput::make('b')]),
        ]),
    ], fn (Field $field): bool => $field->name === 'b');

    expect($form->layout()['main'][0]->ids())->toBe(['2'])
        ->and($form->tabPaths())->toBe(['b' => ['2']]);
});

it('refuses a non-Tab in tabs()', function () {
    Tabs::make('Main')->tabs([TextInput::make('a')]);
})->throws(InvalidArgumentException::class, 'The tabs [Main] hold Tab components only.');

it('refuses an unknown item in a tab\'s schema()', function () {
    Tab::make('Prices')->schema(['x']);
})->throws(InvalidArgumentException::class, 'The tab [Prices] holds fields, sections and tabs only, not [string].');

it('refuses a Tab straight in a tab\'s schema()', function () {
    Tab::make('Prices')->schema([Tab::make('Inner')]);
})->throws(InvalidArgumentException::class, 'The tab [Prices] holds fields, sections and tabs only, not ['.Tab::class.'].');

it('refuses an aside() component in a tab', function () {
    Tab::make('Prices')->schema([TextInput::make('a')->aside()]);
})->throws(InvalidArgumentException::class, 'The tab [Prices] holds no aside() component: [a] is drawn in the tab. Remove aside().');

it('refuses aside on tabs', function () {
    Tabs::make('Main')->aside();
})->throws(InvalidArgumentException::class, 'The tabs [Main] cannot be aside(): the side column is too narrow for tabs. Remove aside().');

it('refuses tabs in a section', function () {
    Section::make('S')->schema([Tabs::make()]);
})->throws(InvalidArgumentException::class, 'The section [S] holds fields only.');

it('refuses a Tab at the top of a form', function () {
    Form::make([Tab::make('X')]);
})->throws(InvalidArgumentException::class, 'A page form holds fields, sections and tabs only, not ['.Tab::class.'].');

it('takes tabs in a content type, and refuses a Tab at its top', function () {
    $type = tabsContentType([
        TextInput::make('a'),
        Tabs::make()->tabs([Tab::make('X')->schema([TextInput::make('b')])]),
    ]);

    expect(app(ContentTypes::class)->register($type)->get('tab-notes')->valueFields())->toHaveCount(2)
        ->and(fn () => (new ContentTypes(new PermissionRegistry))->register(tabsContentType([Tab::make('X')])))
        ->toThrow(InvalidArgumentException::class, 'The content type [tab-notes] holds fields, sections and tabs only, not ['.Tab::class.'].');
});

it('refuses a field of a tab that does not apply to the place', function () {
    expect(fn () => Form::make([Tabs::make()->tabs([Tab::make('X')->schema([TextInput::make('a')->unique()])])], FormPlace::Page, 'the page [company]'))
        ->toThrow(InvalidArgumentException::class, 'The field [a] of the page [company] uses unique()');
});

it('registers a resource whose form holds tabs', function () {
    $resource = tabsResource([
        Tabs::make()->tabs([
            Tab::make('Main')->schema([TextInput::make('name')]),
            Tab::make('Dates')->schema([Section::make('When')->schema([TextInput::make('serial')])]),
        ]),
    ]);

    app(Resources::class)->register($resource);

    expect(array_map(fn (Field $field) => $field->name, ResourceForm::for($resource)->declared()))->toBe(['name', 'serial'])
        ->and(ResourceForm::for($resource)->tabPaths())->toBe(['name' => ['main'], 'serial' => ['dates']]);
});

it('gives each tab a stable id', function () {
    $tabs = Tabs::make()->tabs([
        Tab::make('Prices'),
        Tab::make('Prices'),
        Tab::make('—'),
        Tab::make('SEO')->id('seo-meta'),
    ]);

    expect($tabs->ids())->toBe(['prices', '2', '3', 'seo-meta']);
});

it('refuses an id that is not a slug', function () {
    Tab::make('SEO')->id('Seo Meta');
})->throws(InvalidArgumentException::class, 'The id [Seo Meta] of the tab [SEO] is not a slug (lower-case letters, digits and single dashes).');

it('maps each field to its tab path', function () {
    $paths = Form::make(tabsTree())->tabPaths();

    expect($paths)->toBe(['b' => ['x'], 'c' => ['x'], 'd' => ['y', 'z']])
        ->and($paths)->not->toHaveKey('a');
});

it('holds the Filament options with their defaults', function () {
    $tabs = Tabs::make();

    expect($tabs->labelKey)->toBeNull()
        ->and($tabs->labelText())->toBeNull()
        ->and($tabs->isVertical)->toBeFalse()
        ->and($tabs->activeTab)->toBe(1)
        ->and($tabs->queryKey)->toBeNull()
        ->and($tabs->isContained)->toBeTrue();

    $tabs->vertical()->activeTab(2)->persistTabInQueryString()->contained(false);

    expect($tabs->isVertical)->toBeTrue()
        ->and($tabs->activeTab)->toBe(2)
        ->and($tabs->queryKey)->toBe('tab')
        ->and($tabs->isContained)->toBeFalse()
        ->and(Tabs::make()->persistTabInQueryString('section')->queryKey)->toBe('section');

    $tab = Tab::make('Prices')->icon('banknotes')->badge(fn () => 3)->badgeColor('red');

    expect($tab->icon)->toBe('banknotes')
        ->and($tab->getBadge())->toBe(3)
        ->and($tab->badgeColor)->toBe('red')
        ->and(Tab::make('X')->badge('new')->getBadge())->toBe('new')
        ->and(Tab::make('X')->getBadge())->toBeNull()
        ->and(Tab::make('X')->badgeColor)->toBe('zinc');
});

it('refuses an active tab below one, a badge color Flux lacks and a query key that is not one word', function () {
    expect(fn () => Tabs::make('Main')->activeTab(0))
        ->toThrow(InvalidArgumentException::class, 'The active tab of the tabs [Main] is counted from 1, not [0].')
        ->and(fn () => Tab::make('X')->badgeColor('brown'))
        ->toThrow(InvalidArgumentException::class, 'The badge color [brown] of the tab [X] is not one of Flux\'s badge colors')
        ->and(fn () => Tabs::make('Main')->persistTabInQueryString('a b'))
        ->toThrow(InvalidArgumentException::class, 'The query string key [a b] of the tabs [Main] is not a key (letters, digits, - and _).');
});

it('refuses two tabs of one form, nested ones too, that keep the open tab under one query string key', function () {
    $nested = fn (Tabs $inner): array => [Tabs::make('Outer')->persistTabInQueryString()->tabs([Tab::make('X')->schema([$inner])])];

    expect(fn () => Form::make($nested(Tabs::make('Inner')->persistTabInQueryString()->tabs([Tab::make('Y')->schema([TextInput::make('a')])]))))
        ->toThrow(InvalidArgumentException::class, "A page form holds two tabs that keep the open tab under the query string key [tab] (the tabs [Outer] and [Inner]). Give one of them another key: persistTabInQueryString('…').")
        ->and(fn () => Form::make([
            Tabs::make('One')->persistTabInQueryString('section')->tabs([Tab::make('A')->schema([TextInput::make('a')])]),
            Tabs::make('Two')->persistTabInQueryString('section')->tabs([Tab::make('B')->schema([TextInput::make('b')])]),
        ], FormPlace::ThemeSettings))
        ->toThrow(InvalidArgumentException::class, 'A theme settings form holds two tabs that keep the open tab under the query string key [section] (the tabs [One] and [Two]).')
        ->and(Form::make($nested(Tabs::make('Inner')->persistTabInQueryString('inner')->tabs([Tab::make('Y')->schema([TextInput::make('a')])])))->declaredFields())->toHaveCount(1)
        ->and(Form::make($nested(Tabs::make('Inner')->tabs([Tab::make('Y')->schema([TextInput::make('a')])])))->declaredFields())->toHaveCount(1);
});

it('keeps a form without tabs exactly as before', function () {
    $form = Form::make([TextInput::make('a'), Section::make('S')->schema([TextInput::make('b')])]);

    expect($form->tabPaths())->toBe([])
        ->and($form->groups('main')[1])->toBe(['container' => $form->layout()['main'][1], 'fields' => [$form->field('b')]]);
});

it('draws a form holding tabs with every field in order until the tab bar is drawn', function () {
    Livewire::test(new class extends Component
    {
        use InteractsWithForm;

        public function mount(): void
        {
            $this->form->fill();
        }

        protected function makeForm(): Form
        {
            return Form::make(tabsTree());
        }

        protected function formContext(): FormContext
        {
            return new FormContext('pages.test', null, null, false);
        }

        public function save(): void {}

        public function render(): string
        {
            return '<div>{{ $this->form }}</div>';
        }
    })->assertSet('data', ['a' => '', 'b' => '', 'c' => '', 'd' => ''])
        ->assertSeeHtmlInOrder(['data-test="field-a"', 'data-test="field-b"', 'data-test="field-c"', 'data-test="field-d"']);
});
