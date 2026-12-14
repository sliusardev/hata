<?php

use App\Models\User;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Get;
use Hata\Forms\Set;
use Hata\Hata;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    seedRolesAndPermissions();
    LiveFieldPage::$fields = [];
    LiveFieldPage::$calls = [];
});

class LiveFieldPage extends Page
{
    /** @var list<mixed> */
    public static array $fields = [];

    /** @var list<array<string, mixed>> */
    public static array $calls = [];

    public function key(): string
    {
        return 'live-fields';
    }

    public function form(): array
    {
        return self::$fields;
    }

    public function save(): void
    {
        $this->form->getState();
    }
}

/**
 * Registers `LiveFieldPage` with the given fields and signs in a user who may open it.
 *
 * @param  list<mixed>  $fields
 */
function liveFieldPage(array $fields): void
{
    LiveFieldPage::$fields = $fields;
    Hata::pages()->add(LiveFieldPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'live-fields.view'])->create());
}

/**
 * An `afterStateUpdated()` closure that notes what it was given in `LiveFieldPage::$calls`.
 */
function noteUpdate(string $field): Closure
{
    return function (mixed $state, mixed $old) use ($field): void {
        LiveFieldPage::$calls[] = ['field' => $field, 'state' => $state, 'old' => $old];
    };
}

/**
 * Registers a resource of machines (`live-machines`) whose form holds the given fields.
 *
 * @param  list<mixed>  $form
 */
function liveMachines(array $form): void
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $declared = [];

        public function key(): string
        {
            return 'live-machines';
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
}

it('runs afterStateUpdated with the new and the old state when Livewire updates a live field', function () {
    liveFieldPage([
        TextInput::make('name')->default('a')->live()->afterStateUpdated(noteUpdate('name')),
        TextInput::make('other'),
    ]);

    Livewire::test(LiveFieldPage::class)
        ->set('data.name', 'b')
        ->set('data.other', 'x')
        ->set('data.name', 'c');

    expect(LiveFieldPage::$calls)->toBe([
        ['field' => 'name', 'state' => 'b', 'old' => 'a'],
        ['field' => 'name', 'state' => 'c', 'old' => 'b'],
    ]);
});

it('runs the hook of a deferred field too, with the request that carries its change', function () {
    liveFieldPage([TextInput::make('name')->afterStateUpdated(noteUpdate('name'))]);

    Livewire::test(LiveFieldPage::class)->set('data.name', 'typed');

    expect(LiveFieldPage::$calls)->toBe([['field' => 'name', 'state' => 'typed', 'old' => '']]);
});

it('sets another field with $set, by name or by type, without running that field\'s hook', function () {
    liveFieldPage([
        TextInput::make('title')->live(onBlur: true)->afterStateUpdated(fn (?string $state, Set $write, Get $read) => $write('slug', Str::slug(($state ?? '').' '.$read('suffix')))),
        TextInput::make('suffix')->default('v1'),
        TextInput::make('slug')->afterStateUpdated(noteUpdate('slug')),
    ]);

    Livewire::test(LiveFieldPage::class)
        ->set('data.title', 'Hello World')
        ->assertSet('data.slug', 'hello-world-v1');

    expect(LiveFieldPage::$calls)->toBe([]);
});

it('gives a translatable field\'s whole map as its state for an update of one language', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
    ]);
    liveFieldPage([TextInput::make('slogan')->translatable()->live()->afterStateUpdated(noteUpdate('slogan'))]);

    Livewire::test(LiveFieldPage::class)
        ->set('data.slogan.uk', 'Так')
        ->set('data.slogan.en', 'Yes');

    expect(LiveFieldPage::$calls)->toBe([
        ['field' => 'slogan', 'state' => ['uk' => 'Так', 'en' => ''], 'old' => ['uk' => '', 'en' => '']],
        ['field' => 'slogan', 'state' => ['uk' => 'Так', 'en' => 'Yes'], 'old' => ['uk' => 'Так', 'en' => '']],
    ]);
});

it('runs no hook for a hidden or a disabled field, nor for a path no field declares', function () {
    liveFieldPage([
        TextInput::make('name'),
        TextInput::make('secret')->hidden()->live()->afterStateUpdated(noteUpdate('secret')),
        TextInput::make('locked')->disabled()->live()->afterStateUpdated(noteUpdate('locked')),
    ]);

    Livewire::test(LiveFieldPage::class)
        ->set('data.secret', 'x')
        ->set('data.locked', 'y')
        ->set('data.unknown', 'z')
        ->assertOk();

    expect(LiveFieldPage::$calls)->toBe([]);
});

