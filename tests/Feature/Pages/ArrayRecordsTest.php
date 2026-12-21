<?php

use App\Models\User;
use Carbon\CarbonInterface;
use Hata\Actions\Action;
use Hata\Hata;
use Hata\Pages\Page;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Record;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Tests\Fixtures\Pages\ArrayReportPage;
use Tests\Fixtures\Pages\ArrayReportRecord;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    seedRolesAndPermissions();
    ArrayReportPage::$rows = ArrayReportPage::defaultRows();
    ArrayReportPage::$paginator = null;
    ArrayReportPage::$perPageCount = 25;
    Hata::pages()->add(ArrayReportPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

/**
 * The rows' test ids in the order the table draws them.
 *
 * @param  list<string>  $keys
 * @return list<string>
 */
function arrayRows(array $keys): array
{
    return array_map(fn (string $key): string => "data-test=\"list-row-{$key}\"", $keys);
}

/**
 * A page with records() that declares a table of a model.
 */
class ArrayRecordsTestModelPage extends Page
{
    public static string $model = Machine::class;

    public function key(): string
    {
        return 'array-model';
    }

    public function records(): array
    {
        return [];
    }
}

class ArrayRecordsTestRelationFilterPage extends Page
{
    public function key(): string
    {
        return 'array-relation-filter';
    }

    public function records(): array
    {
        return [];
    }

    public function filters(): array
    {
        return [SelectFilter::make('maker')->relationship('maker', 'name')];
    }
}

class ArrayRecordsTestCountPage extends Page
{
    public function key(): string
    {
        return 'array-count';
    }

    public function records(): array
    {
        return [];
    }

    public function table(): array
    {
        return [TextColumn::make('machines_count')->counts('machines')];
    }
}

class ArrayRecordsTestRelatedPage extends Page
{
    public function key(): string
    {
        return 'array-related';
    }

    public function records(): array
    {
        return [];
    }

    public function table(): array
    {
        return [TextColumn::make('maker.name')];
    }
}

class ArrayRecordsTestNoModelPage extends Page
{
    public function key(): string
    {
        return 'array-no-model';
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }
}

class ArrayRecordsTestCountingRecord extends Record
{
    public static int $made = 0;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        static::$made++;
        parent::__construct($attributes);
    }
}

it('draws the array rows in the array order, keyed by the array keys', function () {
    Livewire::test(ArrayReportPage::class)
        ->assertOk()
        ->assertSee('Array report')
        ->assertSee(trans_choice('hata::resources.list.count', 5))
        ->assertSeeHtmlInOrder(arrayRows(['cedar', 'aurora', 'ember', 'birch', 'dune']));
});

it('sorts by a sortable column, nulls last and ties by key, and ignores an unknown sort', function () {
    Livewire::withQueryParams(['sort' => 'name', 'dir' => 'desc'])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['ember', 'cedar', 'birch', 'aurora', 'dune']));

    Livewire::withQueryParams(['sort' => 'name'])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['aurora', 'birch', 'cedar', 'ember', 'dune']));

    Livewire::withQueryParams(['sort' => 'stars'])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['birch', 'dune', 'cedar', 'aurora', 'ember']));

    Livewire::withQueryParams(['sort' => 'stars', 'dir' => 'desc'])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['ember', 'aurora', 'cedar', 'dune', 'birch']));

    // `released` is not sortable, `kind` is no column: both keep the array's order
    foreach (['unknown', 'released', 'kind'] as $sort) {
        Livewire::withQueryParams(['sort' => $sort, 'dir' => 'desc'])->test(ArrayReportPage::class)
            ->assertSeeHtmlInOrder(arrayRows(['cedar', 'aurora', 'ember', 'birch', 'dune']));
    }
});

it('pages the array as a database table pages its rows', function () {
    ArrayReportPage::$perPageCount = 2;

    $page = Livewire::withQueryParams(['page' => 2])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['ember', 'birch']))
        ->assertDontSeeHtml('data-test="list-row-cedar"')
        ->assertDontSeeHtml('data-test="list-row-dune"');

    expect($page->instance()->getTableRecords()->total())->toBe(5)
        ->and($page->instance()->getTableRecords()->lastPage())->toBe(3);

    $far = Livewire::withQueryParams(['page' => 99])->test(ArrayReportPage::class)
        ->assertSeeHtml('data-test="list-empty"');

    expect($far->instance()->getTableRecords()->isEmpty())->toBeTrue()
        ->and($far->instance()->getTableRecords()->currentPage())->toBe(99)
        ->and($far->instance()->getTableRecords()->total())->toBe(5);
});

