<?php

namespace Hata\Resources\Tables;

use Carbon\CarbonInterface;
use Closure;
use Exception;
use Hata\Fields\Select;
use Hata\Models\Media;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Support\Admin\Lists\SortColumn;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One column of a resource's list, described in `Resource::table()` and compiled to a `TableColumn` under the
 * resource's target, so a module's columns sit beside it and can reorder, change or remove it by its key. The same
 * definitions draw the table of a page (`Hata\Pages\Page::table()`, or `Column::forTable()` for any query).
 *
 * The key is the name: an attribute of the model (`name`), a related attribute read through `data_get` and eager
 * loaded (`maker.name`), or a relation's count (`Column::count('machines')`, key `machines_count`).
 *
 * A text column can shorten a long value with Filament's names: `limit()` and `words()` cut it (the whole value becomes
 * the tooltip), `lineClamp()` hides the lines after the first few, `wrap()` lets it wrap, `tooltip()` names the text
 * shown on hover. Only the drawn text is shortened: search and sort read the whole value.
 *
 * A text, badge or count column draws its value through `formatStateUsing(fn ($state, $record) => …)`, else through
 * `labels([value => label])`, else, on a resource's list, through the option labels of the form's `Select` of the same
 * name; then it is shortened. Search and sort read the stored value.
 */
class Column
{
    private ?string $label = null;

    private bool $sortable = false;

    private bool $searchable = false;

    /**
     * How the value is drawn: as text, or `boolean`, `date`, `badge`, `image`.
     */
    private string $format = 'text';

    /**
     * @var array<string, string>
     */
    private array $colors = [];

    private ?string $view = null;

    private ?string $hideBelow = null;

    /**
     * The relation whose count the column shows, for `Column::count()`.
     */
    private ?string $countOf = null;

    private ?int $limit = null;

    private string $limitEnd = '…';

    private ?int $words = null;

    private string $wordsEnd = '…';

    private ?int $lineClamp = null;

    private bool $wrap = false;

    /**
     * @var string|Closure(Model): mixed|null
     */
    private string|Closure|null $tooltip = null;

    /**
     * @var Closure(mixed, Model): mixed|null
     */
    private ?Closure $formatState = null;

    /**
     * @var array<array-key, string>
     */
    private array $labels = [];

