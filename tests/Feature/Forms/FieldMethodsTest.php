<?php

use App\Models\User;
use Hata\Content\ContentType;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Models\Media;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    seedRolesAndPermissions();
    FieldMethodsPage::$fields = [];
});

/**
 * Registers a resource of machines (`method-machines` unless named) whose form holds the given fields, and signs in a user who
 * may create, view and edit it.
 *
 * @param  list<mixed>  $form
 */
function methodMachines(array $form, string $key = 'method-machines'): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $declared = [];

        public string $name = '';

        public function key(): string
        {
            return $this->name;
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
    $resource->name = $key;
    app(Resources::class)->register($resource);

    test()->actingAs(User::factory()->withPermissions(['admin.access', "{$key}.create", "{$key}.view", "{$key}.edit"])->create());

    return $resource;
}

/**
 * A page with a form of the fields in `$fields`, keeping what `getState()` gave in `$stored`.
 */
class FieldMethodsPage extends Page
{
    /** @var list<mixed> */
    public static array $fields = [];

    /** @var array<string, mixed>|null */
    public ?array $stored = null;

    public function key(): string
    {
        return 'company';
    }

    public function form(): array
    {
        return self::$fields;
    }

    public function save(): void
    {
        $this->stored = $this->form->getState();
    }
}

it('fills a default on a create form, and an edit form keeps the stored value', function () {
    methodMachines([TextInput::make('name')->required(), TextInput::make('model')->default('m')]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'method-machines'])
        ->assertSet('data.model', 'm')
        ->set('data.name', 'Press')
        ->call('save')
        ->assertHasNoErrors();

    expect(Machine::query()->where('name', 'Press')->value('model'))->toBe('m');

    $machine = Machine::query()->forceCreate(['name' => 'Lathe', 'model' => null]);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'method-machines', 'record' => $machine->id])
        ->assertSet('data.model', '');
});

it('calls a closure default when the form fills', function () {
    $calls = 0;
    methodMachines([TextInput::make('name'), DatePicker::make('released_on')->default(function () use (&$calls): string {
        $calls++;

        return '2026-01-02';
    })]);

    expect($calls)->toBe(0);

    Livewire::test('hata::admin.resources.create', ['resource' => 'method-machines'])
        ->assertSet('data.released_on', '2026-01-02');

    expect($calls)->toBe(1);
});

it('fills a missing key from the default but keeps a stored null', function () {
    $form = Form::make([TextInput::make('a')->default('x'), Toggle::make('b')->default(true)]);

    expect($form->stateFor([]))->toBe(['a' => 'x', 'b' => true])
        ->and($form->stateFor(['a' => null, 'b' => false]))->toBe(['a' => '', 'b' => false])
        ->and($form->stateFor(null))->toBe(['a' => 'x', 'b' => true]);
});

it('fills a new content record\'s field from its default', function () {
    app(ContentTypes::class)->register(new class extends ContentType
    {
        public function key(): string
        {
            return 'offers';
        }

        public function modelLabel(): string
        {
            return 'Offer';
        }

        public function navigationIcon(): string
        {
            return 'tag';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'offers';
        }

        public function fields(): array
        {
            return [Select::make('kind')->options(['sale' => 'Sale', 'rent' => 'Rent'])->default('rent'), TextInput::make('code')];
        }
    });
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true]], 'content_default_locale' => 'en']);
    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());

    Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'offers'])
        ->assertSet('data.fields.kind', 'rent')
        ->assertSet('data.fields.code', '');
});

it('gives a repeater\'s new row its sub-fields\' defaults', function () {
    $repeater = Repeater::make('offices')->schema([TextInput::make('city')->default('Kyiv'), Toggle::make('main')->default(true), TextInput::make('phone')]);

    expect(array_diff_key($repeater->emptyItem() ?? [], [Repeater::ROW_KEY => true]))->toBe(['city' => 'Kyiv', 'main' => true, 'phone' => '']);

    $specs = Repeater::make('specs')->relationship()->schema([TextInput::make('name'), TextInput::make('unit')->default('kW')]);

    expect($specs->formRow(null, fn (mixed $value): mixed => $value))->toBe(['id' => null, 'name' => '', 'unit' => 'kW']);
});

it('draws a placeholder in a text input, a textarea and the select\'s empty choice', function () {
    methodMachines([
        TextInput::make('name')->placeholder('Waiz LLC'),
        Textarea::make('body')->placeholder('Waiz LLC'),
        Select::make('model')->options(['a' => 'A'])->placeholder('Pick a model'),
        TextInput::make('power')->numeric()->placeholder('100'),
    ]);

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'method-machines'])->html();

    expect(substr_count($html, 'placeholder="Waiz LLC"'))->toBe(2)
        ->and($html)->toContain('placeholder="100"')
        ->toMatch('~<option\s+value=""[^>]*>\s*Pick a model\s*</option>~')
        ->not->toContain(__('hata::content.form.select_none'));
});

it('draws a disabled field and keeps the stored value whatever the request sends', function () {
    methodMachines([TextInput::make('name')->required(), TextInput::make('model')->required()->disabled()->helperText('Set by the factory')]);
    $machine = Machine::query()->forceCreate(['name' => 'Lathe', 'model' => 'L-1']);

    $edit = Livewire::test('hata::admin.resources.edit', ['resource' => 'method-machines', 'record' => $machine->id]);

    expect($edit->html())->toMatch('~<input[^>]*wire:model="data.model"[^>]*disabled~');

    $edit->set('data.model', '')->set('data.name', 'Big lathe')->call('save')->assertHasNoErrors();

    expect($machine->refresh()->only('name', 'model'))->toBe(['name' => 'Big lathe', 'model' => 'L-1']);
});

