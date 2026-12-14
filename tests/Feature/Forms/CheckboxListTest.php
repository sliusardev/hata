<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Tag;

beforeEach(function () {
    seedRolesAndPermissions();
    CheckboxListPage::$fields = [];
    CheckboxListPage::$filled = null;
});

/**
 * Registers a resource of machines (`tagged-machines` unless named) whose form holds the given fields, and signs in a
 * user who may create, view and edit it.
 *
 * @param  list<mixed>  $form
 */
function taggedMachines(array $form, string $key = 'tagged-machines'): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $declared = [];

        public string $name = '';

        public ?Closure $onSaving = null;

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
    $resource->name = $key;
    app(Resources::class)->register($resource);

    test()->actingAs(User::factory()->withPermissions(['admin.access', "{$key}.create", "{$key}.view", "{$key}.edit"])->create());

    return $resource;
}

/**
 * Tags by name, ids keyed by name.
 *
 * @param  list<string>  $names
 * @return array<string, int>
 */
function tags(array $names): array
{
    DB::table('fixture_tags')->insert(array_map(fn (string $name): array => ['name' => $name], $names));

    return Tag::query()->whereIn('name', $names)->pluck('id', 'name')->map(fn (mixed $id): int => (int) $id)->all();
}

/**
 * The machine's tag ids, sorted.
 *
 * @return list<int>
 */
function machineTagIds(Machine $machine): array
{
    return DB::table('fixture_machine_tag')->where('machine_id', $machine->id)->orderBy('tag_id')->pluck('tag_id')->map(fn (mixed $id): int => (int) $id)->all();
}

/**
 * A page with a form of the fields in `$fields`, keeping what `getState()` gave in `$stored`.
 */
class CheckboxListPage extends Page
{
    /** @var list<mixed> */
    public static array $fields = [];

    /** @var array<string, mixed>|null */
    public ?array $stored = null;

    /**
     * What the page fills its form with when it opens, if anything.
     *
     * @var array<string, mixed>|null
     */
    public static ?array $filled = null;

