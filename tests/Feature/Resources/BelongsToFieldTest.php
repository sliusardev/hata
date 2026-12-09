<?php

use App\Models\User;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo as BelongsToRelation;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * A maker with its search index filled, as a save through its resource would.
 *
 * @param  array<string, mixed>  $attributes
 */
function belongsToMaker(string $name, array $attributes = []): Maker
{
    $maker = new Maker;
    $maker->forceFill(['name' => $name, 'search_index' => mb_strtolower($name), ...$attributes])->save();

    return $maker;
}

/**
 * Inserts makers in one query, each with its search index; returns their ids by name.
 *
 * @param  list<string>  $names
 * @return array<string, int>
 */
function belongsToMakers(array $names, ?string $country = null): array
{
    DB::table('fixture_makers')->insert(array_map(fn (string $name): array => [
        'name' => $name,
        'country' => $country,
        'search_index' => mb_strtolower($name),
    ], $names));

    return Maker::query()->whereIn('name', $names)->pluck('id', 'name')->map(fn (mixed $id): int => (int) $id)->all();
}

function belongsToSuperAdmin(): User
{
    $user = User::factory()->withRole('super-admin')->create();
    test()->actingAs($user);

    return $user;
}

/**
 * Registers, under the key `german-machines`, a resource over the machines whose maker is chosen among the German
 * makers (`scope()`), never one named "Hidden" (`scopeFor()`).
 */
function registerGermanMachines(bool $required = false): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public bool $required = false;

        public function key(): string
        {
            return 'german-machines';
        }

        public function form(): array
        {
            $maker = Select::make('maker_id')->relationship('maker', 'name')->modifyQueryUsing(fn (Builder $query) => $query->where('country', 'DE'));

            return [TextInput::make('name')->required(), $this->required ? $maker->required() : $maker];
        }

        public function table(): array
        {
            return [];
        }

        public function scopeFor(Builder $query, ?Model $record): Builder
        {
            return $query->where('name', '!=', 'Hidden');
        }
    };

    $resource->required = $required;
    app(Resources::class)->register($resource);

    return $resource;
}

function belongsToCreateForm(string $resource = 'machines'): Testable
{
    return Livewire::test('hata::admin.resources.create', ['resource' => $resource]);
}

it('draws a select of the makers ordered by name, with an empty choice while the field is nullable', function () {
    belongsToSuperAdmin();
    $makita = belongsToMaker('Makita');
    $bosch = belongsToMaker('Bosch');

    belongsToCreateForm()
        ->assertSeeHtml('data-test="belongs-to-select"')
        ->assertSeeInOrder(['Maker', '— None —', 'Bosch', 'Makita'])
        ->assertSeeHtml('value="'.$bosch->id.'"')
        ->assertSeeHtml('value="'.$makita->id.'"')
        ->assertDontSeeHtml('data-test="belongs-to-trigger"');

    registerGermanMachines(required: true);

    belongsToCreateForm('german-machines')
        ->assertSee('Choose…')
        ->assertDontSee('— None —');
});

it('saves the chosen maker into the foreign key, and clears it', function () {
    belongsToSuperAdmin();
    $maker = belongsToMaker('Bosch');

    belongsToCreateForm()
        ->set('data.name', 'Drill')
        ->set('data.maker_id', (string) $maker->id)
        ->call('save')
        ->assertHasNoErrors();

    $machine = Machine::query()->where('name', 'Drill')->firstOrFail();

    expect($machine->maker_id)->toBe($maker->id);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id])
        ->assertSet('data.maker_id', (string) $maker->id)
        ->set('data.maker_id', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($machine->fresh()?->maker_id)->toBeNull();
});

it('refuses a maker outside the scope, a deleted one and a forged value, and saves nothing', function (string $case) {
    belongsToSuperAdmin();
    registerGermanMachines();
    $french = belongsToMaker('Renault', ['country' => 'FR']);
    $hidden = belongsToMaker('Hidden', ['country' => 'DE']);
    $deleted = belongsToMaker('Gone', ['country' => 'DE']);
    $deleted->delete();

    $value = match ($case) {
        'outside scope()' => (string) $french->id,
        'outside scopeFor()' => (string) $hidden->id,
        'deleted' => (string) $deleted->id,
        'not a key' => 'abc',
    };

    belongsToCreateForm('german-machines')
        ->set('data.name', 'Drill')
        ->set('data.maker_id', $value)
        ->call('save')
        ->assertHasErrors(['data.maker_id']);

    expect(Machine::query()->count())->toBe(0);
})->with(['outside scope()', 'outside scopeFor()', 'deleted', 'not a key']);

