<?php

use App\Models\User;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Pages\Page;
use Hata\Pages\Pages;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Tables\Columns\Column;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\ImageColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Testing\AssertsListQueries;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    ColumnTextTestPage::$columns = [];
});

const COLUMN_TEXT_LONG = 'Довгий токарний верстат з числовим керуванням';

/**
 * A machine saved with its search index filled, as SaveRecord fills it.
 *
 * @param  array<string, mixed>  $attributes
 */
function columnTextMachine(string $name, array $attributes = []): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, 'power' => 10, ...$attributes]);
    $machine->fillSearchIndex([$name]);
    $machine->save();

    return $machine;
}

/**
 * @param  list<string>  $permissions
 */
function columnTextUser(array $permissions): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * The machines' list with its first column (`name`) replaced by the given one, as a module would change it.
 */
function columnTextList(Column $column, array $query = []): string
{
    Hata::columns('resources.machines')->modify('name', fn () => $column->toTableColumn(app(Resources::class)->get('machines'), 10));

    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => 'machines'])->html();
}

/**
 * A page's table with the given columns.
 *
 * @param  list<Column>  $columns
 */
function columnTextPage(array $columns): string
{
    ColumnTextTestPage::$columns = $columns;
    // a page's columns are compiled when it registers: a fresh registry for each set of columns
    app()->instance(TableColumns::class, new TableColumns);
    app()->instance(Pages::class, new Pages(app(PermissionRegistry::class)));
    Hata::pages()->add(ColumnTextTestPage::class);

    return Livewire::test(ColumnTextTestPage::class)->html();
}

/**
 * The maker's relation manager of machines, drawn with the given columns (its own `table()`).
 *
 * @param  list<Column>  $columns
 */
function columnTextRelatedList(Maker $maker, array $columns): string
{
    ColumnTextMachinesManager::$columns = $columns;

    if (app(Resources::class)->find('column-makers') === null) {
        app(Resources::class)->register(new class extends MakerResource
        {
            public function key(): string
            {
                return 'column-makers';
            }

            public function getPages(): array
            {
                return [];
            }

            public function getRelations(): array
            {
                return [ColumnTextMachinesManager::class];
            }

            public function can(string $action, HataUser $user, ?Model $record = null): bool
            {
                return true;
            }
        });
    }

    return Livewire::test(ColumnTextMachinesManager::class, ['ownerResource' => 'column-makers', 'ownerKey' => $maker->id])->html();
}

class ColumnTextMachinesManager extends RelationManager
{
    /** @var list<Column> */
    public static array $columns = [];

    protected static string $relationship = 'machines';

    public function table(): array
    {
        return static::$columns;
    }
}

function columnTextMaker(): Maker
{
    $maker = new Maker;
    $maker->forceFill(['name' => 'Acme'])->save();

    return $maker;
}

class ColumnTextTestPage extends Page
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
 * Draws one table of each kind with the column: the resource list, a page's table and a relation manager's.
 */
dataset('column text tables', [
    'a resource list' => [fn (Column $column): string => columnTextList($column)],
    'a page table' => [fn (Column $column): string => columnTextPage([$column])],
    'a relation manager' => [fn (Column $column): string => columnTextRelatedList(Maker::query()->firstOrFail(), [$column])],
]);

function columnTextSetUp(): Maker
{
    columnTextUser(['machines.view', 'makers.view', 'makers.edit']);

    return columnTextMaker();
}

test('limit cuts a long value by characters, Cyrillic included, and puts the whole value in a tooltip', function (Closure $draw) {
    $maker = columnTextSetUp();
    columnTextMachine(COLUMN_TEXT_LONG, ['maker_id' => $maker->id]);

    $html = $draw(TextColumn::make('name')->limit(12));

    expect($html)->toContain('Довгий токар…')
        ->and($html)->toContain('title="'.e(COLUMN_TEXT_LONG).'"')
        ->and($html)->not->toContain('>'.COLUMN_TEXT_LONG);
})->with('column text tables');