    public function mount(): void
    {
        if (self::$filled !== null) {
            $this->form->fill(self::$filled);
        }
    }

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

it('stores the checked options of a page form as a list, and refuses a value that is no option', function () {
    CheckboxListPage::$fields = [CheckboxList::make('colors')->options(['red' => 'Red', 'green' => 'Green', 'blue' => 'Blue'])->required()];
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    $page = Livewire::test(CheckboxListPage::class)
        ->assertSet('data.colors', [])
        ->call('save')
        ->assertHasErrors(['data.colors' => 'required'])
        ->set('data.colors', ['blue', 'red'])
        ->call('save')
        ->assertHasNoErrors();

    expect($page->get('stored'))->toBe(['colors' => ['blue', 'red']]);

    $page->set('data.colors', ['red', 'black'])->call('save')->assertHasErrors(['data.colors.1']);
});

it('draws a checkbox per option with its description, a disabled option, columns, "Select all" and "Clear all"', function () {
    CheckboxListPage::$fields = [
        CheckboxList::make('colors')
            ->options(fn (): array => ['red' => 'Red', 'green' => 'Green', 'blue' => 'Blue'])
            ->descriptions(['green' => 'Out of stock'])
            ->disableOptionWhen(fn (string $value): bool => $value === 'green')
            ->columns(['sm' => 2, 'xl' => 3])
            ->bulkToggleable(),
    ];
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    $html = Livewire::test(CheckboxListPage::class)->html();

    expect($html)->toContain('data-test="checkbox-list"')
        ->toContain('data-test="checkbox-list-all"')
        ->toContain('data-test="checkbox-list-none"')
        ->toContain(__('hata::forms.checkbox_list.all'))
        ->toContain(__('hata::forms.checkbox_list.none'))
        ->toContain('sm:grid-cols-2')
        ->toContain('xl:grid-cols-3')
        ->toContain('Out of stock')
        ->toMatch('~<ui-checkbox[^>]*value="green"[^>]*disabled~')
        ->not->toMatch('~<ui-checkbox[^>]*value="red"[^>]*disabled~');
});

it('keeps a disabled option of a page form as it was filled, whatever a forged request sends', function () {
    CheckboxListPage::$fields = [
        CheckboxList::make('colors')
            ->options(['red' => 'Red', 'green' => 'Green', 'blue' => 'Blue'])
            ->disableOptionWhen(fn (string $value, string $label): bool => in_array($label, ['Green', 'Blue'], true)),
    ];
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    CheckboxListPage::$filled = ['colors' => ['green']];
    $page = Livewire::test(CheckboxListPage::class)->assertSet('data.colors', ['green']);
    CheckboxListPage::$filled = null;

    // unchecking the disabled stored green and checking the disabled blue change nothing
    $page->set('data.colors', ['red', 'blue'])->call('save')->assertHasNoErrors();
    expect($page->get('stored'))->toBe(['colors' => ['red', 'green']]);

    // the kept state is out of the browser's reach
    expect(fn () => $page->set('formStored', ['colors' => ['blue']]))->toThrow(CannotUpdateLockedPropertyException::class);

    // a form filled with nothing never gets a disabled option
    $fresh = Livewire::test(CheckboxListPage::class)->set('data.colors', ['blue', 'red'])->call('save');
    expect($fresh->get('stored'))->toBe(['colors' => ['red']]);
});

it('keeps a disabled fixed option of a resource\'s form as stored, whatever a forged request sends', function () {
    taggedMachines([
        TextInput::make('name')->required(),
        CheckboxList::make('gallery')->options(['1' => 'One', '2' => 'Two', '3' => 'Three'])->disableOptionWhen(fn (string $value): bool => $value !== '1'),
    ]);
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'gallery' => ['2']]);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'tagged-machines', 'record' => $machine->id])
        ->assertSet('data.gallery', ['2'])
        ->set('data.gallery', ['1', '3'])
        ->call('save')
        ->assertHasNoErrors();

    expect($machine->fresh()->gallery)->toBe(['1', '2']);

    // a new record never gets a disabled option
    Livewire::test('hata::admin.resources.create', ['resource' => 'tagged-machines'])
        ->set('data.name', 'Lathe')
        ->set('data.gallery', ['1', '2'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Machine::query()->where('name', 'Lathe')->first()?->gallery)->toBe(['1']);
});

it('keeps a disabled related option as stored when a forged request is sent to the edit page', function () {
    $ids = tags(['Heavy', 'Locked']);
    taggedMachines([
        TextInput::make('name')->required(),
        CheckboxList::make('tags')->relationship()->disableOptionWhen(fn (string $value): bool => $value === (string) $ids['Locked']),
    ]);
    $machine = Machine::query()->forceCreate(['name' => 'Press']);
    $machine->tags()->sync([$ids['Locked']]);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'tagged-machines', 'record' => $machine->id])
        ->set('data.tags', [(string) $ids['Heavy']])
        ->call('save')
        ->assertHasNoErrors();

    expect(machineTagIds($machine))->toBe([$ids['Heavy'], $ids['Locked']]);
});

it('checks and clears only the options that are not disabled, per group', function () {
    CheckboxListPage::$fields = [
        CheckboxList::make('colors')
            ->options(['Warm' => ['red' => 'Red', 'orange' => 'Orange'], 'Cold' => ['blue' => 'Blue', 'cyan' => 'Cyan']])
            ->disableOptionWhen(fn (string $value): bool => in_array($value, ['orange', 'cyan'], true))
            ->bulkToggleable(),
    ];
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    $page = Livewire::test(CheckboxListPage::class);

    expect($page->html())->toContain('Warm')->toContain('Cold')
        ->toContain('data-test="checkbox-list-all-0"')->toContain('data-test="checkbox-list-none-1"');

    $page->set('data.colors', ['cyan'])
        ->call('toggleCheckboxListOptions', 'colors', true, 0)
        ->assertSet('data.colors', ['cyan', 'red'])
        ->call('toggleCheckboxListOptions', 'colors', true)
        ->assertSet('data.colors', ['cyan', 'red', 'blue'])
        ->call('toggleCheckboxListOptions', 'colors', false, 1)
        ->assertSet('data.colors', ['cyan', 'red'])
        ->call('toggleCheckboxListOptions', 'colors', false)
        ->assertSet('data.colors', ['cyan']);
});

