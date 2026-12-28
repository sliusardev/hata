<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineSpec;

beforeEach(function () {
    seedRolesAndPermissions();
});

function rowsEditor(): User
{
    return User::factory()->withPermissions(['admin.access', 'machines.view', 'machines.create', 'machines.edit', 'machines.delete'])->create();
}

/**
 * Saves a machine through `SaveRecord` with the rows of its specs.
 *
 * @param  array<string, mixed>  $data
 * @param  list<mixed>  $specs
 */
function saveMachineWithSpecs(array $data, array $specs, ?Model $record = null, ?Resource $resource = null): Machine
{
    /** @var Machine */
    return app(SaveRecord::class)->handle(rowsEditor(), $resource ?? app(Resources::class)->get('machines'), $record, $data, null, ['specs' => $specs]);
}

/**
 * @param  list<mixed>  $specs
 * @return array<string, array<int, string>>
 */
function specsSaveErrors(array $specs, ?Model $record = null): array
{
    try {
        saveMachineWithSpecs(['name' => $record?->getAttribute('name') ?? 'Press'], $specs, $record);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

/**
 * A machine with specs (name => value), stored in order.
 *
 * @param  array<string, string>  $specs
 */
function machineWithSpecs(string $name, array $specs): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name])->save();

    $position = 0;

    foreach ($specs as $spec => $value) {
        $machine->specs()->forceCreate(['name' => $spec, 'value' => $value, 'position' => $position++]);
    }

    return $machine;
}

/**
 * The machine's specs as `[id, name, value, unit, position]`, in their order.
 *
 * @return list<list<mixed>>
 */
function storedSpecs(Machine $machine): array
{
    return $machine->specs()->orderBy('position')->get()
        ->map(fn (MachineSpec $spec): array => [$spec->id, $spec->name, $spec->value, $spec->unit, $spec->position])
        ->all();
}

function specsEditForm(Machine $machine): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id]);
}

/**
 * A machines resource whose rows are the given `HasManyRepeater` field, under the key (registered unless the key is
 * `machines`, whose permissions the editor holds).
 */
function registerMachinesWithRows(string $key, HasManyRepeater $rows): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public string $resourceKey = '';

        public ?HasManyRepeater $rows = null;

        public function key(): string
        {
            return $this->resourceKey;
        }

        public function form(): array
        {
            return [TextInput::make('name')->required(), $this->rows];
        }

        public function table(): array
        {
            return [];
        }
    };

    $resource->resourceKey = $key;
    $resource->rows = $rows;

    if ($key !== 'machines') {
        app(Resources::class)->register($resource);
    }

    return $resource;
}

it('creates a new machine\'s rows in their order', function () {
    $machine = saveMachineWithSpecs(['name' => 'Press'], [
        ['id' => null, 'name' => 'Power', 'value' => '1500', 'unit' => 'W'],
        ['name' => 'Weight', 'value' => '40', 'unit' => ''],
    ]);

    expect(array_map(fn (array $spec): array => array_slice($spec, 1), storedSpecs($machine)))->toBe([
        ['Power', '1500', 'W', 0],
        ['Weight', '40', null, 1],
    ]);
});

it('opens the edit form with the rows in their order, in one query, and the list reads none', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500', 'Weight' => '40']);
    $machine->specs()->where('name', 'Power')->update(['position' => 5]);
    $this->actingAs(rowsEditor());

    $specs = MachineSpec::query()->orderBy('id')->pluck('id')->all();
    $form = ResourceForm::for(app(Resources::class)->get('machines'));

    DB::enableQueryLog();
    $children = $form->fillChildren($machine);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1)
        ->and($children)->toBe(['specs' => [
            ['id' => $specs[1], 'name' => 'Weight', 'value' => '40', 'unit' => ''],
            ['id' => $specs[0], 'name' => 'Power', 'value' => '1500', 'unit' => ''],
        ]]);

    specsEditForm($machine)
        ->assertSet('children.specs.0.name', 'Weight')
        ->assertSet('children.specs.1.name', 'Power')
        ->assertSeeHtml('data-test="has-many-specs-row-1"')
        ->assertSee('Specifications')
        ->assertSee('Unit');

    DB::flushQueryLog();
    DB::enableQueryLog();
    Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])->html();
    $listQueries = DB::getQueryLog();
    DB::disableQueryLog();

    expect(collect($listQueries)->pluck('query')->filter(fn (string $query): bool => str_contains($query, 'fixture_machine_specs')))->toBeEmpty();
});

