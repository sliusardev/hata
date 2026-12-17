<?php

namespace Hata\Widgets;

use Hata\Contracts\HataUser;
use Hata\Livewire\Admin\Concerns\HandlesRecordTable;
use Hata\Livewire\Admin\Concerns\HasListExtensions;
use Hata\Panels\CurrentPanel;
use Hata\Support\Admin\Lists\BulkAction;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\RowActions;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Translation\VendorTranslations;
use Hata\Tables\Actions\Action;
use Hata\Tables\Columns\Column;
use Hata\Tables\Concerns\InteractsWithTable;
use Hata\Tables\Record;
use Hata\Tables\TableView;
use Hata\Widgets\Concerns\StartsOnFirstPage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;
use LogicException;
use ReflectionMethod;

/**
 * A widget of a table of records (Filament's `TableWidget`), declared as a Hata page's table is (decision 90): `$model`
 * and `table()` (its columns), `getEloquentQuery()` or `records()` (an array or a `Collection` of attributes by key),
 * `defaultSort()`, `recordActions()`, `perPage()` (5; `false` shows every record of the query, in one query with no
 * count: give the query a `limit()`), `getRecordUrl()` (the first column's link) and the empty state's
 * `emptyStateHeading()`, `emptyStateDescription()` and `emptyStateIcon()`. A column or action without a label is
 * named by its name, as Filament does (`created_at` → "Created At").
 *
 * Its columns and record actions are compiled on each request of the widget (code, no query), and read through the list
 * registries under `widgets.<key>` (`Widget::key()`) as the widget's own, so a module adds, changes or removes them
 * with `Hata::columns('widgets.<key>')` and `Hata::rowActions('widgets.<key>')`. The table is the shared one
 * (`TableView`), drawn in the card without its frame: no search, no filters bar and no bulk actions. Its sort and
 * page stay in the widget's state, out of the page's address. A record action runs through the shared checks (the
 * action is the widget's, the record is in `getEloquentQuery()`, the action allows it), with `$this` the live widget.
 *
 * The cost is the query's page and its count (none with `perPage()` false), and one query per eager load, whatever
 * the number of rows.
 *
 * @property-read TableView $table
 */
abstract class TableWidget extends Widget
{
    /**
     * The Ukrainian and Russian letters in alphabet order (Ukrainian first where they differ: і, ї, є, ґ in their places),
     * for the order without ext-intl (`fallbackSortKey()`).
     */
    private const string CYRILLIC_ORDER = 'абвгґдеёєжзиіїйклмнопрстуфхцчшщъыьэюя';

    use HandlesRecordTable;
    use HasListExtensions;
    use InteractsWithTable;
    use StartsOnFirstPage;
    use WithoutUrlPagination;
    use WithPagination;

    /**
     * The model whose records `table()` shows; for a table of `records()`, unset (a plain `Hata\Tables\Record`) or a
     * `Record` subclass with `$casts` and accessors.
     *
     * @var class-string<Model>
     */
    public static string $model;

    protected int|string|array $columnSpan = 'full';

    /**
     * The key of the column the table is sorted by (Filament's name); empty for `defaultSort()`. Kept in the widget's
     * state, never in the address.
     */
    public string $tableSortColumn = '';

    /**
     * `asc` or `desc`.
     */
    public string $tableSortDirection = '';

    /**
     * The list filters' values: a widget's table has none (no filters bar), and the address is the page's.
     *
     * @var array<string, mixed>
     */
    public array $filters = [];

    /**
     * The widget's own columns and record actions, compiled from its declaration once per instance (a request), so
     * their closures see this widget (its `$record`, its filters). Not public: never in the state.
     *
     * @var array{columns: list<TableColumn>, actions: list<RowAction>}|null
     */
    private ?array $compiled = null;

    /**
     * The page of records read in this request, until `forgetList()`. Not public: never in the state.
     *
     * @var LengthAwarePaginator<int, Model>|null
     */
    private ?LengthAwarePaginator $tableRecordsPage = null;

    /**
     * The table's columns (`TextColumn::make('title')`, …), or a list column itself (`TableColumn`) for what a column
     * declaration does not say (`visibleIn`, `align`); either way in the order given.
     *
     * @return list<Column|TableColumn>
     */
    abstract public function table(): array;

    /**
     * The target of the widget's columns and actions in the list registries: `widgets.<key>`.
     */
    final public static function target(): string
    {
        return 'widgets.'.static::key();
    }

    /**
     * The table's base query: the model's query by default; a widget adds scopes, conditions, eager loads and, with
     * `perPage()` false, a `limit()`.
     *
     * @return Builder<Model>
     */
    public function getEloquentQuery(): Builder
    {
        return $this->newModel()->newQuery();
    }