it('refuses more values than there are options', function () {
    $field = CheckboxList::make('colors')->options(['red' => 'Red', 'green' => 'Green']);
    [$list] = $field->optionRules();
    $failed = null;

    $list('data.colors', ['red', 'green', 'red'], function (string $message) use (&$failed): void {
        $failed = $message;
    });

    expect($failed)->toBe(__('validation.max.array', ['max' => 2]));
});

it('refuses a relationship CheckboxList outside a resource, in rows, shared or searched', function () {
    $relationship = fn () => CheckboxList::make('tags')->relationship();

    expect($relationship()->problemIn(FormPlace::Page))->toContain('is a relationship field (CheckboxList)')
        ->and($relationship()->problemIn(FormPlace::ContentType))->toContain('is a relationship field (CheckboxList)')
        ->and($relationship()->problemIn(FormPlace::ThemeSettings))->toContain('is a relationship field (CheckboxList)')
        ->and($relationship()->problemIn(FormPlace::Resource))->toBeNull()
        ->and($relationship()->shared()->problemIn(FormPlace::Resource))->toContain('uses shared() on a relationship')
        ->and($relationship()->searchable()->problemIn(FormPlace::Resource))->toContain('uses searchable() on a relationship')
        ->and(CheckboxList::make('colors')->options(['a' => 'A'])->problemIn(FormPlace::ThemeSettings))->toBeNull()
        ->and(fn () => Repeater::make('rows')->schema([$relationship()]))->toThrow(InvalidArgumentException::class);
});

it('refuses columns outside the breakpoints or 1 to 12', function () {
    expect(fn () => CheckboxList::make('a')->columns(['huge' => 2]))->toThrow(InvalidArgumentException::class, 'breakpoint [huge]')
        ->and(fn () => CheckboxList::make('a')->columns(13))->toThrow(InvalidArgumentException::class, '[13] columns')
        ->and(CheckboxList::make('a')->columns(2)->gridClasses())->toBe('grid gap-x-6 gap-y-3 *:data-flux-field:mb-0! grid-cols-1 lg:grid-cols-2');
});

it('refuses a relationship that is not a belongsToMany of the model the first time the form is used', function () {
    $resource = taggedMachines([TextInput::make('name'), CheckboxList::make('maker')->relationship()]);

    expect(fn () => ResourceForm::for($resource)->fields())->toThrow(InvalidArgumentException::class, 'has no belongsToMany relation [maker]');
});

it('saves the checked related records on create, shows them on edit and syncs them', function () {
    $ids = tags(['Heavy', 'Electric', 'Outdoor']);
    taggedMachines([TextInput::make('name')->required(), CheckboxList::make('tags')->relationship()]);

    $create = Livewire::test('hata::admin.resources.create', ['resource' => 'tagged-machines']);

    expect($create->html())->toMatch('~Electric.*Heavy.*Outdoor~s');

    $create->set('data.name', 'Press')
        ->set('data.tags', [(string) $ids['Heavy'], (string) $ids['Outdoor']])
        ->call('save')
        ->assertHasNoErrors();

    $machine = Machine::query()->where('name', 'Press')->firstOrFail();

    expect(machineTagIds($machine))->toBe([$ids['Heavy'], $ids['Outdoor']]);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'tagged-machines', 'record' => $machine->id])
        ->assertSet('data.tags', [(string) $ids['Heavy'], (string) $ids['Outdoor']])
        ->set('data.tags', [(string) $ids['Electric']])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.tags', [(string) $ids['Electric']]);

    expect(machineTagIds($machine))->toBe([$ids['Electric']])
        ->and($machine->refresh()->getAttributes())->not->toHaveKey('tags');
});

it('refuses a key that is not one of the related records, and saves nothing', function () {
    $ids = tags(['Heavy']);
    taggedMachines([TextInput::make('name')->required(), CheckboxList::make('tags')->relationship('tags', 'name', fn ($query) => $query->where('name', '!=', 'Hidden'))]);
    $hidden = tags(['Hidden'])['Hidden'];

    Livewire::test('hata::admin.resources.create', ['resource' => 'tagged-machines'])
        ->assertDontSee('Hidden')
        ->set('data.name', 'Press')
        ->set('data.tags', [(string) $ids['Heavy'], (string) $hidden])
        ->call('save')
        ->assertHasErrors(['data.tags.1']);

    expect(Machine::query()->where('name', 'Press')->exists())->toBeFalse();
});