it('writes exactly the changed, removed and added rows', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500', 'Weight' => '40', 'Noise' => '70']);
    [$power, $weight, $noise] = array_column(storedSpecs($machine), 0);

    $writes = [];
    DB::listen(function ($query) use (&$writes): void {
        if (str_contains($query->sql, 'fixture_machine_specs') && ! str_starts_with(strtolower($query->sql), 'select')) {
            $writes[] = strtok(strtolower($query->sql), ' ');
        }
    });

    saveMachineWithSpecs(['name' => 'Press'], [
        ['id' => $power, 'name' => 'Power', 'value' => '1500', 'unit' => null],
        ['id' => (string) $weight, 'name' => 'Weight', 'value' => '42', 'unit' => 'kg'],
        ['id' => null, 'name' => 'Speed', 'value' => '30', 'unit' => null],
    ], $machine);

    $specs = storedSpecs($machine);

    expect($writes)->toBe(['delete', 'update', 'insert'])
        ->and(array_slice($specs, 0, 2))->toBe([
            [$power, 'Power', '1500', null, 0],
            [$weight, 'Weight', '42', 'kg', 1],
        ])
        ->and($specs[2][0])->not->toBeIn([$power, $weight, $noise])
        ->and(array_slice($specs[2], 1))->toBe(['Speed', '30', null, 2])
        ->and(MachineSpec::query()->find($noise))->toBeNull();
});

it('keeps the rows as they are when the save carries none', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500']);
    $before = storedSpecs($machine);

    app(SaveRecord::class)->handle(rowsEditor(), app(Resources::class)->get('machines'), $machine, ['name' => 'Big press']);

    expect(storedSpecs($machine))->toBe($before)
        ->and($machine->fresh()?->name)->toBe('Big press');
});

it('removes every row when the save carries an empty list', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500', 'Weight' => '40']);

    saveMachineWithSpecs(['name' => 'Press'], [], $machine);

    expect(storedSpecs($machine))->toBe([]);
});

it('refuses to remove a row other records point at, with an error at the rows, and saves nothing', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500', 'Weight' => '40']);
    [$power, $weight] = array_column(storedSpecs($machine), 0);
    $before = storedSpecs($machine);
    DB::table('fixture_machine_spec_notes')->insert(['machine_spec_id' => $weight, 'note' => 'Checked']);

    $errors = specsSaveErrors([['id' => $power, 'name' => 'Power', 'value' => '1600', 'unit' => null]], $machine);

    expect($errors)->toBe(['children.specs' => [__('hata::resources.messages.rows_in_use', ['label' => 'Specifications'])]])
        ->and(storedSpecs($machine))->toBe($before);
});

it('rewrites the positions after a drag in the form', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500', 'Weight' => '40', 'Noise' => '70']);
    [$power, $weight, $noise] = array_column(storedSpecs($machine), 0);
    $this->actingAs(rowsEditor());

    specsEditForm($machine)
        ->rowAction('reorder', 'specs', 2, ['position' => 0])
        ->assertSet('children.specs.0.id', $noise)
        ->rowAction('reorder', 'specs', 1, ['position' => 2])
        ->rowAction('reorder', 'specs', 0, ['position' => 9])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('children.specs.2.id', $power);

    expect(array_map(fn (array $spec): array => [$spec[0], $spec[4]], storedSpecs($machine)))->toBe([
        [$noise, 0],
        [$weight, 1],
        [$power, 2],
    ]);
});

/**
 * Each drawn row's sub-fields as `[row id, wrapper key, the index its input binds]`, in the page's order. A row keeps
 * its element across a move (keyed by its id), so its sub-fields' wrappers carry the row's index: a moved row's
 * inputs are made anew, bound to the row's new place, instead of the browser keeping inputs bound to the old index.
 *
 * @return list<array{0: string, 1: string, 2: string}>
 */