it('gives a new record a disabled field\'s default, never the request\'s value', function () {
    methodMachines([TextInput::make('name')->required(), TextInput::make('model')->disabled()->default('std'), TextInput::make('power')->numeric()->disabled()]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'method-machines'])
        ->set('data.name', 'Press')
        ->set('data.model', 'forged')
        ->set('data.power', 'not a number')
        ->call('save')
        ->assertHasNoErrors();

    expect(Machine::query()->where('name', 'Press')->first()?->only('model', 'power'))->toBe(['model' => 'std', 'power' => null]);
});

it('decides disabled per record', function () {
    methodMachines([TextInput::make('name')->required(), TextInput::make('model')->disabled(fn (?Model $record): bool => $record !== null)]);
    $machine = Machine::query()->forceCreate(['name' => 'Lathe', 'model' => 'L-1']);

    $create = Livewire::test('hata::admin.resources.create', ['resource' => 'method-machines']);

    expect($create->html())->not->toMatch('~<input[^>]*wire:model="data.model"[^>]*disabled~');

    $create->set('data.name', 'Press')->set('data.model', 'P-1')->call('save')->assertHasNoErrors();

    expect(Machine::query()->where('name', 'Press')->value('model'))->toBe('P-1')
        ->and(Livewire::test('hata::admin.resources.edit', ['resource' => 'method-machines', 'record' => $machine->id])->html())
        ->toMatch('~<input[^>]*wire:model="data.model"[^>]*disabled~');
});

it('gives a disabled closure the form\'s context', function () {
    $seen = [];
    methodMachines([TextInput::make('name'), TextInput::make('model')->disabled(function (?Model $record, $context) use (&$seen): bool {
        $seen[] = $context?->target;

        return false;
    })]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'method-machines']);

    expect(array_unique($seen))->toBe(['resources.method-machines']);
});

it('draws a disabled media field as its read-only list, with no picker', function () {
    $media = Media::factory()->image()->create(['name' => 'photo.webp']);
    methodMachines([TextInput::make('name'), MediaFile::make('photo_id')->disabled()]);
    $machine = Machine::query()->forceCreate(['name' => 'Lathe', 'photo_id' => $media->id]);

    $edit = Livewire::test('hata::admin.resources.edit', ['resource' => 'method-machines', 'record' => $machine->id])->assertDontSeeLivewire('hata::media-picker');

    expect($edit->html())->toContain('photo.webp')
        ->toContain('wire:key="ro-media-'.$media->id.'"');

    // the same field, not disabled, draws the picker
    methodMachines([TextInput::make('name'), MediaFile::make('photo_id')], 'picker-machines');
    Livewire::test('hata::admin.resources.edit', ['resource' => 'picker-machines', 'record' => $machine->id])->assertSeeLivewire('hata::media-picker');
});

it('leaves a disabled field out of getState', function () {
    FieldMethodsPage::$fields = [TextInput::make('name')->required(), TextInput::make('vat')->required()->disabled()];
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    $page = Livewire::test(FieldMethodsPage::class)
        ->set('data.name', 'Waiz')
        ->set('data.vat', 'forged')
        ->call('save')
        ->assertHasNoErrors();

    expect($page->get('stored'))->toBe(['name' => 'Waiz']);
});

it('fills a page form\'s defaults when nothing is filled, and from fill() for a missing key', function () {
    FieldMethodsPage::$fields = [Select::make('country')->options(['ua' => 'Ukraine', 'pl' => 'Poland'])->default('ua'), Toggle::make('footer')->default(true)];
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    Livewire::test(FieldMethodsPage::class)
        ->assertSet('data.country', 'ua')
        ->assertSet('data.footer', true);

    $form = Form::make(FieldMethodsPage::$fields, FormPlace::Page);

    expect($form->stateFor(['country' => 'pl']))->toBe(['country' => 'pl', 'footer' => true]);
});

it('limits a line of text to 255 characters, or to its maxLength()', function () {
    expect(TextInput::make('a')->validationRules())->toBe(['nullable', 'string', 'max:255'])
        ->and(TextInput::make('a')->maxLength(2048)->validationRules())->toBe(['nullable', 'string', 'max:2048'])
        ->and(fn () => TextInput::make('a')->maxLength(0))->toThrow(InvalidArgumentException::class);
});

it('draws a text input as long as its maxLength(), a select without its empty choice, and an apostrophe in a hint as one', function () {
    $draw = fn (string $view, object $field): string => Blade::render("@include('hata::partials.admin.content.fields.{$view}')", [
        'field' => $field, 'model' => 'data.a', 'readOnly' => false, 'errors' => new ViewErrorBag,
    ]);
    $select = Select::make('a')->options(['x' => 'X'])->searchable(false);

    expect($draw('text', TextInput::make('a')))->toContain('maxlength="255"')
        ->and($draw('text', TextInput::make('a')->maxLength(2048)))->toContain('maxlength="2048"')
        ->and($draw('text', TextInput::make('a')->helperText("the site's code")))->toContain('the site&#039;s code')->not->toContain('&amp;#039;')
        ->and($draw('select', $select))->toContain('value=""')
        ->and($draw('select', $select->selectablePlaceholder(false)))->not->toContain('value=""');
});
