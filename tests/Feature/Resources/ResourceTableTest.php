<?php

use Hata\Exceptions\ResourceRegistrationException;
use Hata\Hata;
use Hata\Models\Media;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Admin\Lists\TableFilters;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Tables\Columns\Column;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\ImageColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\DateFilter;
use Hata\Tables\Filters\Filter;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Filters\TernaryFilter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineSpec;
use Tests\Fixtures\Resources\Maker;

/**
 * A resource of the given model with the given columns and filters, under the key `gadgets`.
 *
 * @param  list<Column>  $columns
 * @param  list<Filter>  $filters
 */
function tableResourceOf(string $model, array $columns, array $filters = []): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Maker::class;

        /** @var list<Column> */
        public array $columns = [];

        /** @var list<Filter> */
        public array $filterList = [];

        public function key(): string
        {
            return 'gadgets';
        }

        public function form(): array
        {
            return [];
        }

        public function table(): array
        {
            return $this->columns;
        }

        public function filters(): array
        {
            return $this->filterList;
        }
    };

    $resource::$model = $model;
    $resource->columns = $columns;
    $resource->filterList = $filters;

    return $resource;
}

function tableColumnOf(string $resource, string $key): TableColumn
{
    $column = app(TableColumns::class)->resolve("resources.{$resource}")->find($key);

    expect($column)->toBeInstanceOf(TableColumn::class);

    return $column;
}

function tableFilterOf(string $resource, string $key): TableFilter
{
    $filter = app(TableFilters::class)->resolve("resources.{$resource}")->find($key);

    expect($filter)->toBeInstanceOf(TableFilter::class);

    return $filter;
}

/**
 * The ids of the machines the filter keeps for the value.
 *
 * @return list<int>
 */
function machinesFilteredBy(string $key, string $value): array
{
    $query = Machine::query();
    (tableFilterOf('machines', $key)->apply)($query, $value);

    return $query->orderBy('id')->pluck('id')->all();
}

function machinesListContext(): ListContext
{
    return new ListContext('resources.machines', null, resource: app(Resources::class)->get('machines'));
}

test('a resource\'s columns are compiled under its target in order, and a module\'s column with a lower order comes first', function () {
    expect(array_map(fn (TableColumn $column): string => $column->key, app(TableColumns::class)->resolve('resources.machines')->all()))
        ->toBe(['name', 'translations', 'maker.name', 'status', 'featured', 'updated_at', 'removal']);

    Hata::columns('resources.machines')->add(new TableColumn('power', 'Power', fn (): string => '', order: 5));

    // Hata's translation chips (order 15, shown only for a translatable model) sit after the title, its status
    // (order 30, shown only for a publishing model) after the resource's second column, and the trash's removal date
    // (order 60, shown only in a trash) after the resource's own.
    expect(array_map(fn (TableColumn $column): string => $column->key, app(TableColumns::class)->resolve('resources.machines')->all()))
        ->toBe(['power', 'name', 'translations', 'maker.name', 'status', 'featured', 'updated_at', 'removal']);
});

test('a column is labelled by the site\'s field line, a related one by its relation', function () {
    expect(tableColumnOf('machines', 'name')->label)->toBe('hata_resources.machines.fields.name')
        ->and(tableColumnOf('machines', 'maker.name')->label)->toBe('hata_resources.machines.fields.maker')
        ->and(tableColumnOf('makers', 'machines_count')->label)->toBe('hata_resources.makers.fields.machines')
        ->and(TextColumn::make('name')->label('Title')->toTableColumn(app(Resources::class)->get('machines'), 10)->label)->toBe('Title')
        ->and(tableColumnOf('machines', 'updated_at')->visibleFrom)->toBe('md');
});

test('a related column eager loads its relation and reads through it', function () {
    $maker = Maker::query()->forceCreate(['name' => 'Acme']);
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'maker_id' => $maker->id]);
    $column = tableColumnOf('machines', 'maker.name');

    expect($column->with)->toBe(['maker'])
        ->and($column->sort)->toBeNull()
        ->and(($column->value)($machine, machinesListContext()))->toBe('Acme')
        ->and(($column->value)(Machine::query()->forceCreate(['name' => 'Lathe']), machinesListContext()))->toBeNull();
});

