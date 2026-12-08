<?php

use App\Models\User;
use Hata\Fields\Select;
use Hata\Fields\Text;
use Hata\Hata;
use Hata\Pages\Page;
use Hata\Resources\Resources;
use Hata\Resources\Tables\Column;
use Hata\Testing\AssertsListQueries;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    ColumnFormatTestPage::$columns = [];
    $user = User::factory()->withPermissions(['admin.access', 'machines.view'])->create();
    $this->actingAs($user);
});

/**
 * A machine saved with its search index filled from its stored values, as SaveRecord fills it.
 *
 * @param  array<string, mixed>  $attributes
 */
function columnFormatMachine(string $name, array $attributes = []): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, 'power' => 10, ...$attributes]);
    $machine->fillSearchIndex([$name, (string) ($attributes['model'] ?? '')]);
    $machine->save();

    return $machine;
}

/**
 * Puts a machines resource whose form has a `model` Select in the registry, and the given columns after the list's
 * first one, as a module would add them.
 *
 * @param  list<Column>  $columns
 */
function columnFormatResource(array $columns): void
{
    $resource = new class extends MachineResource
    {
        public function key(): string
        {
            return 'machines';
        }

        public function form(): array
        {
            return [
                Text::make('name')->required(),
                Select::make('model')->options(['in_work' => 'In work', 'done' => 'Finished', 'aa_first' => 'Zed', 'bb_second' => 'Alpha']),
            ];
        }
    };
    (fn () => $this->resources['machines'] = $resource)->call(app(Resources::class));

    foreach ($columns as $index => $column) {
        Hata::columns('resources.machines')->add($column->toTableColumn($resource, 11 + $index));
    }
}

/**
 * @param  array<string, string>  $query
 */
function columnFormatList(array $query = []): string
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => 'machines'])->html();
}

class ColumnFormatTestPage extends Page
{
    public static string $model = Machine::class;

    /** @var list<Column> */
    public static array $columns = [];

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return static::$columns;
    }
}

/**
 * @param  list<Column>  $columns
 */
function columnFormatPage(array $columns): string
{
    ColumnFormatTestPage::$columns = $columns;

    return Livewire::test(ColumnFormatTestPage::class)->html();
}

test('a column named like a Select of the resource\'s form shows its option labels, in a badge or as text', function () {
    columnFormatMachine('Press', ['model' => 'in_work']);
    columnFormatMachine('Lathe', ['model' => 'done']);
    columnFormatMachine('Drill', ['model' => 'unknown']);
    columnFormatResource([Column::make('model')->badge(['in_work' => 'amber'])]);

    $html = columnFormatList();

    expect($html)->toContain('In work')
        ->toContain('Finished')
        ->toContain('unknown')
        ->toContain('amber')
        ->not->toContain('>in_work<');
});

test('a text column named like a Select of the resource\'s form shows its option labels too', function () {
    columnFormatMachine('Press', ['model' => 'in_work']);
    columnFormatResource([Column::make('model')]);

    expect(columnFormatList())->toContain('In work')->not->toMatch('/>\s*in_work\s*</');
});

test('formatStateUsing receives the value and the record, and comes before labels and the Select\'s labels', function () {
    columnFormatMachine('Press', ['model' => 'in_work', 'power' => 42]);
    columnFormatResource([
        Column::make('model')->formatStateUsing(fn (?string $state, Machine $machine): string => "{$state} at {$machine->power} kW"),
        Column::make('power')->labels(['42' => 'Forty-two']),
    ]);

    expect(columnFormatList())->toContain('in_work at 42 kW')->toContain('Forty-two');
});

test('a badge on a page table shows the stored value unless formatStateUsing or labels give another', function () {
    columnFormatMachine('Press', ['model' => 'in_work']);

    expect(columnFormatPage([Column::make('model')->badge()]))->toMatch('/>\s*in_work\s*</');
    expect(columnFormatPage([Column::make('model')->badge(['in_work' => 'amber'])->labels(['in_work' => 'In work'])]))
        ->toContain('In work')->toContain('amber')->not->toMatch('/>\s*in_work\s*</');
    expect(columnFormatPage([Column::make('model')->badge()->formatStateUsing(fn (string $state): string => Str::headline($state))]))
        ->toContain('In Work');
});

test('search and sort read the stored value, not the drawn one', function () {
    columnFormatMachine('Press', ['model' => 'aa_first']);
    columnFormatMachine('Lathe', ['model' => 'bb_second']);
    columnFormatResource([Column::make('model')->sortable()]);

    expect(columnFormatList(['sort' => 'model', 'dir' => 'asc']))->toMatch('/Zed.*Alpha/s');
    expect(columnFormatList(['sort' => 'model', 'dir' => 'desc']))->toMatch('/Alpha.*Zed/s');
    expect(columnFormatList(['q' => 'bb_second']))->toContain('Lathe')->toContain('Alpha')->not->toContain('Press');
    expect(columnFormatList(['q' => 'Alpha']))->not->toContain('Lathe');
});

test('the formatted text is shortened after formatting, and the whole formatted text is the tooltip', function () {
    columnFormatMachine('Press', ['model' => 'in_work']);
    $format = fn (string $state): string => "Status: {$state} since the spring";

    $html = columnFormatPage([Column::make('model')->formatStateUsing($format)->limit(14)]);

    expect($html)->toContain('Status: in_wor…')
        ->toContain('title="Status: in_work since the spring"');
});

test('a formatted or labelled column costs no query per row', function () {
    columnFormatResource([
        Column::make('model')->badge(),
        Column::make('power')->formatStateUsing(fn (mixed $state, Machine $machine): string => $machine->name.' '.$state),
    ]);
    $seed = function (int $count) {
        foreach (range(1, $count) as $ignored) {
            columnFormatMachine('Machine '.Str::random(6), ['model' => 'in_work']);
        }
    };

    $this->assertListQueriesStable($seed, fn () => columnFormatList());
    $this->assertListQueriesStable($seed, fn () => columnFormatPage([Column::make('model')->badge()->labels(['in_work' => 'In work'])]));
});

test('formatStateUsing and labels are refused on a column that is not text or a badge', function (Column $column, string $message) {
    expect(fn () => Column::forTable([$column]))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'boolean' => [fn () => Column::make('featured')->boolean()->labels(['1' => 'Yes']), 'The column [featured] is drawn by boolean(), so it cannot take labels()'],
    'date' => [fn () => Column::make('released_on')->date()->formatStateUsing(fn () => 'x'), 'The column [released_on] is drawn by date(), so it cannot take formatStateUsing()'],
    'image' => [fn () => Column::make('photo_id')->image()->formatStateUsing(fn () => 'x'), 'The column [photo_id] is drawn by image(), so it cannot take formatStateUsing()'],
    'view' => [fn () => Column::make('model')->view('cells.model')->labels(['a' => 'A']), 'The column [model] is drawn by view(), so it cannot take labels()'],
]);
