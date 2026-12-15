<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    seedRolesAndPermissions();
    PasswordFormPage::$fields = [];
});

/**
 * Registers a resource of machines (`secret-machines`) whose form holds the given fields and whose `beforeCreate()` and `beforeSave()` run
 * `$onSaving`, and signs in a user who may create, view and edit it.
 *
 * @param  list<mixed>  $form
 */
function secretMachines(array $form, ?Closure $onSaving = null): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $declared = [];

        public ?Closure $onSaving = null;

        public function key(): string
        {
            return 'secret-machines';
        }

        public function form(): array
        {
            return $this->declared;
        }

        public function table(): array
        {
            return [];
        }

        public function beforeCreate(Model $record, array $data): void
        {
            $this->beforeSave($record, $data);
        }

        public function beforeSave(Model $record, array $data): void
        {
            if ($this->onSaving !== null) {
                ($this->onSaving)($record, $data);
            }
        }
    };
    $resource->declared = $form;
    $resource->onSaving = $onSaving;
    app(Resources::class)->register($resource);

    test()->actingAs(User::factory()->withPermissions(['admin.access', 'secret-machines.create', 'secret-machines.view', 'secret-machines.edit'])->create());

    return $resource;
}

/**
 * The `model` column as a password: masked, typed twice, required on create only, written only when typed.
 */
function secretField(): TextInput
{
    return TextInput::make('model')
        ->password()
        ->revealable()
        ->confirmed()
        ->required(fn (string $operation): bool => $operation === 'create')
        ->dehydrated(fn (?string $state): bool => filled($state));
}

class PasswordFormPage extends Page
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

it('draws a password as a masked input with a show button and a second input', function () {
    secretMachines([TextInput::make('name')->required(), secretField()]);

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'secret-machines'])
        ->assertSet('data.model_confirmation', '')
        ->html();

    expect($html)->toMatch('~<input[^>]*type="password"[^>]*wire:model="data.model"|<input[^>]*wire:model="data.model"[^>]*type="password"~')
        ->toContain('wire:model="data.model_confirmation"')
        ->toContain('data-test="confirmation-input"')
        ->toContain('autocomplete="new-password"')
        ->toMatch('~<ui-label[^>]*>\s*[^<]*again~')
        ->toContain('x-data="fluxInputViewable"');
});

it('requires the password on create, checks its confirmation and stores it as typed', function () {
    secretMachines([TextInput::make('name')->required(), secretField()]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'secret-machines'])
        ->set('data.name', 'Press')
        ->call('save')
        ->assertHasErrors(['data.model'])
        ->set('data.model', ' s3cret ')
        ->set('data.model_confirmation', 'other')
        ->call('save')
        ->assertHasErrors(['data.model'])
        ->assertSee('confirmation')
        ->set('data.model_confirmation', ' s3cret ')
        ->call('save')
        ->assertHasNoErrors();

    expect(Machine::query()->where('name', 'Press')->value('model'))->toBe(' s3cret ');
});

it('never shows the stored password, and an empty one on edit keeps it', function () {
    secretMachines([TextInput::make('name')->required(), secretField()]);
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'old']);

    $edit = Livewire::test('hata::admin.resources.edit', ['resource' => 'secret-machines', 'record' => $machine->id])
        ->assertSet('data.model', '')
        ->set('data.name', 'Press 2')
        ->call('save')
        ->assertHasNoErrors();

    expect($machine->refresh()->only('name', 'model'))->toBe(['name' => 'Press 2', 'model' => 'old'])
        ->and($edit->html())->not->toContain('value="old"');

    $edit->set('data.model', 'new')->set('data.model_confirmation', 'new')->call('save')->assertHasNoErrors()->assertSet('data.model', '');

    expect($machine->refresh()->model)->toBe('new');
});

it('changes the value before it is written with dehydrateStateUsing', function () {
    $seen = [];
    $resource = secretMachines([TextInput::make('name')->required()->dehydrateStateUsing(function (?string $state, string $operation) use (&$seen): ?string {
        $seen[] = $operation;

        return $state === null ? null : Str::lower($state);
    })]);

    $machine = app(SaveRecord::class)->handle(auth()->user(), $resource, null, ['name' => '  BIG Press ']);
    app(SaveRecord::class)->handle(auth()->user(), $resource, $machine, ['name' => 'LATHE']);

    expect($machine->refresh()->name)->toBe('lathe')
        ->and($seen)->toBe(['create', 'edit']);
});