    /**
     * The records of the table when they do not come from a query, as a Hata page's `records()`: an array (or a
     * `Collection`) keyed by the record's key, each value the record's attributes. Null (the default) reads
     * `getEloquentQuery()`.
     *
     * @return array<array-key, array<string, mixed>>|Collection<array-key, array<string, mixed>>|null
     */
    public function records(): array|Collection|null
    {
        return null;
    }

    /**
     * The order while no sortable column is chosen: by default the newest first (on `records()`, the array's order).
     *
     * @return array{0: string, 1: 'asc'|'desc'}|null
     */
    public function defaultSort(): ?array
    {
        return $this->declaresRecords() ? null : [$this->newModel()->getKeyName(), 'desc'];
    }

    /**
     * The actions on one record (Filament's `recordActions()`), as on a Hata page's table.
     *
     * @return list<Action>
     */
    public function recordActions(): array
    {
        return [];
    }

    /**
     * Records per page; `false` shows every record of the query on one page, without a count.
     */
    public function perPage(): int|false
    {
        return 5;
    }

    /**
     * The address the first column links to, or null (the default) for none. Called per row: no query.
     */
    public function getRecordUrl(Model $record): ?string
    {
        return null;
    }

    /**
     * The empty state's heading (a text or a translation key); null for Hata's "Nothing to show".
     */
    public function emptyStateHeading(): ?string
    {
        return null;
    }

    /**
     * The text under the empty state's heading; null for Hata's.
     */
    public function emptyStateDescription(): ?string
    {
        return null;
    }

    /**
     * The empty state's icon, a Flux icon name; null for an inbox.
     */
    public function emptyStateIcon(): ?string
    {
        return null;
    }

    /**
     * @return array{0: string, 1: 'asc'|'desc'}|null
     */
    public function tableDefaultSort(): ?array
    {
        return $this->defaultSort();
    }

    /**
     * Whether the widget's class declares `records()`.
     */
    final public function declaresRecords(): bool
    {
        return (new ReflectionMethod($this, 'records'))->getDeclaringClass()->getName() !== self::class;
    }

    public function newModel(): Model
    {
        $class = $this->recordClass();

        return new $class;
    }

    /**
     * The class of the table's records: `$model`, else, on a widget that declares `records()`, `Hata\Tables\Record`.
     *
     * @return class-string<Model>
     *
     * @throws LogicException when the widget sets no `$model` and declares no `records()`
     */
    public function recordClass(): string
    {
        if (isset(static::$model)) {
            return static::$model;
        }

        if ($this->declaresRecords()) {
            return Record::class;
        }

        throw new LogicException('The widget ['.static::class.'] has no records: set $model or declare records().');
    }

    /**
     * The columns the signed-in user sees: the widget's own, as the registry's calls for `widgets.<key>` leave them,
     * and a module's.
     *
     * @return list<TableColumn>
     */
    #[Computed]
    public function listColumns(): array
    {
        $user = Auth::user();

        return $user instanceof HataUser ? app(TableColumns::class)->for($user, $this->listContext(), $this->compiled()['columns']) : [];
    }

    /**
     * The record actions the signed-in user sees: the widget's own, as the registry's calls leave them, and a module's.
     *
     * @return list<RowAction>
     */
    #[Computed]
    public function listRowActions(): array
    {
        $user = Auth::user();

        return $user instanceof HataUser ? app(RowActions::class)->for($user, $this->listContext(), $this->compiled()['actions']) : [];
    }

    /**
     * No filters bar: a filter aimed at the widget's target is not drawn and narrows nothing.
     *
     * @return list<TableFilter>
     */
    #[Computed]
    public function listFilters(): array
    {
        return [];
    }

    /**
     * No bulk actions: no checkboxes and no bulk bar.
     *
     * @return list<BulkAction>
     */
    #[Computed]
    public function listBulkActions(): array
    {
        return [];
    }