it('searches in a dialog when there are more makers than a select holds', function () {
    belongsToSuperAdmin();
    registerGermanMachines();

    $names = [];

    for ($i = 1; $i <= 30; $i++) {
        $names[] = sprintf('Сімка %02d', $i);
    }

    for ($i = 1; $i <= BelongsToSelect::SELECT_LIMIT + 1 - 30; $i++) {
        $names[] = sprintf('Maker %03d', $i);
    }

    $german = belongsToMakers($names, 'DE');
    $french = belongsToMakers(['Сімка Франція'], 'FR');
    $hidden = belongsToMaker('Hidden', ['country' => 'DE', 'search_index' => 'сімка hidden']);

    $component = belongsToCreateForm('german-machines')
        ->assertSeeHtml('data-test="belongs-to-trigger"')
        ->assertSeeHtml('data-test="belongs-to-dialog"')
        ->assertDontSeeHtml('data-test="belongs-to-select"');

    $component->call('searchRelated', 'maker', 'сім');
    $found = $component->effects['returns'][0];

    // Renderless: a keystroke in the dialog answers with the results only, never the whole form.
    expect($component->effects)->not->toHaveKey('html')
        ->and($found)->toHaveCount(BelongsToSelect::SEARCH_LIMIT)
        ->and(array_column($found, 'label'))->toBe(array_slice(array_filter($names, fn (string $name): bool => str_starts_with($name, 'Сімка')), 0, 20))
        ->and(array_intersect(array_column($found, 'id'), [...array_values($french), $hidden->id]))->toBe([]);

    expect($component->call('searchRelated', 'maker', 'франція')->effects['returns'][0])->toBe([])
        ->and($component->call('searchRelated', 'unknown', 'сім')->effects['returns'][0])->toBe([]);

    $chosen = $german['Сімка 07'];
    $machine = new Machine;
    $machine->forceFill(['name' => 'Drill', 'maker_id' => $chosen])->save();

    Livewire::test('hata::admin.resources.edit', ['resource' => 'german-machines', 'record' => $machine->id])
        ->assertSeeHtml('data-test="belongs-to-chosen">Сімка 07</span>');
});

/**
 * The queries a Livewire update runs that read a belongs-to field's choices (`limit 201`) or its chosen record's name.
 *
 * @return array{options: int, label: int}
 */
function belongsToQueriesOf(Closure $update): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $update();
    $sql = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return [
        'options' => count(array_filter($sql, fn (string $query): bool => str_contains($query, 'limit 201'))),
        'label' => count(array_filter($sql, fn (string $query): bool => str_contains($query, 'choice_label') && ! str_contains($query, 'limit 201'))),
    ];
}

it('decides select or dialog once when the page opens, so a later render of a dialog never reads the choices', function () {
    belongsToSuperAdmin();
    registerGermanMachines();
    $german = belongsToMakers(array_map(fn (int $i): string => sprintf('Maker %03d', $i), range(1, BelongsToSelect::SELECT_LIMIT + 1)), 'DE');
    $machine = new Machine;
    $machine->forceFill(['name' => 'Drill', 'maker_id' => $german['Maker 007']])->save();

    $component = Livewire::test('hata::admin.resources.edit', ['resource' => 'german-machines', 'record' => $machine->id])
        ->assertSet('relatedSearch', ['maker_id' => true])
        ->assertSeeHtml('data-test="belongs-to-chosen">Maker 007</span>');

    // A failed save and a successful one re-render the form: the chosen maker's name only, never the 201 choices.
    $component->set('data.name', '');
    expect(belongsToQueriesOf(fn () => $component->call('save')->assertHasErrors(['data.name'])))
        ->toBe(['options' => 0, 'label' => 1]);

    $component->set('data.name', 'Saw');
    expect(belongsToQueriesOf(fn () => $component->call('save')->assertHasNoErrors()))
        ->toBe(['options' => 0, 'label' => 1]);

    // Fewer makers than a select holds: the select reads its choices once per render, the page's first included.
    Maker::query()->where('name', '>', 'Maker 150')->delete();

    $select = null;
    expect(belongsToQueriesOf(function () use (&$select, $machine) {
        $select = Livewire::test('hata::admin.resources.edit', ['resource' => 'german-machines', 'record' => $machine->id]);
    }))->toBe(['options' => 1, 'label' => 0]);

    $select->assertSet('relatedSearch', ['maker_id' => false])->assertSeeHtml('data-test="belongs-to-select"');

    $select->set('data.name', '');
    expect(belongsToQueriesOf(fn () => $select->call('save')->assertHasErrors(['data.name'])))
        ->toBe(['options' => 1, 'label' => 0]);

    // The decision is the server's: the browser cannot turn a select into a dialog.
    expect(fn () => $select->set('relatedSearch', ['maker_id' => true]))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('opens the create page with the maker from the address, and ignores one outside the scope', function () {
    belongsToSuperAdmin();
    registerGermanMachines();
    $german = belongsToMaker('Siemens', ['country' => 'DE']);
    $french = belongsToMaker('Renault', ['country' => 'FR']);

    Livewire::withQueryParams(['maker_id' => (string) $german->id])->test('hata::admin.resources.create', ['resource' => 'german-machines'])
        ->assertSet('data.maker_id', (string) $german->id);

    Livewire::withQueryParams(['maker_id' => (string) $french->id])->test('hata::admin.resources.create', ['resource' => 'german-machines'])
        ->assertSet('data.maker_id', '');

    Livewire::withQueryParams(['maker_id' => 'x'])->test('hata::admin.resources.create', ['resource' => 'german-machines'])
        ->assertSet('data.maker_id', '');

    $this->get(route('admin.resources.create', ['resource' => 'machines']).'?maker_id='.$french->id)
        ->assertOk()
        ->assertSeeHtml('&quot;maker_id&quot;:&quot;'.$french->id.'&quot;');
});

it('never offers a record as its own parent, nor accepts it', function () {
    belongsToSuperAdmin();
    $group = belongsToMaker('Stanley');
    $brand = belongsToMaker('DeWalt', ['parent_id' => $group->id]);

    $form = Livewire::test('hata::admin.resources.edit', ['resource' => 'makers', 'record' => $brand->id])
        ->assertSet('data.parent_id', (string) $group->id)
        ->assertSeeHtml('value="'.$group->id.'"')
        ->assertDontSeeHtml('value="'.$brand->id.'"');

    $form->set('data.parent_id', (string) $brand->id)
        ->call('save')
        ->assertHasErrors(['data.parent_id']);

    expect($brand->fresh()?->parent_id)->toBe($group->id);
});

it('labels the field by its relation and keys its value by the foreign key', function () {
    $form = ResourceForm::for(app(Resources::class)->get('machines'));
    $field = $form->belongsTo('maker');

    expect($field)->toBeInstanceOf(BelongsToSelect::class)
        ->and($field?->name)->toBe('maker_id')
        ->and($form->field('maker_id'))->toBe($field)
        ->and($form->labelFor($field))->toBe('Maker')
        ->and($form->rules(null))->toHaveKey('data.maker_id')
        ->and($form->stateFor(null))->toMatchArray(['maker_id' => ''])
        ->and(collect($form->declared())->pluck('name')->all())->toContain('maker_id');
});

it('reads no relation and runs no query when the resource registers', function () {
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'lazy-machines';
        }

        public function form(): array
        {
            return [TextInput::make('name'), Select::make('nothing_id')->relationship('nothing')];
        }

        public function table(): array
        {
            return [];
        }
    };

    DB::enableQueryLog();
    app(Resources::class)->register($resource);

    expect(DB::getQueryLog())->toBe([])
        ->and(fn () => ResourceForm::for($resource)->fields())->toThrow(InvalidArgumentException::class, 'has no belongsTo relation [nothing]');
});

