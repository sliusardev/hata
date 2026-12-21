<?php

use App\Models\User;
use Hata\Actions\Media\DeleteMedia;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\SaveRecord;
use Hata\Exceptions\FormCardFailed;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineSpec;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\Office;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * A user who may create and edit machines.
 */
function machineEditor(): User
{
    return User::factory()->withPermissions(['admin.access', 'machines.view', 'machines.create', 'machines.edit'])->create();
}

function machinesResource(): Resource
{
    return app(Resources::class)->get('machines');
}

/**
 * A machines resource with the given fields, under the key `machines` (so its permissions apply), and hooks that
 * record when they ran.
 *
 * @param  list<mixed>  $fields
 */
function machinesResourceWith(array $fields): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $fields = [];

        /** @var list<string> */
        public array $calls = [];

        public ?Closure $onSaved = null;

        public function key(): string
        {
            return 'machines';
        }

        public function form(): array
        {
            return $this->fields;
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
            $this->calls[] = 'before:'.implode(',', array_keys($data));
        }

        public function afterCreate(Model $record, array $data): void
        {
            $this->afterSave($record, $data);
        }

        public function afterSave(Model $record, array $data): void
        {
            $this->calls[] = 'after:'.($record->exists ? 'exists' : 'new');

            if ($this->onSaved !== null) {
                ($this->onSaved)($record);
            }
        }
    };

    $resource->fields = $fields;

    return $resource;
}

/**
 * @param  array<string, mixed>  $data
 */
function saveMachine(array $data, ?Model $record = null, ?Resource $resource = null, ?User $actor = null, ?Closure $alsoSave = null): Machine
{
    /** @var Machine */
    return app(SaveRecord::class)->handle($actor ?? machineEditor(), $resource ?? machinesResource(), $record, $data, $alsoSave);
}

/**
 * The validation errors a save of the data gives, keyed as the form shows them.
 *
 * @param  array<string, mixed>  $data
 * @return array<string, array<int, string>>
 */