    /**
     * This request's page of records, read once (until `forgetList()`): of the query, sorted and with the columns'
     * eager loads, a page of `perPage()` with its count, or every record in one query with `perPage()` false; of
     * `records()`, sorted and sliced, no query.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    public function getTableRecords(): LengthAwarePaginator
    {
        if ($this->tableRecordsPage !== null) {
            return $this->tableRecordsPage;
        }

        $perPage = $this->perPage();
        $records = $this->records();

        if ($records !== null) {
            $rows = $records instanceof Collection ? $records->all() : $records;

            return $this->tableRecordsPage = $this->tableRecordsFrom($rows, $this->listColumns, $perPage === false ? max(1, count($rows)) : $perPage, $this->defaultSort(), [], $this->arrayRecordClass());
        }

        return $this->tableRecordsPage = $perPage === false
            ? $this->allRecordsInChosenOrder()
            : $this->tableRecords($this->recordQuery(), $this->listColumns, $perPage, $this->defaultSort());
    }

    /**
     * Every record of the query (`perPage()` false), in the chosen sort: the query reads the rows it shows in its own
     * order (its `limit()` keeps the same records), and a sort chosen in the header orders those rows. A sort the query
     * did (a column's `sortable(query: …)`) would read other rows under a limit: the same rows are re-ordered instead,
     * by `sortValue()`, nulls last, ties by key, strings in the language's order (`compareSortValues()`).
     *
     * @return LengthAwarePaginator<int, Model>
     */
    private function allRecordsInChosenOrder(): LengthAwarePaginator
    {
        $key = $this->tableSortColumn;
        $column = $key === '' ? null : array_find(Column::forTable($this->listColumns), fn (TableColumn $column): bool => $column->sort !== null && $column->key === $key);

        if ($column === null) {
            return $this->tableRecordsAll($this->recordQuery(), $this->listColumns, $this->defaultSort());
        }

        $direction = $this->tableSortDirection;
        // read in the query's own order: the chosen sort is put back for the header once the rows are in
        [$this->tableSortColumn, $this->tableSortDirection] = ['', ''];

        try {
            $page = $this->tableRecordsAll($this->recordQuery(), $this->listColumns, $this->defaultSort());
        } finally {
            [$this->tableSortColumn, $this->tableSortDirection] = [$key, $direction];
        }

        $sign = $direction === 'desc' ? -1 : 1;
        $context = $this->listContext();
        $collator = class_exists(\Collator::class) ? new \Collator(app()->getLocale()) : null;

        /** @var Collection<int, Model> $rows */
        $rows = collect($page->items());
        $values = $rows->mapWithKeys(fn (Model $record): array => [$record->getKey() => self::sortValue($record, $column, $context)]);

        $sorted = $rows->sort(function (Model $a, Model $b) use ($values, $sign, $collator): int {
            $left = $values[$a->getKey()];
            $right = $values[$b->getKey()];

            if (($left === null) !== ($right === null)) {
                return $left === null ? 1 : -1;
            }

            return $sign * (self::compareSortValues($left, $right, $collator) ?: ($a->getKey() <=> $b->getKey()));
        })->values();

        /** @var \Illuminate\Pagination\LengthAwarePaginator<int, Model> $page */
        return $page->setCollection($sorted);
    }

    /**
     * What a row is sorted by: the record's attribute of the column's name (the raw value: a date, a number), else the
     * value the column shows (a computed column), as a scalar: an enum by its value (or name), a date by its time, markup
     * by its text; '' is null.
     */
    private static function sortValue(Model $record, TableColumn $column, ListContext $context): int|float|string|null
    {
        $value = data_get($record, $column->key);

        if ($value === null && $column->value instanceof \Closure) {
            $value = ($column->value)($record, $context);
        }

        $value = match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof \DateTimeInterface => $value->getTimestamp() + $value->format('u') / 1_000_000,
            $value instanceof Htmlable => trim(html_entity_decode(strip_tags($value->toHtml()))),
            is_bool($value) => (int) $value,
            is_scalar($value) => $value,
            $value instanceof \Stringable => (string) $value,
            default => null,
        };