it('keeps a disabled option as stored, whatever the request sends', function () {
    $ids = tags(['Heavy', 'Locked on', 'Locked off']);
    $locked = [(string) $ids['Locked on'], (string) $ids['Locked off']];
    $resource = taggedMachines([
        TextInput::make('name')->required(),
        CheckboxList::make('tags')->relationship()->disableOptionWhen(fn (string $value): bool => in_array($value, $locked, true)),
    ]);
    $machine = Machine::query()->forceCreate(['name' => 'Press']);
    $machine->tags()->sync([$ids['Locked on']]);

    // Unchecking a disabled stored option and checking a disabled unstored one change nothing.
    app(SaveRecord::class)->handle(auth()->user(), $resource, $machine, ['name' => 'Press', 'tags' => [(string) $ids['Heavy'], (string) $ids['Locked off']]]);

    expect(machineTagIds($machine))->toBe([$ids['Heavy'], $ids['Locked on']]);

    // A new record cannot take a disabled option.
    $new = app(SaveRecord::class)->handle(auth()->user(), $resource, null, ['name' => 'Lathe', 'tags' => [(string) $ids['Locked on']]]);

    expect(machineTagIds($new))->toBe([]);
});

it('draws the disabled option by its own key when the related keys do not start at zero', function () {
    // Keys far from 0..n: drawing them as a renumbered list would disable the wrong option.
    DB::table('fixture_tags')->insert([['id' => 50, 'name' => 'Open'], ['id' => 70, 'name' => 'Locked']]);
    taggedMachines([
        TextInput::make('name')->required(),
        CheckboxList::make('tags')->relationship()->disableOptionWhen(fn (string $value): bool => $value === '70'),
    ]);

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'tagged-machines'])->html();

    expect(preg_match('/<ui-checkbox[^>]*value="70"[^>]*disabled/', $html))->toBe(1)
        ->and(preg_match('/<ui-checkbox[^>]*value="50"[^>]*disabled/', $html))->toBe(0);
});

it('leaves the relation alone when the field is disabled or the data does not hold it', function () {
    $ids = tags(['Heavy', 'Electric']);
    $resource = taggedMachines([TextInput::make('name')->required(), CheckboxList::make('tags')->relationship()->disabled()]);
    $machine = Machine::query()->forceCreate(['name' => 'Press']);
    $machine->tags()->sync([$ids['Heavy']]);

    app(SaveRecord::class)->handle(auth()->user(), $resource, $machine, ['name' => 'Press 2', 'tags' => [(string) $ids['Electric']]]);

    expect(machineTagIds($machine))->toBe([$ids['Heavy']]);

    $open = taggedMachines([TextInput::make('name')->required(), CheckboxList::make('tags')->relationship()], 'open-machines');
    app(SaveRecord::class)->handle(auth()->user(), $open, $machine, ['name' => 'Press 3']);

    expect(machineTagIds($machine))->toBe([$ids['Heavy']]);
});

it('hands the checked keys to saveRelationshipsUsing instead of syncing', function () {
    $ids = tags(['Heavy', 'Electric']);
    $seen = null;
    $resource = taggedMachines([
        TextInput::make('name')->required(),
        CheckboxList::make('tags')->relationship()->saveRelationshipsUsing(function (Model $record, array $state) use (&$seen): void {
            $seen = [$record->exists, $state, DB::transactionLevel() > 0];
        }),
    ]);

    app(SaveRecord::class)->handle(auth()->user(), $resource, null, ['name' => 'Press', 'tags' => [(string) $ids['Electric'], (string) $ids['Heavy']]]);

    expect($seen)->toBe([true, [$ids['Electric'], $ids['Heavy']], true])
        ->and(DB::table('fixture_machine_tag')->count())->toBe(0);
});