it('validates a field that is not dehydrated but never writes it', function () {
    $resource = secretMachines([TextInput::make('name')->required(), TextInput::make('model')->rules(['max:3'])->dehydrated(false)]);
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'old']);

    app(SaveRecord::class)->handle(auth()->user(), $resource, $machine, ['name' => 'Press', 'model' => 'new']);

    expect($machine->refresh()->model)->toBe('old')
        ->and(fn () => app(SaveRecord::class)->handle(auth()->user(), $resource, $machine, ['name' => 'Press', 'model' => 'too long']))
        ->toThrow(ValidationException::class);
});

it('asks a required() closure for the operation, the record and the context', function () {
    $field = TextInput::make('a')->required(fn (string $operation, ?Model $record, ?FormContext $context): bool => $operation === 'edit' && $record !== null && $context?->target === 'x');
    $machine = Machine::query()->forceCreate(['name' => 'Press']);

    expect($field->isRequiredIn(null, new FormContext('x', null, null, true)))->toBeFalse()
        ->and($field->isRequiredIn($machine, new FormContext('x', null, null, false)))->toBeTrue()
        ->and($field->isRequired)->toBeFalse()
        ->and($field->resolvedFor($machine, new FormContext('x', null, null, false))->validationRules()[0])->toBe('required')
        ->and(TextInput::make('b')->required()->required(false)->isRequired)->toBeFalse();

    // A page form's operation is an edit.
    $form = Form::make([TextInput::make('vat')->required(fn (string $operation): bool => $operation === 'edit')], FormPlace::Page);

    expect($form->rules(null, new FormContext('pages.company', null, null, false))['data.vat'][0])->toBe('required')
        ->and($form->rules()['data.vat'][0])->toBe('nullable');
});

it('confirms and dehydrates a page form\'s password, leaving the confirmation out of getState', function () {
    PasswordFormPage::$fields = [TextInput::make('pin')->password()->confirmed()->dehydrated(fn (?string $state): bool => filled($state))];
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    $page = Livewire::test(PasswordFormPage::class)
        ->assertSet('data.pin_confirmation', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($page->get('stored'))->toBe([]);

    $page->set('data.pin', '1234')->set('data.pin_confirmation', '1234')->call('save')->assertHasNoErrors();

    expect($page->get('stored'))->toBe(['pin' => '1234']);
});

it('calls a closure by the names of its parameters, else by their place', function () {
    expect(Field::evaluate(fn (string $label, string $value): string => $label.$value, ['value' => 'v', 'label' => 'l']))->toBe('lv')
        ->and(Field::evaluate(fn ($a, $b): string => $a.$b, ['value' => 'v', 'label' => 'l']))->toBe('vl')
        ->and(Field::evaluate(fn ($state, $other = 'd'): string => $state.$other, ['state' => 's', 'operation' => 'edit']))->toBe('sd')
        ->and(Field::evaluate(fn (): string => 'none', ['state' => 's']))->toBe('none');
});

it('refuses password(), confirmed(), a required() closure and dehydration where they cannot work', function () {
    expect(TextInput::make('a')->password()->problemIn(FormPlace::ContentType))->toContain('uses password()')
        ->and(TextInput::make('a')->password()->problemIn(FormPlace::ThemeSettings))->toContain('uses password()')
        ->and(TextInput::make('a')->password()->problemIn(FormPlace::Page))->toBeNull()
        ->and(TextInput::make('a')->confirmed()->problemIn(FormPlace::ContentType))->toContain('uses confirmed()')
        ->and(TextInput::make('a')->confirmed()->translatable()->problemIn(FormPlace::Page))->toContain('uses confirmed() with translatable()')
        ->and(TextInput::make('a')->required(fn (): bool => true)->problemIn(FormPlace::ContentType))->toContain('uses required() with a closure')
        ->and(TextInput::make('a')->required(fn (): bool => true)->problemIn(FormPlace::Resource))->toBeNull()
        ->and(TextInput::make('a')->dehydrated(false)->problemIn(FormPlace::ThemeSettings))->toContain('uses dehydrated()')
        ->and(TextInput::make('a')->dehydrateStateUsing(fn ($state) => $state)->problemIn(FormPlace::ThemeSettings))->toContain('dehydrateStateUsing()')
        ->and(TextInput::make('a')->dehydrateStateUsing(fn ($state) => $state)->dehydrated(false)->problemIn(FormPlace::ContentType))->toBeNull()
        ->and(fn () => Repeater::make('rows')->schema([TextInput::make('a')->password()]))->toThrow(InvalidArgumentException::class, 'uses password()')
        ->and(fn () => Repeater::make('rows')->schema([TextInput::make('a')->required(fn (): bool => true)]))->toThrow(InvalidArgumentException::class, 'required() with a closure')
        ->and(fn () => Repeater::make('rows')->schema([TextInput::make('a')->dehydrated(false)]))->toThrow(InvalidArgumentException::class, 'dehydrated()');
});

it('shows a refusal of a save hook under the field it names, else as a toast, and stays on the page', function () {
    secretMachines([TextInput::make('name')->required()], function (Model $record, array $data): void {
        throw ProtectedActionException::because($data['name'] === 'field' ? 'Not this name.' : 'Not now.', field: $data['name'] === 'field' ? 'name' : null);
    });

    Livewire::test('hata::admin.resources.create', ['resource' => 'secret-machines'])
        ->set('data.name', 'field')
        ->call('save')
        ->assertHasErrors(['data.name'])
        ->assertSee('Not this name.')
        ->assertNoRedirect()
        ->set('data.name', 'toast')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === 'Not now.' && $params['dataset']['variant'] === 'danger')
        ->assertNoRedirect();

    $machine = Machine::query()->forceCreate(['name' => 'Press']);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'secret-machines', 'record' => $machine->id])
        ->set('data.name', 'field')
        ->call('save')
        ->assertHasErrors(['data.name'])
        ->assertSet('data.name', 'field');

    expect(Machine::query()->count())->toBe(1)
        ->and($machine->refresh()->name)->toBe('Press')
        ->and(ResourceForm::for(app(Resources::class)->get('secret-machines'))->stateFor($machine)['name'])->toBe('Press');
});