it('runs on a resource\'s form with the record and the operation, and not in a read-only form', function () {
    $seen = [];
    liveMachines([
        TextInput::make('name')->required()->live()->afterStateUpdated(function (?string $state, ?Model $record, string $operation, Set $set) use (&$seen): void {
            $seen[] = [$state, $record?->getKey(), $operation];
            $set('model', 'm-'.$state);
        }),
        TextInput::make('model'),
    ]);
    $machine = Machine::query()->forceCreate(['name' => 'Press']);

    test()->actingAs(User::factory()->withPermissions(['admin.access', 'live-machines.create', 'live-machines.view', 'live-machines.edit'])->create());

    Livewire::test('hata::admin.resources.create', ['resource' => 'live-machines'])
        ->set('data.name', 'Lathe')
        ->assertSet('data.model', 'm-Lathe');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'live-machines', 'record' => $machine->id])
        ->set('data.name', 'Drill')
        ->assertSet('data.model', 'm-Drill');

    test()->actingAs(User::factory()->withPermissions(['admin.access', 'live-machines.view'])->create());

    Livewire::test('hata::admin.resources.edit', ['resource' => 'live-machines', 'record' => $machine->id])
        ->set('data.name', 'Viewer');

    expect($seen)->toBe([['Lathe', null, 'create'], ['Drill', $machine->id, 'edit']]);
});

it('draws the live watcher on a live field\'s wrapper only, with its debounce or on blur', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
    ]);
    liveFieldPage([
        TextInput::make('plain'),
        TextInput::make('quick')->live(),
        TextInput::make('slow')->live(debounce: '1s'),
        TextInput::make('blurred')->live(onBlur: true),
        TextInput::make('both')->live(debounce: 500)->afterStateUpdatedJs('console.log($state)'),
        TextInput::make('slogan')->translatable()->live(),
    ]);

    $html = Livewire::test(LiveFieldPage::class)->html();
    $wrapper = function (string $name) use ($html): string {
        preg_match('~<div[^>]*data-test="field-'.$name.'"[^>]*>~', $html, $match);

        return html_entity_decode($match[0] ?? '');
    };

    expect($wrapper('plain'))->not->toContain('x-init')
        ->and($wrapper('quick'))->toContain("\$wire.\$watch('data.quick'")->toContain('$wire.$commit(); }, 150)')->toContain('$wire.__instance.canonical')
        ->and($wrapper('slow'))->toContain('}, 1000)')
        ->and($wrapper('blurred'))->toContain("\$el.addEventListener('focusout'")->not->toContain('setTimeout')
        ->and($wrapper('both'))->toContain('console.log($state)')->toContain('}, 500)')
        ->and($wrapper('slogan'))->toContain("\$wire.\$watch('data.slogan'")
        ->and(fn () => TextInput::make('x')->live(debounce: 'soon'))->toThrow(InvalidArgumentException::class, 'live() debounce');
});

it('runs the hook of each field that changed when Livewire sends the whole state as one update', function () {
    liveFieldPage([
        TextInput::make('name')->default('a')->afterStateUpdated(noteUpdate('name')),
        TextInput::make('other')->default('o'),
        TextInput::make('kept')->default('k')->live()->afterStateUpdated(noteUpdate('kept')),
    ]);

    Livewire::test(LiveFieldPage::class)
        ->set('data', ['name' => 'b', 'other' => 'p', 'kept' => 'k'])
        ->set('data', ['name' => 'b', 'other' => 'q', 'kept' => 'k']);

    expect(LiveFieldPage::$calls)->toBe([['field' => 'name', 'state' => 'b', 'old' => 'a']]);
});

it('runs a field\'s hook once per request, with its state before the request, however many of its paths change', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
    ]);
    liveFieldPage([
        TextInput::make('slogan')->translatable()->live()->afterStateUpdated(noteUpdate('slogan')),
        Repeater::make('rows')->schema([TextInput::make('city')])->afterStateUpdated(noteUpdate('rows')),
    ]);

    $page = Livewire::test(LiveFieldPage::class)
        // both languages in one request, as the browser sends them (`set()` with an array sends one request each)
        ->update(updates: ['data.slogan.uk' => 'Так', 'data.slogan.en' => 'Yes']);

    expect(LiveFieldPage::$calls)->toBe([
        ['field' => 'slogan', 'state' => ['uk' => 'Так', 'en' => 'Yes'], 'old' => ['uk' => '', 'en' => '']],
    ]);

    LiveFieldPage::$calls = [];
    $page->set('data.rows', [['city' => 'Kyiv'], ['city' => 'Lviv']]);
    LiveFieldPage::$calls = [];
    $page->update(updates: ['data.rows.0.city' => 'Odesa', 'data.rows.1.city' => 'Dnipro']);

    expect(LiveFieldPage::$calls)->toBe([
        ['field' => 'rows', 'state' => [['city' => 'Odesa'], ['city' => 'Dnipro']], 'old' => [['city' => 'Kyiv'], ['city' => 'Lviv']]],
    ]);

    // one sub-path of the field is enough
    LiveFieldPage::$calls = [];
    $page->set('data.slogan.en', 'Yes!');

    expect(LiveFieldPage::$calls)->toBe([
        ['field' => 'slogan', 'state' => ['uk' => 'Так', 'en' => 'Yes!'], 'old' => ['uk' => 'Так', 'en' => 'Yes']],
    ]);
});