function drawnSpecNames(Testable $form): array
{
    preg_match_all(
        '/wire:key="children\.specs-id-(\d+)-(\d+)-name".*?wire:model[^=]*="children\.specs\.(\d+)\.name"/s',
        $form->html(),
        $matches,
        PREG_SET_ORDER,
    );

    return array_map(fn (array $match): array => [$match[1], $match[2], $match[3]], $matches);
}

it('binds each row\'s inputs to its own place after a move or a remove, so the values follow their row', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500', 'Weight' => '40', 'Noise' => '70']);
    [$power, $weight, $noise] = array_map(strval(...), array_column(storedSpecs($machine), 0));
    $this->actingAs(rowsEditor());

    $form = specsEditForm($machine);
    expect(drawnSpecNames($form))->toBe([[$power, '0', '0'], [$weight, '1', '1'], [$noise, '2', '2']]);

    // a drag to the top: every row's wrapper is keyed anew with its place, and its input reads that place's value
    $form->rowAction('reorder', 'specs', 2, ['position' => 0]);
    expect(drawnSpecNames($form))->toBe([[$noise, '0', '0'], [$power, '1', '1'], [$weight, '2', '2']])
        ->and(array_column($form->get('children.specs'), 'name'))->toBe(['Noise', 'Power', 'Weight']);

    // the up button
    $form->rowAction('reorder', 'specs', 2, ['position' => 1]);
    expect(drawnSpecNames($form))->toBe([[$noise, '0', '0'], [$weight, '1', '1'], [$power, '2', '2']]);

    // a remove shifts the rows after it
    $form->rowAction('delete', 'specs', 0);
    expect(drawnSpecNames($form))->toBe([[$weight, '0', '0'], [$power, '1', '1']])
        ->and(array_column($form->get('children.specs'), 'name'))->toBe(['Weight', 'Power']);
});

it('adds and removes rows in the form, up to the most it takes, and saves them', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500']);
    $this->actingAs(rowsEditor());

    $form = specsEditForm($machine)
        ->rowAction('add', 'specs')
        ->assertSet('children.specs.1', ['id' => null, 'name' => '', 'value' => '', 'unit' => ''])
        ->set('children.specs.1.name', 'Weight')
        ->set('children.specs.1.value', '40')
        ->rowAction('delete', 'specs', 0)
        ->assertCount('children.specs', 1)
        ->call('save')
        ->assertHasNoErrors();

    $specs = storedSpecs($machine);
    expect($specs)->toHaveCount(1)
        ->and(array_slice($specs[0], 1))->toBe(['Weight', '40', null, 0])
        ->and($form->get('children.specs.0.id'))->toBe($specs[0][0]);

    $form->set('children.specs', array_fill(0, 100, ['id' => null, 'name' => 'A', 'value' => 'B']))
        ->rowAction('add', 'specs')
        ->assertCount('children.specs', 100)
        ->assertDontSeeHtml('data-test="has-many-specs-add"');

    // a row the field does not hold, a field that is not there: refused
    $form->rowAction('delete', 'specs', 100)->assertNotFound();
    specsEditForm($machine)->rowAction('add', 'nothing')->assertNotFound();
});

it('shows a sub-field\'s error at its row and saves nothing', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500']);
    $before = storedSpecs($machine);
    $this->actingAs(rowsEditor());

    specsEditForm($machine)
        ->set('data.name', 'Big press')
        ->rowAction('add', 'specs')
        ->set('children.specs.1.name', 'Weight')
        ->call('save')
        ->assertHasErrors('children.specs.1.value')
        ->assertSee('The Value field is required.');

    expect(storedSpecs($machine))->toBe($before)
        ->and($machine->fresh()?->name)->toBe('Press');
});