test('words cuts a long value by words and puts the whole value in a tooltip', function (Closure $draw) {
    $maker = columnTextSetUp();
    columnTextMachine(COLUMN_TEXT_LONG, ['maker_id' => $maker->id]);

    $html = $draw(TextColumn::make('name')->words(2, ' (…)'));

    expect($html)->toContain('Довгий токарний (…)')
        ->and($html)->toContain('title="'.e(COLUMN_TEXT_LONG).'"');
})->with('column text tables');

test('a value short enough is drawn whole, without a tooltip', function (Closure $draw) {
    $maker = columnTextSetUp();
    columnTextMachine('Прес', ['maker_id' => $maker->id]);

    $html = $draw(TextColumn::make('name')->limit(12)->words(5));

    expect($html)->toContain('Прес')
        ->and($html)->not->toContain('…')
        ->and($html)->not->toContain('title="Прес"');
})->with('column text tables');

test('a Closure tooltip receives the record, and its text is escaped', function (Closure $draw) {
    $maker = columnTextSetUp();
    columnTextMachine('Press', ['maker_id' => $maker->id, 'model' => '<b>X-1</b>']);

    $html = $draw(TextColumn::make('name')->tooltip(fn (Machine $machine): string => 'Model '.$machine->model));

    expect($html)->toContain('title="Model &lt;b&gt;X-1&lt;/b&gt;"')
        ->and($html)->not->toContain('<b>X-1</b>');
})->with('column text tables');

test('a given tooltip replaces the automatic one', function (Closure $draw) {
    $maker = columnTextSetUp();
    columnTextMachine(COLUMN_TEXT_LONG, ['maker_id' => $maker->id]);

    $html = $draw(TextColumn::make('name')->limit(12)->tooltip('A lathe'));

    expect($html)->toContain('title="A lathe"')
        ->and($html)->not->toContain('title="'.e(COLUMN_TEXT_LONG).'"');
})->with('column text tables');

test('lineClamp keeps the whole value in a clamped, wrapping cell, without a tooltip of its own', function (Closure $draw) {
    $maker = columnTextSetUp();
    columnTextMachine(COLUMN_TEXT_LONG, ['maker_id' => $maker->id]);

    $html = $draw(TextColumn::make('name')->lineClamp(2));

    expect($html)->toContain('-webkit-line-clamp:2')
        ->and($html)->toContain('white-space:normal')
        ->and($html)->toContain(COLUMN_TEXT_LONG)
        ->and($html)->not->toContain('title="'.e(COLUMN_TEXT_LONG).'"');
})->with('column text tables');

test('wrap lets the cell wrap, and a column without it stays on one line', function (Closure $draw) {
    $maker = columnTextSetUp();
    columnTextMachine(COLUMN_TEXT_LONG, ['maker_id' => $maker->id]);

    expect($draw(TextColumn::make('name')->wrap()))->toContain('white-space:normal')->not->toContain('-webkit-line-clamp');
    $plain = $draw(TextColumn::make('name'));
    // its cell stays on one line (a long value in a flowing table is clamped to one line, `data-cell-clamp`)
    expect($plain)->not->toMatch('/<td[^>]*white-space:normal/');

    // past the first column a long value is capped in width, with the whole value as its tooltip (column-cell)
    if (str_contains($plain, 'title=')) {
        expect($plain)->toContain('title="'.e(COLUMN_TEXT_LONG).'"');
    }
})->with('column text tables');

test('the list still finds a word in the part limit cut off', function () {
    columnTextUser(['machines.view']);
    columnTextMachine(COLUMN_TEXT_LONG);
    columnTextMachine('Прес');

    expect(columnTextList(TextColumn::make('name')->searchable()->limit(12), ['q' => 'керуванням']))
        ->toContain('Довгий токар…')
        ->not->toContain('Прес');
});

