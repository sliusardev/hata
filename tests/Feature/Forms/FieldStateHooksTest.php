<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Forms\Get;
use Hata\Forms\Set;
use Hata\Hata;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    StateHooksPage::$fields = [];
});

class StateHooksPage extends Page
{
    /** @var list<mixed> */
    public static array $fields = [];

    /** @var array<string, mixed>|null */
    public ?array $stored = null;

    public function key(): string
    {
        return 'state-hooks';
    }

    public function form(): array
    {
        return self::$fields;
    }

    public function save(): void
    {
        $this->stored = $this->form->getState();
        $this->form->fill($this->stored);
    }
}

/**
 * Registers `StateHooksPage` with the given fields and signs in a user who may open it.
 *
 * @param  list<mixed>  $fields
 */
function stateHooksPage(array $fields): void
{
    StateHooksPage::$fields = $fields;
    Hata::pages()->add(StateHooksPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'state-hooks.view'])->create());
}

/**
 * Registers a resource of machines (`hook-machines`) whose form holds the given fields, and signs in a user who may
 * create, view and edit it.
 *
 * @param  list<mixed>  $form
 */
function hookMachines(array $form): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $declared = [];

        public function key(): string
        {
            return 'hook-machines';
        }

        public function form(): array
        {
            return $this->declared;
        }

        public function table(): array
        {
            return [];
        }
    };
    $resource->declared = $form;
    app(Resources::class)->register($resource);

    test()->actingAs(User::factory()->withPermissions(['admin.access', 'hook-machines.create', 'hook-machines.view', 'hook-machines.edit'])->create());

    return $resource;
}

it('runs afterStateHydrated on a page form\'s first fill and on the refill after a save', function () {
    stateHooksPage([
        TextInput::make('name')->default('acme'),
        TextInput::make('code')->afterStateHydrated(fn (?string $state, Get $get, Set $set) => $set('code', strtoupper((string) $get('name')).($state === null || $state === '' ? '' : '/'.$state))),
    ]);

    Livewire::test(StateHooksPage::class)
        ->assertSet('data.code', 'ACME')
        ->set('data.name', 'beta')
        ->set('data.code', 'x')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored', ['name' => 'beta', 'code' => 'x'])
        ->assertSet('data.code', 'BETA/x');
});

it('runs afterStateHydrated on a resource\'s form, with the record and the operation, on mount and after a save', function () {
    $seen = [];
    hookMachines([
        TextInput::make('name')->required(),
        TextInput::make('model')->afterStateHydrated(function (?string $state, Set $set, Get $get, ?Model $record, string $operation, ?FormContext $context) use (&$seen): void {
            $seen[] = [$operation, $record?->getKey(), $context?->creating];
            $set('model', ($state ?? '').'!'.$get('name'));
        }),
    ]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'hook-machines'])->assertSet('data.model', '!');

    $machine = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'm']);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'hook-machines', 'record' => $machine->id])
        ->assertSet('data.model', 'm!Press')
        ->set('data.name', 'Lathe')
        ->set('data.model', 'n')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.model', 'n!Lathe');

    expect($seen)->toBe([['create', null, true], ['edit', $machine->id, false], ['edit', $machine->id, false]]);
});

it('changes what a page form gives and what a resource stores with beforeStateDehydrated', function () {
    stateHooksPage([
        TextInput::make('name'),
        TextInput::make('code')->beforeStateDehydrated(fn (Get $get, Set $set) => $set('code', strtoupper((string) $get('name')))),
    ]);

    Livewire::test(StateHooksPage::class)
        ->set('data.name', 'acme')
        ->set('data.code', 'typed')
        ->call('save')
        ->assertSet('stored', ['name' => 'acme', 'code' => 'ACME']);

    $operations = [];
    $resource = hookMachines([
        TextInput::make('name')->required(),
        TextInput::make('model')->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : $state.'#')
            ->beforeStateDehydrated(function (?string $state, Set $set, string $operation) use (&$operations): void {
                $operations[] = $operation;
                $set('model', 'm-'.$state);
            }),
    ]);

    $machine = app(SaveRecord::class)->handle(auth()->user(), $resource, null, ['name' => 'Press', 'model' => 'one']);

    expect($machine->refresh()->model)->toBe('m-one#');

    app(SaveRecord::class)->handle(auth()->user(), $resource, $machine, ['name' => 'Press', 'model' => 'two']);

    expect($machine->refresh()->model)->toBe('m-two#')
        ->and($operations)->toBe(['create', 'edit']);
});