it('refuses a row carrying the id of another machine\'s spec and leaves that spec alone', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500']);
    $other = machineWithSpecs('Lathe', ['Speed' => '30']);
    $theirs = storedSpecs($other);

    expect(specsSaveErrors([['id' => $theirs[0][0], 'name' => 'Stolen', 'value' => 'x']], $machine))->toHaveKey('children.specs.0.id')
        ->and(specsSaveErrors([['id' => $theirs[0][0], 'name' => 'Stolen', 'value' => 'x']]))->toHaveKey('children.specs.0.id')
        ->and(specsSaveErrors([['id' => 999_999, 'name' => 'Ghost', 'value' => 'x']], $machine))->toHaveKey('children.specs.0.id')
        ->and(storedSpecs($other))->toBe($theirs)
        ->and(Machine::query()->count())->toBe(2);

    $mine = storedSpecs($machine)[0][0];
    expect(specsSaveErrors([
        ['id' => $mine, 'name' => 'Power', 'value' => '1'],
        ['id' => $mine, 'name' => 'Power', 'value' => '2'],
    ], $machine))->toHaveKey('children.specs.1.id');
});

it('ignores whatever a row holds besides its id and its sub-fields', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500']);
    $other = machineWithSpecs('Lathe', []);

    saveMachineWithSpecs(['name' => 'Press'], [
        ['name' => 'Weight', 'value' => '40', 'machine_id' => $other->id, 'position' => 9, 'nope' => 'x'],
    ], $machine);

    $spec = MachineSpec::query()->sole();

    expect($spec->machine_id)->toBe($machine->id)
        ->and($spec->position)->toBe(0)
        ->and($spec->getAttributes())->not->toHaveKey('nope');
});

it('refuses more rows than the field takes', function () {
    $rows = array_fill(0, 101, ['name' => 'A', 'value' => 'B']);

    expect(specsSaveErrors($rows))->toHaveKey('children.specs')
        ->and(specsSaveErrors(array_slice($rows, 0, 100)))->toBe([])
        ->and(MachineSpec::query()->count())->toBe(100);
});

it('rolls the whole save back when a row fails to be written', function () {
    $resource = registerMachinesWithRows('machines', Repeater::make('specs')->relationship()->schema([
        TextInput::make('name')->required(), TextInput::make('value'),
    ])->orderColumn('position'));
    $machine = machineWithSpecs('Press', ['Power' => '1500']);
    $before = storedSpecs($machine);

    // `value` is not null in the table: the second row breaks the insert after the first row was updated.
    expect(fn () => saveMachineWithSpecs(['name' => 'Big press'], [
        ['id' => $before[0][0], 'name' => 'Power', 'value' => '9'],
        ['name' => 'Weight', 'value' => null],
    ], $machine, $resource))->toThrow(QueryException::class);

    expect(storedSpecs($machine))->toBe($before)
        ->and($machine->fresh()?->name)->toBe('Press');
});

it('deletes the rows with their machine from the list', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500', 'Weight' => '40']);
    $kept = machineWithSpecs('Lathe', ['Speed' => '30']);
    $this->actingAs(rowsEditor());

    Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])
        ->callAction('delete', record: $machine->id)
        ->assertHasNoErrors();

    expect(Machine::query()->find($machine->id))->toBeNull()
        ->and(MachineSpec::query()->where('machine_id', $machine->id)->count())->toBe(0)
        ->and(storedSpecs($kept))->toHaveCount(1);
});

it('draws the rows read-only and refuses row changes for a user who may only view', function () {
    $machine = machineWithSpecs('Press', ['Power' => '1500']);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'machines.view'])->create());

    specsEditForm($machine)
        ->assertDontSeeHtml('data-test="has-many-specs-add"')
        ->assertDontSeeHtml('data-test="has-many-specs-handle-0"')
        ->assertDontSeeHtml('data-test="has-many-specs-remove-0"')
        ->assertCount('children.specs', 1);

    // a read-only form's relationship Repeater has no row actions
    specsEditForm($machine)->rowAction('add', 'specs')->assertNotFound();
    specsEditForm($machine)->rowAction('delete', 'specs', 0)->assertNotFound();
    specsEditForm($machine)->rowAction('reorder', 'specs', 0, ['position' => 0])->assertNotFound();
});