it('rolls the save back and shows a refusal of saveRelationshipsUsing under the field', function () {
    $ids = tags(['Heavy']);
    taggedMachines([
        TextInput::make('name')->required(),
        CheckboxList::make('tags')->relationship()->saveRelationshipsUsing(function (): void {
            throw ProtectedActionException::because('You may not tag it.', field: 'tags');
        }),
    ]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'tagged-machines'])
        ->set('data.name', 'Press')
        ->set('data.tags', [(string) $ids['Heavy']])
        ->call('save')
        ->assertHasErrors(['data.tags'])
        ->assertNoRedirect();

    expect(Machine::query()->where('name', 'Press')->exists())->toBeFalse();
});

it('opens the edit form with one query for the options and one for the stored keys', function () {
    $ids = tags(array_map(fn (int $n): string => "Tag {$n}", range(1, 30)));
    taggedMachines([TextInput::make('name')->required(), CheckboxList::make('tags')->relationship()]);
    $machine = Machine::query()->forceCreate(['name' => 'Press']);
    $machine->tags()->sync(array_slice(array_values($ids), 0, 10));

    DB::enableQueryLog();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'tagged-machines', 'record' => $machine->id]);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->filter(fn (string $sql): bool => str_contains($sql, 'fixture_tags') || str_contains($sql, 'fixture_machine_tag'))->count())->toBe(2);
});

it('reads the related keys from a loaded relation without a query', function () {
    $ids = tags(['Heavy']);
    $machine = Machine::query()->forceCreate(['name' => 'Press']);
    $machine->tags()->sync([$ids['Heavy']]);
    $machine = Machine::query()->with('tags')->findOrFail($machine->id);
    $form = Form::make([CheckboxList::make('tags')->options(['x' => 'X'])]);
    $field = CheckboxList::make('tags')->relationship();

    DB::enableQueryLog();
    $keys = $field->relatedKeys($machine);
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($keys)->toBe([(string) $ids['Heavy']])
        ->and($count)->toBe(0)
        ->and($form->stateFor(['tags' => ['x', 'y']]))->toBe(['tags' => ['x', 'y']]);
});

it('gives the option closures the form\'s record and context', function () {
    $seen = [];
    $field = CheckboxList::make('colors')->options(function (?Model $record, ?FormContext $context, string $operation) use (&$seen): array {
        $seen[] = [$record?->getKey(), $context?->target, $operation];

        return ['a' => 'A'];
    });
    $machine = Machine::query()->forceCreate(['name' => 'Press']);

    $field->getOptions($machine, new FormContext('pages.company', null, null, false));
    $field->getOptions(null, null);

    expect($seen)->toBe([[$machine->id, 'pages.company', 'edit'], [null, null, 'create']]);
});

it('throws ValidationException from SaveRecord for a forged value', function () {
    tags(['Heavy']);
    $resource = taggedMachines([TextInput::make('name')->required(), CheckboxList::make('tags')->relationship()]);

    expect(fn () => app(SaveRecord::class)->handle(auth()->user(), $resource, null, ['name' => 'Press', 'tags' => ['999999']]))
        ->toThrow(ValidationException::class);
});

it('draws no visible label with label(false), the field\'s label going to screen readers', function () {
    tags(['Heavy']);
    taggedMachines([TextInput::make('name')->required(), CheckboxList::make('tags')->relationship()->label(false)]);

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'tagged-machines'])->html();

    expect(preg_match('/<ui-checkbox-group[^>]*\saria-label="[^"]+"/', $html))->toBe(1)
        ->and(preg_match('/<ui-checkbox-group[^>]*\slabel="/', $html))->toBe(0);
});

it('draws a text input without a visible label with label(false)', function () {
    taggedMachines([TextInput::make('name')->label(false)->required()]);

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'tagged-machines'])->html();

    expect($html)->toMatch('/<input[^>]*aria-label="[^"]+"[^>]*wire:model="data\.name"|<input[^>]*wire:model="data\.name"[^>]*aria-label="[^"]+"/')
        ->and(preg_match('/<label[^>]*>\s*[^<]*\s*<\/label>\s*(<[^>]+>\s*)*<input[^>]*wire:model="data\.name"/', $html))->toBe(0);
});