        return $value === '' ? null : $value;
    }

    /**
     * Numbers by size, strings in the language's order (`Collator`, else case-insensitively by `fallbackSortKey()`), so
     * Cyrillic sorts as a reader expects (decision 20).
     */
    private static function compareSortValues(int|float|string $left, int|float|string $right, ?\Collator $collator): int
    {
        if (is_numeric($left) && is_numeric($right)) {
            return (float) $left <=> (float) $right;
        }

        $left = (string) $left;
        $right = (string) $right;
        $compared = $collator?->compare($left, $right);

        return is_int($compared) ? $compared : strcmp(self::fallbackSortKey($left), self::fallbackSortKey($right));
    }

    /**
     * A string's key for the order without `Collator`: lower case, each Cyrillic letter of `CYRILLIC_ORDER` moved to a
     * private-use code point in alphabet order (so і comes before я, as Unicode's own order does not have it), every
     * other character as it is.
     */
    private static function fallbackSortKey(string $value): string
    {
        static $map = null;
        $map ??= array_combine(
            mb_str_split(self::CYRILLIC_ORDER),
            array_map(fn (int $index): string => mb_chr(0xE000 + $index), array_keys(mb_str_split(self::CYRILLIC_ORDER))),
        );

        return strtr(mb_strtolower($value), $map);
    }

    /**
     * `$this->table` (`InteractsWithTable`); every other property as Livewire serves it.
     *
     * @param  string  $property
     */
    public function __get($property): mixed
    {
        return $property === 'table' ? $this->tableView() : parent::__get($property);
    }

    /**
     * The table, its records read here, so a failure of the query is the widget's error card.
     */
    protected function body(): View
    {
        return view('hata::partials.admin.widgets.table', ['table' => $this->makeTableView()]);
    }

    protected function makeTableView(): TableView
    {
        $columns = $this->listColumns;

        if ($columns === []) {
            throw new LogicException('The widget ['.static::class.'] has no table: table() declares no columns.');
        }

        $records = $this->getTableRecords();
        [$sortBy, $direction] = $this->tableSort($columns, $this->defaultSort());

        return new TableView(
            columns: $columns,
            records: $records,
            context: $this->listContext(),
            sortBy: $sortBy,
            direction: $direction,
            emptyHeading: VendorTranslations::label($this->emptyStateHeading() ?? 'hata::resources.table.empty.title'),
            emptyText: VendorTranslations::label($this->emptyStateDescription() ?? 'hata::resources.table.empty.description'),
            emptyIcon: $this->emptyStateIcon() ?? 'inbox',
            rowUrl: $this->getRecordUrl(...),
            framed: false,
        );
    }

    protected function listContext(): ListContext
    {
        return new ListContext(static::target(), null);
    }

    /**
     * The widget's base query (`getEloquentQuery()`) narrowed by the current panel (`Panel::scopeRecordQuery()`):
     * what its table and its record actions may reach.
     *
     * @return Builder<Model>
     */
    final protected function recordQuery(): Builder
    {
        $query = $this->getEloquentQuery();

        return app(CurrentPanel::class)->get()?->scopeRecordQuery($query, $this) ?? $query;
    }

    /**
     * One record of the table by its key; of `records()`, the row of that key, wrapped.
     */
    protected function findListRecord(int|string $key): ?Model
    {
        $records = $this->records();

        if ($records === null) {
            $query = $this->recordQuery();

            return static::keyFits($query->getModel(), $key) ? $query->whereKey($key)->first() : null;
        }

        $rows = $records instanceof Collection ? $records->all() : $records;

        if (! array_key_exists($key, $rows)) {
            return null;
        }

        return Record::fromArrays([$key => $rows[$key]], $this->arrayRecordClass())->first();
    }

    protected function forgetList(): void
    {
        $this->tableRecordsPage = null;

        if ($this->getPage() > 1 && $this->getTableRecords()->isEmpty()) {
            $this->setPage(max(1, $this->getTableRecords()->lastPage()));
            $this->tableRecordsPage = null;
        }
    }

    /**
     * The widget's own guard (`canView()`), again before a record action runs.
     */
    protected function authorizeList(): void
    {
        abort_unless(static::canView(), 403);
    }

    protected function chosenSortColumn(): string
    {
        return $this->tableSortColumn;
    }

    protected function chosenSortDirection(): string
    {
        return $this->tableSortDirection;
    }

    protected function chooseSort(string $column, string $direction): void
    {
        $this->tableSortColumn = $column;
        $this->tableSortDirection = $direction;
    }

    /**
     * The widget's own columns and record actions, compiled from `table()` and `recordActions()` once per instance:
     * code only, no query.
     *
     * @return array{columns: list<TableColumn>, actions: list<RowAction>}
     */
    private function compiled(): array
    {
        if ($this->compiled !== null) {
            return $this->compiled;
        }

        $columns = [];
        $actions = [];

        foreach ($this->table() as $index => $column) {
            $order = ($index + 1) * 10;
            $columns[] = $column instanceof TableColumn ? $column->with(order: $order) : $column->toTableColumn($this, $order);
        }

        foreach ($this->recordActions() as $index => $action) {
            $actions[] = $action->toRowAction($this, 200 + $index * 10);
        }

        return $this->compiled = ['columns' => $columns, 'actions' => $actions];
    }

    /**
     * The class an array table wraps its rows in: `recordClass()`, which must be a `Record`.
     *
     * @return class-string<Record>
     */
    private function arrayRecordClass(): string
    {
        $class = $this->recordClass();

        if (! is_a($class, Record::class, true)) {
            throw new LogicException('The widget ['.static::class.'] shows records(), so its $model must be a subclass of '.Record::class.", [{$class}] given.");
        }

        return $class;
    }
}