it('holds a site\'s own kind of field, on a line of its own', function () {
    $own = new class('sizes') extends Field
    {
        public function rulesAt(string $attribute): array
        {
            return [$attribute => ['array'], "{$attribute}.*" => ['integer']];
        }

        public function toStorage(mixed $formValue): mixed
        {
            return array_map(intval(...), (array) $formValue);
        }

        public function view(): string
        {
            return 'site.fields.sizes';
        }
    };
    $rows = Repeater::make('specs')->relationship()->schema([TextInput::make('name'), $own]);

    expect($rows->problemWithSubFields())->toBeNull()
        ->and($rows->rulesAt('children.specs'))->toHaveKey('children.specs.*.sizes.*')
        ->and($rows->takesOwnLine($own))->toBeTrue()
        ->and($rows->takesOwnLine($rows->subFields[0]))->toBeFalse();
});

it('refuses a sub-field kind a row may not hold, a twice-declared name and the names Hata sets, without a query', function (array $fields, string $message) {
    DB::enableQueryLog();

    expect(fn () => registerMachinesWithRows('bad-rows', Repeater::make('specs')->relationship()->schema($fields)->orderColumn('position')))
        ->toThrow(ResourceRegistrationException::class, $message)
        ->and(DB::getQueryLog())->toBe([]);
})->with([
    'a media file' => [[TextInput::make('name'), MediaFile::make('photo_id')], 'The sub-field [photo_id] is a MediaFile'],
    'rich text' => [[RichEditor::make('body')], 'The sub-field [body] is a RichEditor'],
    'a nested has-many' => [[Repeater::make('parts')->relationship()], 'The sub-field [parts] is a HasMany'],
    'twice' => [[TextInput::make('name'), TextInput::make('name')], 'The sub-field [name] is declared twice'],
    'the id' => [[TextInput::make('id')], 'The sub-field [id] is named id'],
    'the order column' => [[TextInput::make('position')], 'The sub-field [position] is named like the order column'],
]);

it('reads no relation when the resource is registered, and names a missing one when the form is used', function () {
    DB::enableQueryLog();
    $resource = registerMachinesWithRows('ghost-rows', Repeater::make('nothing')->relationship()->schema([TextInput::make('name')]));

    expect(DB::getQueryLog())->toBe([])
        ->and(fn () => ResourceForm::for($resource)->fillChildren(Machine::query()->forceCreate(['name' => 'Press'])))
        ->toThrow(InvalidArgumentException::class, 'has no hasMany relation [nothing]');
});

it('asks for the fewest rows, set before or after relationship()', function (Closure $rows) {
    $resource = registerMachinesWithRows('machines', $rows());
    $machine = machineWithSpecs('Press', ['Power' => '1500']);
    $save = fn (array $children, ?Machine $record = null) => app(SaveRecord::class)->handle(rowsEditor(), $resource, $record, ['name' => 'Lathe'], null, $children);
    $errors = function (Closure $save): array {
        try {
            $save();
        } catch (ValidationException $exception) {
            return array_keys($exception->errors());
        }

        return [];
    };

    expect($errors(fn () => $save(['specs' => []])))->toBe(['children.specs'])
        // a new record from code that says nothing of its rows
        ->and($errors(fn () => $save([])))->toBe(['children.specs'])
        ->and($errors(fn () => $save(['specs' => []], $machine)))->toBe(['children.specs'])
        ->and(Machine::query()->count())->toBe(1)
        ->and(storedSpecs($machine))->toHaveCount(1)
        // a saved record keeps the rows a save does not name
        ->and($errors(fn () => $save([], $machine)))->toBe([])
        ->and($errors(fn () => $save(['specs' => [['name' => 'Power', 'value' => '9']]])))->toBe([]);
})->with([
    'before' => [fn () => Repeater::make('specs')->minItems(1)->relationship()->schema([TextInput::make('name')->required(), TextInput::make('value')])->orderColumn('position')],
    'after' => [fn () => Repeater::make('specs')->relationship()->minItems(1)->schema([TextInput::make('name')->required(), TextInput::make('value')])->orderColumn('position')],
]);