test('a count column reads the relation\'s count in the page query and sorts by it', function () {
    $acme = Maker::query()->forceCreate(['name' => 'Acme']);
    $bolt = Maker::query()->forceCreate(['name' => 'Bolt']);
    Machine::query()->forceCreate(['name' => 'Press', 'maker_id' => $acme->id]);
    Machine::query()->forceCreate(['name' => 'Lathe', 'maker_id' => $acme->id]);
    Machine::query()->forceCreate(['name' => 'Drill', 'maker_id' => $bolt->id]);
    $column = tableColumnOf('makers', 'machines_count');

    $query = Maker::query();
    expect($column->with)->toBeInstanceOf(Closure::class);
    ($column->with)($query);
    ($column->sort)($query, 'desc');

    DB::enableQueryLog();
    $makers = $query->get();

    expect(DB::getQueryLog())->toHaveCount(1)
        ->and($makers->pluck('machines_count', 'name')->all())->toBe(['Acme' => 2, 'Bolt' => 1])
        ->and(($column->value)($makers->first(), machinesListContext()))->toBe('2');
});

test('a sortable own column sorts by its attribute, and an unsortable one has no sort', function () {
    Machine::query()->forceCreate(['name' => 'Press']);
    Machine::query()->forceCreate(['name' => 'Drill']);
    $query = Machine::query();

    (tableColumnOf('machines', 'name')->sort)($query, 'asc');

    expect($query->pluck('name')->all())->toBe(['Drill', 'Press'])
        ->and(tableColumnOf('machines', 'featured')->sort)->toBeNull();
});

test('a related column marked sortable is refused at registration', function () {
    (new Resources(new PermissionRegistry))->register(tableResourceOf(Machine::class, [TextColumn::make('maker.name')->sortable()]));
})->throws(ResourceRegistrationException::class, 'cannot be sorted');

test('a searchable column on a model without the Searchable trait is refused at registration', function () {
    (new Resources(new PermissionRegistry))->register(tableResourceOf(MachineSpec::class, [TextColumn::make('name')->searchable()]));
})->throws(ResourceRegistrationException::class, 'Add $table->searchable() to its migration and the Searchable trait to the model');

test('a boolean, a date and a badge column draw their values', function () {
    $resource = app(Resources::class)->get('machines');
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'featured' => true, 'released_on' => '2026-03-05']);
    $machine->forceFill(['updated_at' => '2026-12-07 23:30:00'])->save();
    config(['hata.panel.timezone' => 'Europe/Kyiv']);

    $draw = fn (Column $column): string => (string) (($column->toTableColumn($resource, 10)->value)($machine, machinesListContext()) ?? '');

    expect($draw(IconColumn::make('featured')->boolean()))->toContain(__('hata::resources.filters.toggle.yes'))
        ->and($draw(TextColumn::make('updated_at')->date()))->toBe('December 8, 2026')
        ->and($draw(TextColumn::make('released_on')->date()))->toBe('March 5, 2026')
        ->and($draw(TextColumn::make('name')->badge(['Press' => 'green'])))->toContain('Press')
        ->and($draw(TextColumn::make('model')->badge()))->toBe('');
});

test('a date column shows a value that is not a date as it is stored', function () {
    $resource = app(Resources::class)->get('machines');
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'model' => 'not a date']);

    expect((TextColumn::make('model')->date()->toTableColumn($resource, 10)->value)($machine, machinesListContext()))->toBe('not a date');
});

test('an image column reads the page\'s files in one query', function () {
    $resource = app(Resources::class)->get('machines');
    $media = Media::factory()->count(2)->create();
    Machine::query()->forceCreate(['name' => 'Press', 'photo_id' => $media[0]->id]);
    Machine::query()->forceCreate(['name' => 'Drill', 'photo_id' => $media[1]->id]);
    Machine::query()->forceCreate(['name' => 'Lathe']);
    $column = ImageColumn::make('photo_id')->toTableColumn($resource, 10);

    $query = Machine::query();
    ($column->with)($query);

    DB::enableQueryLog();
    $machines = $query->orderBy('id')->get();

    expect(DB::getQueryLog())->toHaveCount(2)
        ->and($machines->map(fn (Machine $machine) => (string) ($column->value)($machine, machinesListContext()))->all())
        ->each->toContain('size-10');
});