it('reads the choices in one query of at most 201 rows, the key and the display column', function () {
    belongsToMakers(array_map(fn (int $i): string => "Maker {$i}", range(1, 205)));
    $resource = app(Resources::class)->get('machines');
    $field = ResourceForm::for($resource)->belongsTo('maker');

    DB::enableQueryLog();
    $options = $field?->options($resource, null) ?? [];
    $queries = DB::getQueryLog();

    expect($options)->toHaveCount(BelongsToSelect::SELECT_LIMIT + 1)
        ->and($queries)->toHaveCount(1)
        ->and($queries[0]['query'])->toContain('limit 201')
        ->and($queries[0]['query'])->not->toContain('*');
});

it('reads its own columns when a scope selects others, in the options, the search and the chosen label', function () {
    $bosch = belongsToMaker('Bosch', ['country' => 'DE']);
    belongsToMaker('Renault', ['country' => 'FR']);

    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'selecting-machines';
        }

        public function form(): array
        {
            return [Select::make('maker_id')->relationship('maker', 'name')->modifyQueryUsing(fn (Builder $query) => $query->select(['fixture_makers.id', 'fixture_makers.country'])->where('country', 'DE'))];
        }

        public function table(): array
        {
            return [];
        }
    };

    $field = ResourceForm::for($resource)->belongsTo('maker');

    expect($field?->options($resource, null))->toBe([$bosch->id => 'Bosch'])
        ->and($field?->search($resource, null, 'bos'))->toBe([$bosch->id => 'Bosch'])
        ->and($field?->chosenLabel($resource, null, $bosch->id))->toBe('Bosch');
});

it('matches a model without a search index by its display column, its wildcards taken as text', function () {
    belongsToMakers(['50% off', '500 off', 'a_b', 'axb', 'BOSCH']);

    $resource = new class extends Resource
    {
        public static string $model = BelongsToFieldPlainMachine::class;

        public function form(): array
        {
            return [Select::make('maker_id')->relationship('plainMaker', 'name')];
        }

        public function table(): array
        {
            return [];
        }
    };

    $field = ResourceForm::for($resource)->belongsTo('plainMaker');

    expect(array_values($field?->search($resource, null, '0%') ?? []))->toBe(['50% off'])
        ->and(array_values($field?->search($resource, null, 'a_') ?? []))->toBe(['a_b'])
        ->and(array_values($field?->search($resource, null, 'bosch') ?? []))->toBe(['BOSCH']);
});

/**
 * A machine whose maker is a model without the `Searchable` trait.
 */
class BelongsToFieldPlainMachine extends Machine
{
    /**
     * @return BelongsToRelation<BelongsToFieldPlainMaker, $this>
     */
    public function plainMaker(): BelongsToRelation
    {
        return $this->belongsTo(BelongsToFieldPlainMaker::class, 'maker_id');
    }
}

class BelongsToFieldPlainMaker extends Model
{
    protected $table = 'fixture_makers';
}