function machineSaveErrors(array $data, ?Model $record = null, ?Resource $resource = null): array
{
    try {
        saveMachine($data, $record, $resource);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

test('creating and updating a machine round-trips every plain field through its column', function () {
    $photo = Media::factory()->image()->create();
    $first = Media::factory()->image()->create();
    $second = Media::factory()->image()->create();
    $body = '<p>A <strong>steady</strong> press</p><script>alert(1)</script>';
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);

    $machine = saveMachine([
        'name' => '  Press  ',
        'maker_id' => (string) $maker->id,
        'model' => 'P-100',
        'power' => '1500',
        'featured' => true,
        'photo_id' => $photo->id,
        'gallery' => [$second->id, $first->id],
        'body' => $body,
        'released_on' => '2026-03-05',
    ]);

    $stored = Machine::query()->findOrFail($machine->id);

    expect($stored->name)->toBe('Press')
        ->and($stored->maker_id)->toBe($maker->id)
        ->and($stored->model)->toBe('P-100')
        ->and($stored->power)->toBe(1500)
        ->and($stored->featured)->toBeTrue()
        ->and($stored->photo_id)->toBe($photo->id)
        ->and($stored->gallery)->toBe([$second->id, $first->id])
        ->and($stored->body)->toBe(app(BodySanitizer::class)->clean($body))
        ->and($stored->body)->not->toContain('script')
        ->and($stored->released_on?->format('Y-m-d'))->toBe('2026-03-05');

    expect(ResourceForm::for(machinesResource())->stateFor($stored))->toBe([
        'name' => 'Press',
        'maker_id' => (string) $maker->id,
        'model' => 'P-100',
        'power' => 1500,
        'featured' => true,
        'photo_id' => $photo->id,
        'gallery' => [$second->id, $first->id],
        'body' => $stored->body,
        'released_on' => '2026-03-05',
    ]);

    saveMachine(['name' => 'Press 2', 'maker_id' => '', 'model' => '', 'power' => '', 'featured' => false, 'photo_id' => null, 'gallery' => [], 'body' => '', 'released_on' => ''], $stored);

    $updated = Machine::query()->findOrFail($machine->id);

    expect($updated->name)->toBe('Press 2')
        ->and($updated->maker_id)->toBeNull()
        ->and($updated->model)->toBeNull()
        ->and($updated->power)->toBeNull()
        ->and($updated->featured)->toBeFalse()
        ->and($updated->photo_id)->toBeNull()
        ->and($updated->gallery)->toBe([])
        ->and($updated->body)->toBeNull()
        ->and($updated->released_on)->toBeNull();
});

test('a Date on a date-time attribute keeps its time when the day is unchanged, and a new day is written', function () {
    $resource = machinesResourceWith([TextInput::make('name')->required(), DatePicker::make('created_at')]);
    $machine = Machine::query()->forceCreate(['name' => 'Press']);
    $machine->forceFill(['created_at' => '2026-03-04 15:20:00'])->saveQuietly();
    $machine->refresh();

    expect(ResourceForm::for($resource)->stateFor($machine)['created_at'])->toBe('2026-03-04');

    saveMachine(['name' => 'Press 2', 'created_at' => '2026-03-04'], $machine, $resource);

    expect(Machine::query()->findOrFail($machine->id)->getRawOriginal('created_at'))->toBe('2026-03-04 15:20:00')
        ->and(Machine::query()->findOrFail($machine->id)->name)->toBe('Press 2');

    saveMachine(['name' => 'Press 3', 'created_at' => '2026-03-05'], $machine->refresh(), $resource);

    expect(Machine::query()->findOrFail($machine->id)->created_at?->format('Y-m-d'))->toBe('2026-03-05');
});

test('a new record fills the form with each field\'s empty value', function () {
    expect(ResourceForm::for(machinesResource())->stateFor(null))->toBe([
        'name' => '',
        'maker_id' => '',
        'model' => '',
        'power' => '',
        'featured' => false,
        'photo_id' => null,
        'gallery' => [],
        'body' => '',
        'released_on' => '',
    ]);
});

test('required and type rules give errors keyed by the field in the form data', function () {
    $errors = machineSaveErrors(['name' => '', 'power' => 'lots', 'released_on' => '05.03.2026']);

    expect(array_keys($errors))->toEqualCanonicalizing(['data.name', 'data.power', 'data.released_on'])
        ->and($errors['data.name'][0])->toContain('Name')
        ->and(Machine::query()->count())->toBe(0);
});

test('unique() refuses a second record with the same value and accepts saving the first again', function () {
    $resource = machinesResourceWith([TextInput::make('name')->required(), TextInput::make('model')->unique()]);
    $first = saveMachine(['name' => 'Press', 'model' => 'P-100'], resource: $resource);

    expect(machineSaveErrors(['name' => 'Other press', 'model' => 'P-100'], resource: $resource))->toHaveKey('data.model')
        ->and(machineSaveErrors(['name' => 'Press again', 'model' => 'P-100'], $first, $resource))->toBe([])
        ->and(Machine::query()->count())->toBe(1);
});

test('unique() runs through the resource\'s scope hook', function () {
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'machines';
        }

        public function form(): array
        {
            return [TextInput::make('name')->required(), TextInput::make('power')->numeric()->unique()];
        }

        public function table(): array
        {
            return [];
        }

        public function scopeFor(Builder $query, ?Model $record): Builder
        {
            return $query->where('featured', true);
        }
    };

    Machine::query()->forceCreate(['name' => 'Old', 'power' => 100, 'featured' => false]);
    Machine::query()->forceCreate(['name' => 'Star', 'power' => 200, 'featured' => true]);

    expect(machineSaveErrors(['name' => 'New', 'power' => '100'], resource: $resource))->toBe([])
        ->and(machineSaveErrors(['name' => 'New', 'power' => '200'], resource: $resource))->toHaveKey('data.power');
});

test('rules() adds rules after the field\'s own', function () {
    $resource = machinesResourceWith([TextInput::make('name')->required()->rules(['max:5'])]);

    expect(machineSaveErrors(['name' => 'Too long'], resource: $resource))->toHaveKey('data.name')
        ->and(machineSaveErrors(['name' => 'Short'], resource: $resource))->toBe([])
        ->and(Toggle::make('featured')->rules(['accepted'])->validationRules())->toBe(['boolean', 'accepted']);
});