it('narrows the rows by a select, a ternary and a date filter, and ignores a forged one', function () {
    Livewire::withQueryParams(['filter' => ['kind' => 'plugin']])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['ember', 'birch']))
        ->assertDontSeeHtml('data-test="list-row-cedar"');

    Livewire::withQueryParams(['filter' => ['featured' => '1']])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['cedar', 'ember']))
        ->assertDontSeeHtml('data-test="list-row-aurora"');

    Livewire::withQueryParams(['filter' => ['featured' => '0', 'kind' => 'theme']])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['aurora', 'dune']))
        ->assertDontSeeHtml('data-test="list-row-cedar"')
        ->assertDontSeeHtml('data-test="list-row-birch"');

    Date::setTestNow('2026-12-12 10:00:00');
    Livewire::withQueryParams(['filter' => ['released' => '30d']])->test(ArrayReportPage::class)
        ->assertSeeHtml('data-test="list-row-dune"')
        ->assertDontSeeHtml('data-test="list-row-cedar"')
        ->assertDontSeeHtml('data-test="list-row-ember"');
    Livewire::withQueryParams(['filter' => ['released' => 'year']])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['cedar', 'dune']))
        ->assertDontSeeHtml('data-test="list-row-aurora"');
    Date::setTestNow();

    $forged = Livewire::withQueryParams(['filter' => ['x' => 'y', 'kind' => 'nope']])->test(ArrayReportPage::class)
        ->assertSeeHtmlInOrder(arrayRows(['cedar', 'aurora', 'ember', 'birch', 'dune']));

    expect($forged->instance()->isFiltered())->toBeFalse();
});

it('uses a paginator that records() returns as it is, wrapping its items', function () {
    ArrayReportPage::$paginator = new LengthAwarePaginator(
        ['far-1' => ['name' => 'Far one', 'stars' => '4'], 'far-2' => ['name' => 'Far two', 'stars' => '1']],
        42,
        2,
        3,
    );

    $page = Livewire::withQueryParams(['sort' => 'name', 'dir' => 'desc', 'filter' => ['kind' => 'plugin']])->test(ArrayReportPage::class)
        ->assertSee(trans_choice('hata::resources.list.count', 42))
        ->assertSeeHtmlInOrder(arrayRows(['far-1', 'far-2']))
        ->assertSee('Far one');

    $records = $page->instance()->getTableRecords();
    $first = $records->getCollection()->first();

    expect($records->total())->toBe(42)
        ->and($records->currentPage())->toBe(3)
        ->and($first)->toBeInstanceOf(ArrayReportRecord::class)
        ->and($first->getKey())->toBe('far-1')
        ->and($first->stars)->toBe(4);
});

it('wraps rows in an unsaved Record with the page subclass casts, which refuses to be saved', function () {
    $records = Record::fromArrays(ArrayReportPage::defaultRows(), ArrayReportRecord::class);
    $cedar = $records->first();

    expect($records)->toHaveCount(5)
        ->and($cedar)->toBeInstanceOf(ArrayReportRecord::class)
        ->and($cedar->exists)->toBeFalse()
        ->and($cedar->getKey())->toBe('cedar')
        ->and($cedar->getKeyType())->toBe('string')
        ->and($cedar->released)->toBeInstanceOf(CarbonInterface::class)
        ->and($cedar->stars)->toBe(3)
        ->and($cedar['name'])->toBe('Cedar')
        ->and($cedar->isDirty())->toBeFalse();

    $numbered = Record::fromArrays([3 => ['name' => 'Three'], 7 => ['name' => 'Seven']], Record::class);
    expect($numbered->first()->getKey())->toBe(3)
        ->and($numbered->first()->getKeyType())->toBe('int');

    $mixed = Record::fromArrays([3 => ['name' => 'Three'], 'seven' => ['name' => 'Seven']], Record::class);
    expect($mixed->first()->getKeyType())->toBe('string');

    foreach (['save' => fn () => $cedar->save(), 'update' => fn () => $cedar->update(['name' => 'x']), 'delete' => fn () => $cedar->delete(), 'push' => fn () => $cedar->push(), 'forceDelete' => fn () => $cedar->forceDelete()] as $call) {
        expect($call)->toThrow(LogicException::class, 'A record of an array table cannot be saved: save it where its data comes from.');
    }

    Livewire::test(ArrayReportPage::class)->assertSee(Date::parse('2026-03-01')->isoFormat('LL'));
});