test('a shortened column with tooltips costs no query per row', function () {
    $maker = columnTextSetUp();
    $seed = function (int $count) use ($maker) {
        foreach (range(1, $count) as $ignored) {
            columnTextMachine(COLUMN_TEXT_LONG.' '.Str::random(6), ['maker_id' => $maker->id, 'model' => 'X-'.Str::random(4)]);
        }
    };
    $columns = fn (): array => [
        TextColumn::make('name')->limit(12),
        TextColumn::make('model')->tooltip(fn (Machine $machine): string => (string) $machine->name)->lineClamp(2),
        TextColumn::make('maker.name')->words(1)->wrap(),
    ];

    Hata::columns('resources.machines')->add(TextColumn::make('model')->tooltip(fn (Machine $machine): string => (string) $machine->name)->lineClamp(2)->toTableColumn(app(Resources::class)->get('machines'), 15));
    $this->assertListQueriesStable($seed, fn () => columnTextList(TextColumn::make('name')->limit(12)));
    $this->assertListQueriesStable($seed, fn () => columnTextPage($columns()));
    $this->assertListQueriesStable($seed, fn () => columnTextRelatedList($maker, $columns()));
});

test('the shortening options are refused on a text column drawn as a badge, a count or a date', function (Column $column, string $message) {
    expect(fn () => Column::forTable([$column]))->toThrow(InvalidArgumentException::class, $message)
        ->and(fn () => $column->toTableColumn(app(Resources::class)->get('machines'), 10))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'badge' => [fn () => TextColumn::make('model')->badge()->words(2), 'The column [model] is drawn by badge(), so it cannot take words()'],
    'count' => [fn () => TextColumn::make('specs_count')->counts('specs')->lineClamp(2), 'The column [specs_count] is drawn by count(), so it cannot take lineClamp()'],
    'date with limit' => [fn () => TextColumn::make('released_on')->date()->limit(5), 'The column [released_on] is drawn by date(), so it cannot take limit()'],
    'date with words' => [fn () => TextColumn::make('released_on')->words(1)->date(), 'The column [released_on] is drawn by date(), so it cannot take words()'],
]);

test('the shortening options belong to TextColumn alone', function () {
    expect(method_exists(IconColumn::class, 'limit'))->toBeFalse()
        ->and(method_exists(ImageColumn::class, 'tooltip'))->toBeFalse()
        ->and(method_exists(ViewColumn::class, 'wrap'))->toBeFalse();
});

test('a date column may wrap, clamp and carry a tooltip', function () {
    $column = Column::forTable([TextColumn::make('released_on')->date()->lineClamp(1)->tooltip('Released')])[0];

    expect($column->wrap)->toBeTrue()
        ->and($column->lineClamp)->toBe(1)
        ->and(($column->tooltip)(new Machine, new ListContext('resources.machines', null)))->toBe('Released');
});

test('the lengths are refused below one', function (Closure $call) {
    expect($call)->toThrow(InvalidArgumentException::class);
})->with([
    'limit' => [fn () => TextColumn::make('name')->limit(0)],
    'words' => [fn () => TextColumn::make('name')->words(0)],
    'lineClamp' => [fn () => TextColumn::make('name')->lineClamp(0)],
]);

test('description draws a muted line under the value, or above it, from a string or the record, escaped', function (Closure $draw) {
    $maker = columnTextSetUp();
    columnTextMachine('Press', ['maker_id' => $maker->id, 'model' => '<b>X-1</b>']);

    $below = $draw(TextColumn::make('name')->description(fn (Machine $machine): string => 'Model '.$machine->model));
    $value = strpos($below, '>Press<') ?: strpos($below, 'Press');

    expect($below)->toContain('data-test="cell-description">Model &lt;b&gt;X-1&lt;/b&gt;</span>')
        ->and(strpos($below, 'data-test="cell-description"'))->toBeGreaterThan($value);

    $above = $draw(TextColumn::make('name')->description('A lathe', 'above'));

    expect($above)->toContain('data-test="cell-description">A lathe</span>')
        ->and(strpos($above, 'data-test="cell-description"'))->toBeLessThan(strrpos($above, 'Press'));
})->with('column text tables');