test('nothing but the declared fields reaches the model', function () {
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);
    $resource = machinesResourceWith([TextInput::make('name')->required()]);
    $existing = Machine::query()->forceCreate(['name' => 'Kept']);

    $machine = saveMachine([
        'name' => 'Press',
        'id' => $existing->id,
        'maker_id' => $maker->id,
        'search_index' => 'forged',
        'featured' => true,
    ], resource: $resource);

    $stored = Machine::query()->findOrFail($machine->id);

    expect($stored->id)->not->toBe($existing->id)
        ->and($stored->maker_id)->toBeNull()
        ->and($stored->featured)->toBeFalse()
        ->and($stored->search_index)->toBe('')
        ->and(Machine::query()->findOrFail($existing->id)->name)->toBe('Kept');
});

test('a user without the permission is refused', function (string $permission, bool $existing) {
    $actor = User::factory()->withPermissions(['admin.access', $permission])->create();
    $record = $existing ? Machine::query()->forceCreate(['name' => 'Press']) : null;

    saveMachine(['name' => 'Drill'], $record, actor: $actor);
})->with([
    'create without machines.create' => ['machines.edit', false],
    'edit without machines.edit' => ['machines.create', true],
])->throws(AuthorizationException::class);

test('media usages follow the record, and deleting the photo clears it', function () {
    $photo = Media::factory()->image()->create();
    $picture = Media::factory()->image()->create();
    $body = Media::factory()->image()->create();
    $admin = User::factory()->withRole('super-admin')->create();

    $machine = saveMachine([
        'name' => 'Press',
        'photo_id' => $photo->id,
        'gallery' => [$picture->id],
        'body' => '<p><img src="/media/'.$body->key.'" data-media-id="'.$body->id.'"></p>',
    ]);

    $usages = fn (): array => MediaUsage::query()->where('usable_type', $machine->getMorphClass())->where('usable_id', $machine->id)
        ->orderBy('field')->get()->map(fn (MediaUsage $usage): string => "{$usage->field}:{$usage->media_id}")->all();

    expect($usages())->toBe(["body:{$body->id}", "gallery:{$picture->id}", "photo_id:{$photo->id}"])
        ->and(MediaUsage::query()->where('media_id', $photo->id)->first()?->label())->toBe('Machine: Press');

    app(DeleteMedia::class)->handle($admin, $photo);
    app(DeleteMedia::class)->handle($admin, $picture);

    $stored = Machine::query()->findOrFail($machine->id);

    expect($stored->photo_id)->toBeNull()
        ->and($stored->gallery)->toBe([])
        ->and($usages())->toBe(["body:{$body->id}"]);

    saveMachine(['name' => 'Press', 'photo_id' => null, 'gallery' => [], 'body' => ''], $stored);

    expect($usages())->toBe([]);
});

test('the search index holds the lowercased text of the searchable columns and fields', function () {
    $machine = saveMachine(['name' => 'Гідравлічний PRESS']);

    expect(Machine::query()->findOrFail($machine->id)->search_index)->toBe('гідравлічний press');

    $resource = machinesResourceWith([TextInput::make('name')->required(), TextInput::make('model')->searchable()]);
    $machine = saveMachine(['name' => 'Drill', 'model' => 'DR-7'], resource: $resource);

    expect(Machine::query()->findOrFail($machine->id)->search_index)->toBe('dr-7');
});

test('the hooks run inside the save\'s transaction', function () {
    $resource = machinesResourceWith([TextInput::make('name')->required()]);
    $machine = saveMachine(['name' => 'Press', 'maker_id' => 1], resource: $resource);

    expect($resource->calls)->toBe(['before:name', 'after:exists']);

    $resource->onSaved = fn () => throw new RuntimeException('No.');

    expect(fn () => saveMachine(['name' => 'Drill'], resource: $resource))->toThrow(RuntimeException::class, 'No.')
        ->and(fn () => saveMachine(['name' => 'Renamed'], $machine->fresh(), $resource))->toThrow(RuntimeException::class, 'No.')
        ->and(Machine::query()->pluck('name')->all())->toBe(['Press']);
});

test('alsoSave receives the saved record, and its failure rolls the save back', function () {
    $received = null;

    $machine = saveMachine(['name' => 'Press'], alsoSave: function (Model $record) use (&$received): void {
        $received = $record;
    });

    expect($received)->toBe($machine)
        ->and($machine->exists)->toBeTrue();

    expect(fn () => saveMachine(['name' => 'Drill'], alsoSave: fn () => throw new RuntimeException('Card.')))
        ->toThrow(FormCardFailed::class)
        ->and(Machine::query()->pluck('name')->all())->toBe(['Press']);
});