it('refuses an array page with a model, a relation filter, a count or a related column', function (string $class, string $part) {
    expect(fn () => Hata::pages()->add($class))
        ->toThrow(InvalidArgumentException::class, $class)
        ->and(fn () => Hata::pages()->add($class))
        ->toThrow(InvalidArgumentException::class, $part);
})->with([
    'a model' => [ArrayRecordsTestModelPage::class, Machine::class],
    'a relation filter' => [ArrayRecordsTestRelationFilterPage::class, '[maker]'],
    'a count' => [ArrayRecordsTestCountPage::class, '[machines_count]'],
    'a related column' => [ArrayRecordsTestRelatedPage::class, '[maker.name]'],
]);

it('wraps a thousand rows from one prototype', function () {
    $rows = [];

    for ($i = 1; $i <= 1000; $i++) {
        $rows["row-{$i}"] = ['name' => "Row {$i}"];
    }

    // booting a model class makes one instance of its own (Eloquent's observers), once per process
    Record::fromArrays([], ArrayRecordsTestCountingRecord::class);
    ArrayRecordsTestCountingRecord::$made = 0;
    $records = Record::fromArrays($rows, ArrayRecordsTestCountingRecord::class);

    expect($records)->toHaveCount(1000)
        ->and(ArrayRecordsTestCountingRecord::$made)->toBe(1)
        ->and($records->last()->getKey())->toBe('row-1000')
        ->and($records->last()->name)->toBe('Row 1000');
});

/**
 * A row action's handler that keeps the record it was given.
 */
class ArrayRecordsTestRememberAction
{
    public static ?Model $record = null;

    public function __invoke(Model $record): string
    {
        static::$record = $record;

        return 'Done';
    }
}

it('finds a row action record by key in the whole array, wrapped, and answers a key outside it as gone', function () {
    ArrayRecordsTestRememberAction::$record = null;
    Hata::recordActions('pages.array-report')->add(Action::make('remember')->label('Remember')->icon('star')->action(fn (Model $record): string => app(ArrayRecordsTestRememberAction::class)($record)));

    // a record that the filter and the page leave out is still the page's
    ArrayReportPage::$perPageCount = 1;
    Livewire::withQueryParams(['filter' => ['kind' => 'theme']])->test(ArrayReportPage::class)
        ->callAction('remember', record: 'birch')
        ->assertOk();

    expect(ArrayRecordsTestRememberAction::$record)->toBeInstanceOf(ArrayReportRecord::class)
        ->and(ArrayRecordsTestRememberAction::$record->getKey())->toBe('birch')
        ->and(ArrayRecordsTestRememberAction::$record->stars)->toBe(1);

    Livewire::test(ArrayReportPage::class)->callAction('remember', record: 'nope')->assertOk()->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
});

it('refuses every query of a record, so nothing reaches a table named after its class', function () {
    $cedar = Record::fromArrays(ArrayReportPage::defaultRows(), ArrayReportRecord::class)->first();
    $message = 'A record of an array table cannot be saved: save it where its data comes from.';

    foreach ([
        'increment' => fn () => $cedar->increment('stars'),
        'decrement' => fn () => $cedar->decrement('stars'),
        'incrementEach' => fn () => $cedar->incrementEach(['stars' => 1]),
        'decrementEach' => fn () => $cedar->decrementEach(['stars' => 1]),
        'query' => fn () => ArrayReportRecord::query(),
        'newQuery' => fn () => $cedar->newQuery(),
        'create' => fn () => ArrayReportRecord::create(['name' => 'x']),
        'destroy' => fn () => ArrayReportRecord::destroy('cedar'),
        'saveOrFail' => fn () => $cedar->saveOrFail(),
    ] as $call) {
        expect($call)->toThrow(LogicException::class, $message);
    }
});

it('refuses a page with table() and neither $model nor records()', function () {
    expect(fn () => Hata::pages()->add(ArrayRecordsTestNoModelPage::class))
        ->toThrow(InvalidArgumentException::class, 'The page ['.ArrayRecordsTestNoModelPage::class.'] cannot be registered: it declares table() but neither $model nor records().');

    expect(fn () => (new ArrayRecordsTestNoModelPage)->newModel())
        ->toThrow(LogicException::class, 'set $model or declare records()');
});
