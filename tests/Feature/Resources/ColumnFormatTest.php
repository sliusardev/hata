<?php

use App\Models\User;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Pages\Page;
use Hata\Pages\Pages;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Tables\Columns\Column;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\ImageColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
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
                TextInput::make('name')->required(),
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
    // a page's columns are compiled when it registers: a fresh registry for each set of columns
    app()->instance(TableColumns::class, new TableColumns);
    app()->instance(Pages::class, new Pages(app(PermissionRegistry::class)));
    Hata::pages()->add(ColumnFormatTestPage::class);

    return Livewire::test(ColumnFormatTestPage::class)->html();
}

test('a column named like a Select of the resource\'s form shows its option labels, in a badge or as text', function () {
    columnFormatMachine('Press', ['model' => 'in_work']);
    columnFormatMachine('Lathe', ['model' => 'done']);
    columnFormatMachine('Drill', ['model' => 'unknown']);
    columnFormatResource([TextColumn::make('model')->badge(['in_work' => 'amber'])]);

    $html = columnFormatList();

    expect($html)->toContain('In work')
        ->toContain('Finished')
        ->toContain('unknown')
        ->toContain('amber')
        ->not->toContain('>in_work<');
});

test('a text column named like a Select of the resource\'s form shows its option labels too', function () {
    columnFormatMachine('Press', ['model' => 'in_work']);
    columnFormatResource([TextColumn::make('model')]);

    expect(columnFormatList())->toContain('In work')->not->toMatch('/>\s*in_work\s*</');
});

test('formatStateUsing receives the value and the record, and comes before labels and the Select\'s labels', function () {
    columnFormatMachine('Press', ['model' => 'in_work', 'power' => 42]);
    columnFormatResource([
        TextColumn::make('model')->formatStateUsing(fn (?string $state, Machine $machine): string => "{$state} at {$machine->power} kW"),
        TextColumn::make('power')->labels(['42' => 'Forty-two']),
    ]);

    expect(columnFormatList())->toContain('in_work at 42 kW')->toContain('Forty-two');
});

test('a badge on a page table shows the stored value unless formatStateUsing or labels give another', function () {
    columnFormatMachine('Press', ['model' => 'in_work']);

    expect(columnFormatPage([TextColumn::make('model')->badge()]))->toMatch('/>\s*in_work\s*</');
    expect(columnFormatPage([TextColumn::make('model')->badge(['in_work' => 'amber'])->labels(['in_work' => 'In work'])]))
        ->toContain('In work')->toContain('amber')->not->toMatch('/>\s*in_work\s*</');
    expect(columnFormatPage([TextColumn::make('model')->badge()->formatStateUsing(fn (string $state): string => Str::headline($state))]))
        ->toContain('In Work');
});

test('search and sort read the stored value, not the drawn one', function () {
    columnFormatMachine('Press', ['model' => 'aa_first']);
    columnFormatMachine('Lathe', ['model' => 'bb_second']);
    columnFormatResource([TextColumn::make('model')->sortable()]);

    expect(columnFormatList(['sort' => 'model', 'dir' => 'asc']))->toMatch('/Zed.*Alpha/s');
    expect(columnFormatList(['sort' => 'model', 'dir' => 'desc']))->toMatch('/Alpha.*Zed/s');
    expect(columnFormatList(['q' => 'bb_second']))->toContain('Lathe')->toContain('Alpha')->not->toContain('Press');
    expect(columnFormatList(['q' => 'Alpha']))->not->toContain('Lathe');
});

test('the formatted text is shortened after formatting, and the whole formatted text is the tooltip', function () {
    columnFormatMachine('Press', ['model' => 'in_work']);
    $format = fn (string $state): string => "Status: {$state} since the spring";

    $html = columnFormatPage([TextColumn::make('model')->formatStateUsing($format)->limit(14)]);

    expect($html)->toContain('Status: in_wor…')
        ->toContain('title="Status: in_work since the spring"');
});

test('a formatted or labelled column costs no query per row', function () {
    columnFormatResource([
        TextColumn::make('model')->badge(),
        TextColumn::make('power')->formatStateUsing(fn (mixed $state, Machine $machine): string => $machine->name.' '.$state),
    ]);
    $seed = function (int $count) {
        foreach (range(1, $count) as $ignored) {
            columnFormatMachine('Machine '.Str::random(6), ['model' => 'in_work']);
        }
    };

    $this->assertListQueriesStable($seed, fn () => columnFormatList());
    $this->assertListQueriesStable($seed, fn () => columnFormatPage([TextColumn::make('model')->badge()->labels(['in_work' => 'In work'])]));
});

test('formatStateUsing and labels are refused on a date column, and belong to TextColumn alone', function () {
    expect(fn () => Column::forTable([TextColumn::make('released_on')->date()->formatStateUsing(fn () => 'x')]))
        ->toThrow(InvalidArgumentException::class, 'The column [released_on] is drawn by date(), so it cannot take formatStateUsing()')
        ->and(method_exists(IconColumn::class, 'labels'))->toBeFalse()
        ->and(method_exists(ImageColumn::class, 'formatStateUsing'))->toBeFalse()
        ->and(method_exists(ViewColumn::class, 'labels'))->toBeFalse();
});