test('each filter kind narrows the list', function (Filter $filter, string $value, array $expected) {
    $acme = Maker::query()->forceCreate(['name' => 'Acme', 'country' => 'UA']);
    $bolt = Maker::query()->forceCreate(['name' => 'Bolt', 'country' => 'PL']);
    Carbon::setTestNow('2026-12-07 12:00:00');
    $rows = [
        Machine::query()->forceCreate(['name' => 'Press', 'maker_id' => $acme->id, 'featured' => true, 'model' => 'P-1', 'released_on' => '2026-12-07']),
        Machine::query()->forceCreate(['name' => 'Drill', 'maker_id' => $bolt->id, 'featured' => false, 'model' => 'D-1', 'released_on' => '2026-12-01']),
        Machine::query()->forceCreate(['name' => 'Lathe', 'maker_id' => $acme->id, 'featured' => false, 'model' => 'L-1', 'released_on' => '2026-11-20']),
        Machine::query()->forceCreate(['name' => 'Saw', 'featured' => true, 'model' => 'P-1', 'released_on' => '2026-02-01']),
        Machine::query()->forceCreate(['name' => 'Old', 'model' => 'O-1', 'released_on' => '2025-06-01']),
    ];
    $ids = fn (array $names): array => collect($rows)->filter(fn (Machine $machine): bool => in_array($machine->name, $names, true))->pluck('id')->values()->all();

    $value = $value === 'acme' ? (string) $acme->id : $value;
    $resource = app(Resources::class)->get('machines');
    $tableFilter = $filter->toTableFilter($resource, 10);
    $query = Machine::query();

    expect(array_map('strval', array_keys(($tableFilter->options)(machinesListContext()))))->toContain($value);

    ($tableFilter->apply)($query, $value);

    expect($query->orderBy('id')->pluck('id')->all())->toBe($ids($expected));
})->with([
    'select' => [fn () => SelectFilter::make('model')->options(['P-1' => 'Press', 'D-1' => 'Drill']), 'P-1', ['Press', 'Saw']],
    'toggle on' => [fn () => TernaryFilter::make('featured'), '1', ['Press', 'Saw']],
    'toggle off' => [fn () => TernaryFilter::make('featured'), '0', ['Drill', 'Lathe', 'Old']],
    'relation' => [fn () => SelectFilter::make('maker')->relationship('maker', 'name'), 'acme', ['Press', 'Lathe']],
    'date today' => [fn () => DateFilter::make('released_on'), 'today', ['Press']],
    'date 7 days' => [fn () => DateFilter::make('released_on'), '7d', ['Press', 'Drill']],
    'date 30 days' => [fn () => DateFilter::make('released_on'), '30d', ['Press', 'Drill', 'Lathe']],
    'date this year' => [fn () => DateFilter::make('released_on'), 'year', ['Press', 'Drill', 'Lathe', 'Saw']],
]);

/**
 * The names of the machines a date filter on the attribute keeps for the value, at 2026-12-07 03:00 UTC.
 *
 * @return list<string>
 */
function machinesInDateRange(string $attribute, string $value): array
{
    $query = Machine::query();
    (DateFilter::make($attribute)->toTableFilter(app(Resources::class)->get('machines'), 10)->apply)($query, $value);

    return $query->orderBy('id')->pluck('name')->all();
}

test('a date filter on a date-only attribute counts calendar days of the admin\'s timezone', function (string $timezone, string $value, array $expected) {
    config(['hata.panel.timezone' => $timezone]);
    Carbon::setTestNow('2026-12-07 03:00:00');

    foreach (['2026-11-29', '2026-11-30', '2026-12-05', '2026-12-06', '2026-12-07'] as $day) {
        Machine::query()->forceCreate(['name' => $day, 'released_on' => $day]);
    }

    expect(machinesInDateRange('released_on', $value))->toBe($expected);
})->with([
    'today, west of UTC (still Dec 6)' => ['America/New_York', 'today', ['2026-12-06']],
    'last 7 days, west of UTC' => ['America/New_York', '7d', ['2026-11-29', '2026-11-30', '2026-12-05', '2026-12-06']],
    'today, east of UTC' => ['Asia/Tokyo', 'today', ['2026-12-07']],
    'last 7 days, east of UTC' => ['Asia/Tokyo', '7d', ['2026-11-30', '2026-12-05', '2026-12-06', '2026-12-07']],
]);