it('writes a password only when one was typed without being told, unless dehydrated() says otherwise', function () {
    $field = TextInput::make('model')->password();

    expect($field->isDehydrated('', null, null))->toBeFalse()
        ->and($field->isDehydrated(null, null, null))->toBeFalse()
        ->and($field->isDehydrated('typed', null, null))->toBeTrue()
        ->and(TextInput::make('model')->password()->dehydrated()->isDehydrated('', null, null))->toBeTrue()
        ->and(TextInput::make('model')->dehydrated(false)->password()->isDehydrated('typed', null, null))->toBeFalse();

    secretMachines([TextInput::make('name')->required(), TextInput::make('model')->password()]);
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'old']);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'secret-machines', 'record' => $machine->id])
        ->set('data.name', 'Press 2')
        ->call('save')
        ->assertHasNoErrors();

    expect($machine->refresh()->model)->toBe('old');
});

it('checks unique() against the value as it is stored, so a case-changed duplicate is refused before the write', function () {
    secretMachines([
        TextInput::make('name')->required(),
        TextInput::make('model')->unique()->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : Str::lower($state)),
    ]);
    $taken = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'mx-1']);

    Livewire::test('hata::admin.resources.create', ['resource' => 'secret-machines'])
        ->set('data.name', 'Lathe')
        ->set('data.model', 'MX-1')
        ->call('save')
        ->assertHasErrors(['data.model']);

    // the record itself keeps its value in another case
    Livewire::test('hata::admin.resources.edit', ['resource' => 'secret-machines', 'record' => $taken->id])
        ->set('data.model', 'MX-1')
        ->call('save')
        ->assertHasNoErrors();

    expect(Machine::query()->count())->toBe(1)->and($taken->refresh()->model)->toBe('mx-1');
});

it('draws a field with a required() closure as the form resolves it', function () {
    secretMachines([
        TextInput::make('name')->required(),
        Select::make('maker_id')->relationship('maker', 'name')->required(fn (string $operation): bool => $operation === 'create'),
    ]);
    $machine = Machine::query()->forceCreate(['name' => 'Press']);
    $none = __('hata::resources.belongs_to.none');

    expect(Livewire::test('hata::admin.resources.create', ['resource' => 'secret-machines'])->html())->not->toContain($none)
        ->and(Livewire::test('hata::admin.resources.edit', ['resource' => 'secret-machines', 'record' => $machine->id])->html())->toContain($none);
});

it('leaves a hidden() field out of the form: not drawn, not validated, not written', function () {
    secretMachines([
        TextInput::make('name')->required(),
        TextInput::make('model')->required()->hidden(fn (?Model $record): bool => $record !== null),
    ]);
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'old']);

    expect(Livewire::test('hata::admin.resources.create', ['resource' => 'secret-machines'])->html())->toContain('wire:model="data.model"');

    $edit = Livewire::test('hata::admin.resources.edit', ['resource' => 'secret-machines', 'record' => $machine->id]);

    expect($edit->html())->not->toContain('wire:model="data.model"');

    $edit->set('data.name', 'Press 2')->set('data.model', '')->call('save')->assertHasNoErrors();

    expect($machine->refresh()->only('name', 'model'))->toBe(['name' => 'Press 2', 'model' => 'old']);
});