it('skips the hooks of a hidden field and the dehydration hook of a disabled one', function () {
    $calls = [];
    stateHooksPage([
        TextInput::make('name'),
        TextInput::make('secret')->hidden()
            ->afterStateHydrated(function () use (&$calls): void {
                $calls[] = 'hidden hydrated';
            })
            ->beforeStateDehydrated(function () use (&$calls): void {
                $calls[] = 'hidden dehydrated';
            }),
        TextInput::make('locked')->disabled()
            ->afterStateHydrated(function () use (&$calls): void {
                $calls[] = 'disabled hydrated';
            })
            ->beforeStateDehydrated(function () use (&$calls): void {
                $calls[] = 'disabled dehydrated';
            }),
    ]);

    Livewire::test(StateHooksPage::class)
        ->set('data.name', 'acme')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored', ['name' => 'acme']);

    // a disabled field is in the state, so it is hydrated (mount and the refill), but never dehydrated
    expect($calls)->toBe(['disabled hydrated', 'disabled hydrated']);
});

it('gives Get and Set by their type whatever the parameters\' names, and reads a dotted path', function () {
    $form = Form::make([
        TextInput::make('title')->translatable(),
        TextInput::make('copy')->afterStateHydrated(fn (Get $read, Set $write) => $write('copy', $read('title.'.array_key_first((array) $read('title'))))),
    ]);
    $state = $form->stateFor(['title' => [app(ContentLocales::class)->defaultCode() => 'Hello']]);

    expect($state['copy'])->toBe('Hello');

    $flat = ['seo.title' => 'a', 'nested' => ['b' => 'c']];
    $get = new Get($flat);
    $set = new Set($flat);
    $set('seo.title', 'x');
    $set('nested.d', 'e');

    expect($get('seo.title'))->toBe('x')
        ->and($get('nested.b'))->toBe('c')
        ->and($get('nested.d'))->toBe('e')
        ->and($get('missing.key'))->toBeNull()
        ->and($flat)->toBe(['seo.title' => 'x', 'nested' => ['b' => 'c', 'd' => 'e']]);
});

it('refuses the state hooks in a theme setting and a repeater\'s row, and a content type takes them', function () {
    $hydrated = TextInput::make('a')->afterStateHydrated(fn () => null);
    $both = TextInput::make('a')->live()->afterStateUpdated(fn () => null);

    expect($hydrated->problemIn(FormPlace::Resource))->toBeNull()
        ->and($hydrated->problemIn(FormPlace::Page))->toBeNull()
        ->and($hydrated->problemIn(FormPlace::ContentType))->toBeNull()
        ->and($hydrated->problemIn(FormPlace::ThemeSettings))->toBe("uses afterStateHydrated(): only a resource's, a content type's or a page's field may (a theme setting's form runs no field code). Remove afterStateHydrated().")
        ->and(TextInput::make('a')->beforeStateDehydrated(fn () => null)->problemIn(FormPlace::ThemeSettings))->toContain('uses beforeStateDehydrated()')
        ->and($both->problemIn(FormPlace::ContentType))->toBeNull()
        ->and($both->problemIn(FormPlace::ThemeSettings))->toBe("uses live() and afterStateUpdated(): only a resource's, a content type's or a page's field may (a theme setting's form runs no field code). Remove them.")
        ->and($both->problemInRow())->toBe("uses live() and afterStateUpdated() (a row's fields run no field code). Remove them")
        ->and(fn () => Repeater::make('rows')->schema([TextInput::make('a')->live()]))->toThrow(InvalidArgumentException::class, 'uses live()')
        ->and(fn () => Repeater::make('rows')->schema([TextInput::make('a')->beforeStateDehydrated(fn () => null)]))->toThrow(InvalidArgumentException::class, 'uses beforeStateDehydrated()');
});

it('runs afterStateHydrated only on the page\'s own fill of a new translation, not on the state it is copied from', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    $resource = new class extends ProductResource
    {
        /** @var list<array{string, mixed}> */
        public static array $seen = [];

        public function key(): string
        {
            return 'hook-products';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                TextInput::make('slug')->required()->unique(),
                Textarea::make('summary')->afterStateHydrated(function (string $operation, ?Model $record): void {
                    self::$seen[] = [$operation, $record?->getKey()];
                }),
            ];
        }
    };
    app(Resources::class)->register($resource);
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'hook-products.create', 'hook-products.view', 'hook-products.edit'])->create());
    $drill = Product::query()->create(['name' => 'Drill', 'slug' => 'drill', 'summary' => 'Fast', 'search_index' => 'drill', 'locale' => 'en']);

    Livewire::withQueryParams(['from' => (string) $drill->id, 'locale' => 'uk', 'copy' => '1'])
        ->test('hata::admin.resources.create', ['resource' => 'hook-products'])
        ->assertSet('data.summary', 'Fast');

    expect($resource::$seen)->toBe([['create', null]]);
});