    final protected function __construct(public readonly string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * The number of the record's related rows (`withCount`), sortable.
     */
    public static function count(string $relation): static
    {
        $column = new static(Str::snake($relation).'_count');
        $column->countOf = $relation;
        $column->sortable = true;

        return $column;
    }

    /**
     * A translation key or a plain string; by default the site's `hata_resources.<key>.fields.<name>` (for a related
     * attribute or a count: the relation's name).
     */
    public function label(string $key): static
    {
        $this->label = $key;

        return $this;
    }

    /**
     * Sortable by its value: the model's own attributes and counts only.
     */
    public function sortable(): static
    {
        $this->sortable = true;

        return $this;
    }

    /**
     * Part of the record's search text (the model needs the `Searchable` trait).
     */
    public function searchable(): static
    {
        $this->searchable = true;

        return $this;
    }

    public function boolean(): static
    {
        $this->format = 'boolean';

        return $this;
    }

    /**
     * The date in the admin's timezone (a date without a time is shown as it is).
     */
    public function date(): static
    {
        $this->format = 'date';

        return $this;
    }

    /**
     * The value in a badge, colored by value (`['new' => 'sky', 'done' => 'green']`; zinc for the others).
     *
     * @param  array<string, string>  $colors
     */
    public function badge(array $colors = []): static
    {
        $this->format = 'badge';
        $this->colors = $colors;

        return $this;
    }

    /**
     * A media id column, drawn as the file's thumbnail; the page's files are read in one query.
     */
    public function image(): static
    {
        $this->format = 'image';

        return $this;
    }

    /**
     * A Blade view drawing the cell, rendered with `['record' => …, 'context' => …]`.
     */
    public function view(string $view): static
    {
        $this->view = $view;

        return $this;
    }

    /**
     * Hides the column below the `md` or `lg` breakpoint.
     */
    public function hideBelow(string $breakpoint): static
    {
        if (! in_array($breakpoint, TableColumn::HIDE_BELOW, true)) {
            throw new InvalidArgumentException("A column's hideBelow is md or lg, [{$breakpoint}] given.");
        }

        $this->hideBelow = $breakpoint;

        return $this;
    }

    /**
     * Cuts the drawn text to `$length` characters and adds `$end`; a cut value is shown whole on hover.
     */
    public function limit(int $length = 100, string $end = '…'): static
    {
        $this->limit = $this->atLeastOne('limit', $length);
        $this->limitEnd = $end;

        return $this;
    }

    /**
     * Cuts the drawn text to `$words` words and adds `$end`; a cut value is shown whole on hover.
     */
    public function words(int $words = 100, string $end = '…'): static
    {
        $this->words = $this->atLeastOne('words', $words);
        $this->wordsEnd = $end;

        return $this;
    }

    /**
     * Shows at most `$lines` lines of the text and hides the rest; the cell wraps.
     */
    public function lineClamp(int $lines): static
    {
        $this->lineClamp = $this->atLeastOne('lineClamp', $lines);

        return $this;
    }

    /**
     * Lets the text wrap inside the cell (a table's cells stay on one line otherwise).
     */
    public function wrap(): static
    {
        $this->wrap = true;

        return $this;
    }

    /**
     * The text shown on hovering the value: a translation key or a plain string, or a `Closure(Model): ?string`
     * reading the row's record (no query of its own: read what the page already loaded).
     *
     * @param  string|Closure(Model): mixed  $tooltip
     */
    public function tooltip(string|Closure $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    /**
     * The text drawn for the value: the closure receives the stored value and the row's record and returns the text
     * (no query of its own: read what the page already loaded). A badge keeps its colour by the stored value; search
     * and sort read the stored value; `limit()` and `words()` shorten the returned text.
     *
     * @param  Closure(mixed, Model): mixed  $format
     */
    public function formatStateUsing(Closure $format): static
    {
        $this->formatState = $format;

        return $this;
    }

    /**
     * The text drawn for each stored value (`['in_work' => 'hata_resources.orders.statuses.in_work']`): a translation
     * key or a plain string; a value without a label is drawn as stored. On a resource's list a column named like a
     * `Select` of the form has that Select's option labels without it.
     *
     * @param  array<array-key, string>  $labels
     */
    public function labels(array $labels): static
    {
        $this->labels = $labels;

        return $this;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * Whether the column reads a related row's attribute (`maker.name`).
     */
    public function isRelated(): bool
    {
        return $this->countOf === null && str_contains($this->name, '.');
    }

    /**
     * The column as the list registries hold it, labelled by default by the site's `hata_resources.<key>.fields.<name>`
     * (on a page's table: `hata_pages.<key>.fields.<name>`).
     */
    public function toTableColumn(Resource|Page $owner, int $order): TableColumn
    {
        $prefix = $owner instanceof Page ? 'hata_pages' : 'hata_resources';

        return $this->compile($this->label ?? "{$prefix}.{$owner->key()}.fields.{$this->labelName()}", $order, $owner instanceof Page ? [] : $this->selectLabels($owner));
    }

    /**
     * The option labels of the resource form's `Select` of the column's name, if it has one (the form as declared,
     * built once per resource: no query).
     *
     * @return array<array-key, string>
     */
    private function selectLabels(Resource $resource): array
    {
        if ($this->countOf !== null || $this->isRelated()) {
            return [];
        }

        foreach (ResourceForm::for($resource)->declared() as $field) {
            if ($field instanceof Select && $field->name === $this->name) {
                return $field->options;
            }
        }

        return [];
    }

    /**
     * The columns of a table outside a resource or a page's `table()` (`<x-hata::admin.table>` over a query of the
     * page's own), in the given order. A column without `label()` is headed by its name (`maker.name` → "Maker").
     *
     * @param  list<Column|TableColumn>  $columns
     * @return list<TableColumn>
     */
    public static function forTable(array $columns): array
    {
        $compiled = [];

        foreach ($columns as $index => $column) {
            $compiled[] = $column instanceof TableColumn
                ? $column
                : $column->compile($column->label ?? Str::headline($column->labelName()), ($index + 1) * 10);
        }

        return $compiled;
    }

    /**
     * @param  array<array-key, string>  $formLabels
     */
    private function compile(string $label, int $order, array $formLabels = []): TableColumn
    {
        $this->ensureTextOptionsFit();
        $labels = $this->labels !== [] ? $this->labels : $formLabels;

        return new TableColumn(
            key: $this->name,
            label: $label,
            value: $this->view ?? $this->valueReader($labels),
            with: $this->with(),
            sort: $this->sort(),
            order: $order,
            hideBelow: $this->hideBelow,
            tooltip: $this->tooltipReader($labels),
            wrap: $this->wrap || $this->lineClamp !== null,
            lineClamp: $this->lineClamp,
        );
    }

    private function atLeastOne(string $method, int $value): int
    {
        if ($value < 1) {
            throw new InvalidArgumentException("A column's {$method}() takes 1 or more, [{$value}] given.");
        }

        return $value;
    }

    /**
     * `limit`, `words`, `lineClamp`, `wrap` and `tooltip` belong to a text column; a date is never cut.
     *
     * @throws InvalidArgumentException
     */
    private function ensureTextOptionsFit(): void
    {
        $options = array_keys(array_filter([
            'limit' => $this->limit !== null,
            'words' => $this->words !== null,
            'lineClamp' => $this->lineClamp !== null,
            'wrap' => $this->wrap,
            'tooltip' => $this->tooltip !== null,
        ]));

        $drawnBy = match (true) {
            $this->countOf !== null => 'count',
            $this->view !== null => 'view',
            default => $this->format,
        };

        if ($drawnBy === 'date') {
            $options = array_values(array_intersect($options, ['limit', 'words']));
        }

        if ($drawnBy !== 'text' && $options !== []) {
            throw new InvalidArgumentException("The column [{$this->name}] is drawn by {$drawnBy}(), so it cannot take {$options[0]}(): limit, words, lineClamp, wrap and tooltip are for text columns (a date takes lineClamp, wrap and tooltip).");
        }

        $formats = array_keys(array_filter([
            'formatStateUsing' => $this->formatState !== null,
            'labels' => $this->labels !== [],
        ]));

        if (! in_array($drawnBy, ['text', 'badge', 'count'], true) && $formats !== []) {
            throw new InvalidArgumentException("The column [{$this->name}] is drawn by {$drawnBy}(), so it cannot take {$formats[0]}(): formatStateUsing and labels are for text, badge and count columns.");
        }
    }

    /**
     * The tooltip of a row: the given one, or else the whole drawn text when `limit` or `words` cut it.
     *
     * @param  array<array-key, string>  $labels
     * @return Closure(Model): ?string|null
     */
    private function tooltipReader(array $labels): ?Closure
    {
        $tooltip = $this->tooltip;

        if ($tooltip instanceof Closure) {
            return fn (Model $record): ?string => $this->text($tooltip($record));
        }

        if ($tooltip !== null) {
            return fn (): string => VendorTranslations::label($tooltip);
        }

        if ($this->limit === null && $this->words === null) {
            return null;
        }

        return function (Model $record) use ($labels): ?string {
            $whole = $this->display($record, $labels);

            return $whole !== null && $this->shorten($whole) !== $whole ? $whole : null;
        };
    }

    /**
     * The drawn text: cut to `words`, then to `limit`, multibyte-safe.
     */
    private function shorten(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        if ($this->words !== null) {
            $text = Str::words($text, $this->words, $this->wordsEnd);
        }

        return $this->limit !== null ? Str::limit($text, $this->limit, $this->limitEnd) : $text;
    }

    private function labelName(): string
    {
        return $this->countOf ?? ($this->isRelated() ? Str::beforeLast($this->name, '.') : $this->name);
    }

    /**
     * @return array<int|string, mixed>|Closure(Builder<Model>): void
     */
    private function with(): array|Closure
    {
        if ($this->countOf !== null) {
            $relation = $this->countOf;

            return function (Builder $query) use ($relation): void {
                $query->withCount($relation);
            };
        }

        if ($this->format === 'image') {
            return $this->loadMedia(...);
        }

        return $this->isRelated() ? [Str::beforeLast($this->name, '.')] : [];
    }

    /**
     * Reads the page's media rows in one query after the page query, each kept on its record.
     *
     * @param  Builder<Model>  $query
     */
    private function loadMedia(Builder $query): void
    {
        $name = $this->name;

        $query->afterQuery(function (Collection $records) use ($name): void {
            $ids = $records->map(fn (Model $record): mixed => data_get($record, $name))
                ->filter(fn (mixed $id): bool => is_numeric($id))
                ->unique()
                ->values();

            $media = $ids->isEmpty() ? collect() : Media::query()->whereKey($ids->all())->get()->keyBy('id');

            foreach ($records as $record) {
                $record->setRelation($this->mediaRelation(), $media->get((int) data_get($record, $name)));
            }
        });
    }

    private function mediaRelation(): string
    {
        return 'hata_column_media_'.str_replace('.', '_', $this->name);
    }

    /**
     * @return Closure(Builder<Model>, string): void|null
     */
    private function sort(): ?Closure
    {
        if (! $this->sortable || $this->isRelated()) {
            return null;
        }

        $name = $this->name;
        $own = $this->countOf === null;

        return function (Builder $query, string $direction) use ($name, $own): void {
            $query->orderBy($own ? SortColumn::for($query, $name) : $name, $direction === 'desc' ? 'desc' : 'asc');
        };
    }

    /**
     * @param  array<array-key, string>  $labels
     * @return Closure(Model): (string|Htmlable|null)
     */
    private function valueReader(array $labels): Closure
    {
        $view = 'hata::partials.admin.resources.columns.';

        return match ($this->format) {
            'boolean' => fn (Model $record): Htmlable => view($view.'boolean', ['value' => (bool) data_get($record, $this->name)]),
            'badge' => fn (Model $record): ?Htmlable => ($value = $this->display($record, $labels)) === null
                ? null
                : view($view.'badge', ['value' => $value, 'color' => $this->colors[(string) $this->text(data_get($record, $this->name))] ?? 'zinc']),
            'image' => fn (Model $record): Htmlable => view($view.'image', ['media' => $record->getRelationValue($this->mediaRelation())]),
            'date' => fn (Model $record): ?string => $this->dateText($record),
            default => fn (Model $record): ?string => $this->shorten($this->display($record, $labels)),
        };
    }

    /**
     * The whole text of the row's value: `formatStateUsing()`'s, else the value's label, else the value as stored.
     *
     * @param  array<array-key, string>  $labels
     */
    private function display(Model $record, array $labels): ?string
    {
        $state = data_get($record, $this->name);

        if ($this->formatState !== null) {
            return $this->text(($this->formatState)($state, $record));
        }

        $text = $this->text($state);

        return $text !== null && isset($labels[$text]) ? VendorTranslations::label($labels[$text]) : $text;
    }

    private function dateText(Model $record): ?string
    {
        $value = data_get($record, $this->name);

        if ($value === null || $value === '') {
            return null;
        }

        if (! $value instanceof CarbonInterface) {
            $text = (string) $this->text($value);

            try {
                $value = Date::parse($text);
            } catch (Exception) {
                // not a date (Carbon's `InvalidFormatException`): shown as it is stored rather than breaking the list
                return $text;
            }
        }

        $date = $value;
        $dateOnly = ! $this->isRelated() && $record->hasCast($this->name, ['date', 'immutable_date']);

        return ($dateOnly ? $date : $date->tz((string) config('hata.panel.timezone')))->isoFormat('LL');
    }

    private function text(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \UnitEnum => $value->name,
            is_scalar($value), $value instanceof \Stringable => (string) $value,
            default => null,
        };
    }
}