test('a section is flattened into the fields, and aside() sends a field or a section to the side column', function () {
    $name = TextInput::make('name')->required();
    $power = TextInput::make('power')->numeric();
    $model = TextInput::make('model')->aside();
    $featured = Toggle::make('featured');
    $main = Section::make('hata_resources.machines.sections.characteristics')->schema([$power]);
    $side = Section::make('hata_resources.machines.sections.flags')->schema([$featured])->aside();

    $form = ResourceForm::for(machinesResourceWith([$name, $main, $model, $side]));

    expect($form->fields())->toBe([$name, $power, $model, $featured])
        ->and($form->valueFields())->toBe([$name, $power, $model, $featured])
        ->and($form->layout())->toBe(['main' => [$name, $main], 'side' => [$model, $side], 'modal' => []])
        ->and(array_keys($form->rules(null)))->toBe(['data.name', 'data.power', 'data.model', 'data.featured'])
        ->and($main->labelText())->toBe('hata_resources.machines.sections.characteristics')
        ->and($form->labelFor($name))->toBe('Name')
        ->and($form->labelFor(TextInput::make('nick')->label('Nickname')))->toBe('Nickname');
});

test('a record is named by the first Text field, in a section too', function () {
    $resource = machinesResourceWith([TextInput::make('power')->numeric(), Section::make('Main')->schema([TextInput::make('model')])]);
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'P-100']);

    expect($resource->getRecordTitle($machine))->toBe('P-100');
});

test('a resource with a field that links to content records is refused at registration', function (Closure $field) {
    (new Resources(new PermissionRegistry))->register(
        machinesResourceWith([TextInput::make('name'), Section::make('Links')->schema([$field()])]),
    );
})->with([
    'a link' => [fn () => Link::make('link')],
    'menu items' => [fn () => MenuItems::make('menu')],
])->throws(ResourceRegistrationException::class, 'links to content records');

test('a searchable field on a model without the Searchable trait is refused at registration', function () {
    (new Resources(new PermissionRegistry))->register(new class extends Resource
    {
        public static string $model = MachineSpec::class;

        public function key(): string
        {
            return 'specs';
        }

        public function form(): array
        {
            return [TextInput::make('name')->searchable()];
        }

        public function table(): array
        {
            return [];
        }
    });
})->throws(ResourceRegistrationException::class, 'Searchable trait');

test('a field names its view with a namespace or a dot as it is, else under Hata\'s field partials', function () {
    $own = new class('rating') extends TextInput
    {
        public function view(): string
        {
            return 'admin.fields.rating';
        }
    };

    expect(TextInput::make('name')->viewName())->toBe('hata::partials.admin.content.fields.text')
        ->and($own->viewName())->toBe('admin.fields.rating');
});

it('saves and deletes a record on another connection inside that connection\'s transaction', function () {
    $resource = new class extends Resource
    {
        public static string $model = Office::class;

        /** @var list<int> */
        public array $levels = [];

        public bool $failAfterSave = false;

        public function key(): string
        {
            return 'writable-offices';
        }

        public function form(): array
        {
            return [TextInput::make('city')->required(), TextInput::make('address'), TextInput::make('phone')];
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
            $this->levels[] = $record->getConnection()->transactionLevel();
        }

        public function afterCreate(Model $record, array $data): void
        {
            $this->afterSave($record, $data);
        }

        public function afterSave(Model $record, array $data): void
        {
            if ($this->failAfterSave) {
                throw new RuntimeException('After the write.');
            }
        }

        public function beforeDelete(Model $record): void
        {
            $this->levels[] = $record->getConnection()->transactionLevel();
        }
    };
    app(Resources::class)->register($resource);
    $admin = User::factory()->withRole('super-admin')->create();
    $count = Office::query()->count();

    $resource->failAfterSave = true;
    expect(fn () => app(SaveRecord::class)->handle($admin, $resource, null, ['city' => 'Dnipro', 'address' => 'Main 1', 'phone' => '1']))
        ->toThrow(RuntimeException::class, 'After the write.')
        ->and(Office::query()->count())->toBe($count);

    $resource->failAfterSave = false;
    $office = app(SaveRecord::class)->handle($admin, $resource, null, ['city' => 'Dnipro', 'address' => 'Main 1', 'phone' => '1']);
    app(DeleteRecord::class)->handle($admin, $resource, $office);

    expect($resource->levels)->toBe([1, 1, 1])
        ->and(Office::query()->count())->toBe($count);
});