it('keeps a visible() field only where its condition holds, and a page form leaves a hidden one out of getState', function () {
    secretMachines([
        TextInput::make('name')->required(),
        TextInput::make('model')->visible(fn (string $operation): bool => $operation === 'create'),
    ]);

    expect(Livewire::test('hata::admin.resources.create', ['resource' => 'secret-machines'])->html())->toContain('wire:model="data.model"');

    PasswordFormPage::$fields = [TextInput::make('pin')->required()->hidden(), TextInput::make('city')];
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    $page = Livewire::test(PasswordFormPage::class);

    expect($page->html())->not->toContain('wire:model="data.pin"');

    $page->set('data.pin', '1234')->set('data.city', 'Kyiv')->call('save')->assertHasNoErrors();

    expect($page->get('stored'))->toBe(['city' => 'Kyiv']);
});

it('refuses hidden() and visible() where every field is drawn', function () {
    expect(TextInput::make('model')->hidden()->problemIn(FormPlace::ContentType))->toBeNull()
        ->and(TextInput::make('model')->visible(false)->problemIn(FormPlace::ThemeSettings))->toContain('hidden()')
        ->and(TextInput::make('model')->hidden()->problemIn(FormPlace::Resource))->toBeNull();
});

it('never fills a hidden() field\'s stored value into the page, and a save keeps it', function () {
    secretMachines([
        TextInput::make('name')->required(),
        TextInput::make('model')->hidden(fn (?Model $record): bool => $record !== null),
    ]);
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'top-secret-model']);

    $edit = Livewire::test('hata::admin.resources.edit', ['resource' => 'secret-machines', 'record' => $machine->id]);

    expect($edit->get('data'))->not->toHaveKey('model')
        ->and($edit->html())->not->toContain('top-secret-model')
        ->and(json_encode($edit->snapshot))->not->toContain('top-secret-model');

    $edit->set('data.name', 'Press 2')->call('save')->assertHasNoErrors();

    expect($machine->refresh()->only('name', 'model'))->toBe(['name' => 'Press 2', 'model' => 'top-secret-model'])
        ->and(json_encode($edit->snapshot))->not->toContain('top-secret-model');
});

it('calls a rules() closure when the rules are built, with the record, the operation and the context', function () {
    $seen = [];
    $field = TextInput::make('code')
        ->rules(['alpha_dash'])
        ->rules(function (?Model $record, string $operation, ?FormContext $context) use (&$seen): array {
            $seen[] = [$record?->getKey(), $operation, $context?->target];

            return [$operation === 'create' ? 'min:3' : 'min:5'];
        });
    $machine = Machine::query()->forceCreate(['name' => 'Press']);
    $form = Form::make([$field], FormPlace::Page);

    expect($seen)->toBe([])
        ->and($field->resolvedFor(null, new FormContext('x', null, null, true))->validationRules())->toBe(['nullable', 'string', 'max:255', 'alpha_dash', 'min:3'])
        ->and($field->resolvedFor($machine, new FormContext('x', null, null, false))->validationRules())->toBe(['nullable', 'string', 'max:255', 'alpha_dash', 'min:5'])
        ->and($form->rules(null, new FormContext('pages.company', null, null, false))['data.code'])->toBe(['nullable', 'string', 'max:255', 'alpha_dash', 'min:5'])
        ->and($seen)->toBe([[null, 'create', 'x'], [$machine->id, 'edit', 'x'], [null, 'edit', 'pages.company']]);
});

it('reads a rules() closure on each save, so a policy set after the form was declared applies', function () {
    $minimum = 4;
    secretMachines([
        TextInput::make('name')->required(),
        TextInput::make('model')->rules(function () use (&$minimum): array {
            return ['min:'.$minimum];
        }),
    ]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'secret-machines'])
        ->set('data.name', 'Press')->set('data.model', 'abcde')->call('save')->assertHasNoErrors();

    $minimum = 8;

    Livewire::test('hata::admin.resources.create', ['resource' => 'secret-machines'])
        ->set('data.name', 'Drill')->set('data.model', 'abcde')->call('save')->assertHasErrors(['data.model']);
});