test('a date filter on a datetime attribute converts the admin\'s day to UTC', function (string $timezone, array $expected) {
    config(['hata.panel.timezone' => $timezone]);
    Carbon::setTestNow('2026-12-07 03:00:00');

    foreach (['2026-12-06 04:59:59', '2026-12-06 05:00:00', '2026-12-06 14:59:59', '2026-12-06 15:00:00', '2026-12-07 02:59:00'] as $at) {
        $machine = Machine::query()->forceCreate(['name' => $at]);
        Machine::query()->whereKey($machine->id)->toBase()->update(['updated_at' => $at]);
    }

    expect(machinesInDateRange('updated_at', 'today'))->toBe($expected);
})->with([
    'west of UTC' => ['America/New_York', ['2026-12-06 05:00:00', '2026-12-06 14:59:59', '2026-12-06 15:00:00', '2026-12-07 02:59:00']],
    'east of UTC' => ['Asia/Tokyo', ['2026-12-06 15:00:00', '2026-12-07 02:59:00']],
]);

test('the fixture\'s filters are compiled under its target, labelled by the site\'s field lines', function () {
    expect(array_map(fn (TableFilter $filter): string => $filter->key, app(TableFilters::class)->resolve('resources.machines')->all()))
        ->toBe(['locale', 'maker', 'featured'])
        ->and(tableFilterOf('machines', 'maker')->label)->toBe('hata_resources.machines.fields.maker');

    Maker::query()->forceCreate(['name' => 'Bolt']);
    Maker::query()->forceCreate(['name' => 'Acme']);

    expect(array_values((tableFilterOf('machines', 'maker')->options)(machinesListContext())))->toBe(['Acme', 'Bolt'])
        ->and(machinesFilteredBy('featured', '1'))->toBe([]);
});

test('a relation filter lists at most 200 related records', function () {
    Maker::query()->insert(collect(range(1, 201))->map(fn (int $i): array => ['name' => sprintf('Maker %03d', $i)])->all());

    $options = (tableFilterOf('machines', 'maker')->options)(machinesListContext());

    expect($options)->toHaveCount(200)
        ->and(end($options))->toBe('Maker 200');
});

test('the search matches the index whatever the case, Cyrillic included', function () {
    $press = Machine::query()->forceCreate(['name' => 'Екструдер']);
    $press->fillSearchIndex(['Екструдер', null, ' ', 'ЕК-200']);
    $press->save();
    $other = Machine::query()->forceCreate(['name' => 'Press']);
    $other->fillSearchIndex(['Press']);
    $other->save();

    expect($press->search_index)->toBe('екструдер ек-200')
        ->and(Machine::query()->search('ЕКСТРУДЕР')->pluck('id')->all())->toBe([$press->id])
        ->and(Machine::query()->search('  ')->count())->toBe(2);
});

test('the search takes %, _ and the escape character as text', function () {
    $ids = [];

    foreach (['50% off', 'a_b', 'wow!', 'plain'] as $name) {
        $machine = Machine::query()->forceCreate(['name' => $name]);
        $machine->fillSearchIndex([$name]);
        $machine->save();
        $ids[$name] = $machine->id;
    }

    expect(Machine::query()->search('_')->pluck('id')->all())->toBe([$ids['a_b']])
        ->and(Machine::query()->search('%')->pluck('id')->all())->toBe([$ids['50% off']])
        ->and(Machine::query()->search('0%')->pluck('id')->all())->toBe([$ids['50% off']])
        ->and(Machine::query()->search('!')->pluck('id')->all())->toBe([$ids['wow!']])
        ->and(Machine::query()->search('!%')->count())->toBe(0)
        ->and(Machine::query()->search('PLAIN')->pluck('id')->all())->toBe([$ids['plain']]);
});

test('$table->searchable() adds a nullable search_index text column', function () {
    expect(Schema::hasColumn('fixture_machines', 'search_index'))->toBeTrue()
        ->and(Schema::hasColumn('fixture_makers', 'search_index'))->toBeTrue();

    Schema::create('fixture_searchable_probe', function ($table) {
        $table->id();
        $table->searchable();
    });

    expect(Schema::getColumnType('fixture_searchable_probe', 'search_index'))->toBe('text');
    DB::table('fixture_searchable_probe')->insert(['search_index' => null]);
    expect(DB::table('fixture_searchable_probe')->count())->toBe(1);
});