test('a description that gives nothing draws no line', function () {
    $maker = columnTextSetUp();
    columnTextMachine('Press', ['maker_id' => $maker->id]);

    expect(columnTextList(TextColumn::make('name')->description(fn (): ?string => null)))->not->toContain('data-test="cell-description"')
        ->and(columnTextList(TextColumn::make('name')->description('')))->not->toContain('data-test="cell-description"');
});

test('a description is below or above, nothing else', function () {
    expect(fn () => TextColumn::make('name')->description('x', 'beside'))->toThrow(InvalidArgumentException::class, 'description() is below, above, [beside] given');
});

test('a table whose first column is text flows: long values clamp to one line and keep their width while it fits', function () {
    $maker = columnTextSetUp();
    columnTextMachine(COLUMN_TEXT_LONG, ['maker_id' => $maker->id, 'model' => 'X-1']);

    $html = columnTextPage([TextColumn::make('model'), TextColumn::make('name')]);

    expect($html)->toMatch('/<span[^>]*min-w-24[^>]*title="'.preg_quote(e(COLUMN_TEXT_LONG), '/').'"[^>]*data-cell-clamp/')
        // a short first value keeps its width, and no column is capped or squeezed to the leftover
        ->and($html)->not->toContain('max-w-56')
        ->and($html)->not->toContain('w-full max-w-0')
        ->and(substr_count($html, 'data-cell-clamp'))->toBe(1);
});

test('a Stringable value of a module\'s later column is text like a string: clamped in a flowing table', function () {
    $maker = columnTextSetUp();
    columnTextMachine(COLUMN_TEXT_LONG, ['maker_id' => $maker->id, 'model' => 'X-1']);

    // a module's column hands its value to the cell as given (a page column's is cast by `Column::text()`)
    $added = fn () => Hata::columns('pages.'.(new ColumnTextTestPage)->key())
        ->add(new TableColumn('long', 'Long', fn ($record) => Str::of((string) $record->name)));
    ColumnTextTestPage::$columns = [TextColumn::make('model')];
    app()->instance(TableColumns::class, new TableColumns);
    $added();
    app()->instance(Pages::class, new Pages(app(PermissionRegistry::class)));
    Hata::pages()->add(ColumnTextTestPage::class);
    $html = Livewire::test(ColumnTextTestPage::class)->html();

    expect($html)->toMatch('/<span[^>]*min-w-24[^>]*title="'.preg_quote(e(COLUMN_TEXT_LONG), '/').'"[^>]*data-cell-clamp/');
});

test('a list flows whatever its first row holds: an empty first value does not switch it to the leftover layout', function () {
    $maker = columnTextSetUp();
    columnTextMachine(COLUMN_TEXT_LONG, ['maker_id' => $maker->id, 'model' => null]);
    columnTextMachine(COLUMN_TEXT_LONG.' 2', ['maker_id' => $maker->id, 'model' => 'X-2']);

    $html = columnTextPage([TextColumn::make('model'), TextColumn::make('name')]);

    expect($html)->toContain('data-cell-clamp')->not->toContain('w-full max-w-0');
});

test('a flowing description is one clamped line that keeps its width while the table fits', function () {
    $maker = columnTextSetUp();
    columnTextMachine('FAQ', ['maker_id' => $maker->id]);

    $html = columnTextPage([TextColumn::make('name')->description(fn (): string => '/ua/a-long-public-address-under-a-short-title')]);

    expect($html)->toMatch('/<span class="block overflow-hidden[^"]*min-w-32"\s+style="display:-webkit-box;[^"]*-webkit-line-clamp:1;[^"]*"\s+data-test="cell-description"/')
        ->not->toContain('w-0 min-w-full');
});
