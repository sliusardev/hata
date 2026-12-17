<?php

namespace Hata\Tables\Columns;

use Carbon\CarbonInterface;
use Closure;
use Exception;
use Hata\Forms\Components\Select;
use Hata\Models\Media;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Support\Admin\Lists\SortColumn;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Translation\VendorTranslations;
use Hata\Widgets\TableWidget;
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
 * definitions draw the table of a page (`Hata\Pages\Page::table()`, or `Column::forTable()` for any query). A column
 * is one of the kinds, named as in Filament: `TextColumn` (text, a badge, a date, a relation's count), `IconColumn`
 * (`boolean()`), `ImageColumn` (a media file's thumbnail) and `ViewColumn` (a Blade view of the site's).
 *
 * The key is the name: an attribute of the model (`name`), a related attribute read through `data_get` and eager
 * loaded (`maker.name`), or a relation's count (`TextColumn::make('machines_count')->counts('machines')`).
 *
 * This base holds what every kind shares (`label()`, `sortable()`, `searchable()`, `visibleFrom()`) and the drawing;
 * the kinds open the options that belong to them.
 */
abstract class Column
{
    protected ?string $label = null;

    protected bool $sortable = false;

    protected bool $searchable = false;

    /**
     * How the value is drawn: as text, or `boolean`, `date`, `badge`, `image`.
     */
    protected string $format = 'text';

    /**
     * @var array<string, string>
     */
    protected array $colors = [];

    protected ?string $view = null;

    protected ?string $visibleFrom = null;

    /**
     * The relation whose count the column shows, for `TextColumn::counts()`.
     */
    protected ?string $countOf = null;

    protected ?int $limit = null;

    protected string $limitEnd = '…';

    protected ?int $words = null;

    protected string $wordsEnd = '…';

    protected ?int $lineClamp = null;

    protected bool $wrap = false;

    /**
     * @var string|Closure(Model): mixed|null
     */
    protected string|Closure|null $tooltip = null;

    /**
     * @var Closure(mixed, Model): mixed|null
     */
    protected ?Closure $formatState = null;

    /**
     * @var array<array-key, string>
     */
    protected array $labels = [];

    protected bool $grow = true;

    /**
     * A text column's weight, size and color (`TextColumn::weight()`, `size()`, `color()`).
     */
    protected ?string $weight = null;

    protected ?string $size = null;

    protected ?string $textColor = null;

    /**
     * A text column's line under (or above) its value (`TextColumn::description()`); `$describes` tells a column
     * given `description(null)` (no line, not even a resource's default one) from one never given any.
     *
     * @var string|Closure(Model): mixed|null
     */
    protected string|Closure|null $description = null;

    protected bool $describes = false;

    protected string $descriptionPosition = 'below';

    /**
     * An image column's size and shape (`ImageColumn::imageWidth()`, `imageHeight()`, `square()`, `circular()`).
     */
    protected ?string $imageWidth = null;

    protected ?string $imageHeight = null;

    protected bool $square = false;

    protected bool $circular = false;

    protected ?string $defaultImageUrl = null;

    /**
     * @var array{0: string|Closure(Model): string, 1: string|(Closure(Model): ?string)|null}|null
     */
    protected ?array $placeholder = null;

    /**
     * @var array<string, mixed>
     */
    protected array $extraImgAttributes = [];

    final protected function __construct(public readonly string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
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

    /**
     * Shows the column from the `md`, `lg`, `xl` or `2xl` breakpoint up (Filament 5's names), hiding it on narrower screens.
     */
    public function visibleFrom(string $breakpoint): static
    {
        if (! in_array($breakpoint, TableColumn::VISIBLE_FROM, true)) {
            throw new InvalidArgumentException("A column's visibleFrom is md, lg, xl or 2xl, [{$breakpoint}] given.");
        }

        $this->visibleFrom = $breakpoint;

        return $this;
    }

    /**
     * In a card's `Split`, whether the column takes the free width (the default) or only its own.
     */
    public function grow(bool $grow = true): static
    {
        $this->grow = $grow;

        return $this;
    }

    public function grows(): bool
    {
        return $this->grow;
    }

    /**
     * Whether the column was given a description of its own (`TextColumn::description()`, null included): a
     * resource's default line under its list's first column (the public address) then stays off.
     */
    public function hasDescription(): bool
    {
        return $this->describes;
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
     * Whether the column shows a relation's count (`TextColumn::counts()`).
     */
    public function isCount(): bool
    {
        return $this->countOf !== null;
    }

    /**
     * The column as the list registries hold it, labelled by default by the site's `hata_resources.<key>.fields.<name>`
     * (on a page's table: `hata_pages.<key>.fields.<name>`; on a table widget's, by its name, as Filament does:
     * `maker.name` → "Maker").
     */
    public function toTableColumn(Resource|Page|TableWidget $owner, int $order): TableColumn
    {
        if ($owner instanceof TableWidget) {
            return $this->compile($this->label ?? Str::headline($this->labelName()), $order);
        }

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
        // only a text or badge column draws labels (a view, a date, an image or a count does not), so the form is read
        // for no other; a dotted name matches a field of that name (a content type's `fields.mood`), never a relation's
        // column; a content type's columns are compiled when its list first asks, never while it registers
        if ($this->countOf !== null || $this->view !== null || ! in_array($this->format, ['text', 'badge'], true)) {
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
        if ($this->format === 'view' && $this->view === null) {
            throw new InvalidArgumentException("The ViewColumn [{$this->name}] draws nothing: give it a view with view().");
        }

        $this->ensureTextOptionsFit();
        $labels = $this->labels !== [] ? $this->labels : $formLabels;

        return new TableColumn(
            key: $this->name,
            label: $label,
            value: $this->view ?? $this->valueReader($labels),
            with: $this->with(),
            sort: $this->sort(),
            order: $order,
            visibleFrom: $this->visibleFrom,
            tooltip: $this->tooltipReader($labels),
            wrap: $this->wrap || $this->lineClamp !== null,
            lineClamp: $this->lineClamp,
            class: $this->textClasses(),
            cover: $this->format === 'image' && $this->imageWidth === '100%',
            description: $this->descriptionReader(),
            descriptionPosition: $this->descriptionPosition,
        );
    }

    protected function atLeastOne(string $method, int $value): int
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
            $this->format === 'view' => 'view',
            default => $this->format,
        };

        if ($drawnBy === 'date') {
            $options = array_values(array_intersect($options, ['limit', 'words']));
        }

        if ($drawnBy !== 'text' && $options !== []) {
            throw new InvalidArgumentException("The column [{$this->name}] is drawn by {$drawnBy}(), so it cannot take {$options[0]}(): limit, words, lineClamp, wrap and tooltip are for text columns (a date takes lineClamp, wrap and tooltip).");
        }

        if ($this->textColor !== null && $drawnBy === 'badge') {
            throw new InvalidArgumentException("The column [{$this->name}] is a badge, so it cannot take color(): a badge is coloured by badge([value => color]).");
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
     * The line under (or above) a row's value: the given text (a translation key or a plain string), or the
     * closure's for the record; null without one.
     *
     * @return Closure(Model): ?string|null
     */
    private function descriptionReader(): ?Closure
    {
        $description = $this->description;

        if ($description instanceof Closure) {
            return fn (Model $record): ?string => $this->text($description($record));
        }

        return $description !== null ? fn (): string => VendorTranslations::label($description) : null;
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
    protected function with(): array|Closure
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
    protected function sort(): ?Closure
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
            'image' => fn (Model $record): Htmlable => view($view.'image', $this->imageData($record)),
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

    /**
     * The classes of a text column's value: its weight, size and color; null without them.
     */
    private function textClasses(): ?string
    {
        $classes = array_filter([
            match ($this->weight) {
                'medium' => 'font-medium',
                'semibold' => 'font-semibold',
                'bold' => 'font-bold',
                default => null,
            },
            match ($this->size) {
                'xs' => 'text-xs',
                'sm' => 'text-sm',
                'base' => 'text-base',
                'lg' => 'text-lg',
                default => null,
            },
            match ($this->textColor) {
                'gray' => 'text-zinc-500 dark:text-zinc-400',
                'primary' => 'text-accent-content',
                'danger' => 'text-red-600 dark:text-red-400',
                'success' => 'text-green-600 dark:text-green-400',
                'warning' => 'text-amber-600 dark:text-amber-400',
                default => null,
            },
        ]);

        return $classes === [] ? null : implode(' ', $classes);
    }

    /**
     * What `columns/image` draws for a record: the address of its image (a URL or a site path as stored, a media id's
     * thumbnail read with the page, else `defaultImageUrl()`), or the placeholder; the size, the shape and the extra
     * attributes.
     *
     * @return array<string, mixed>
     */
    private function imageData(Model $record): array
    {
        $state = data_get($record, $this->name);
        $url = null;

        if (is_string($state) && preg_match('~\A(https?://|/(?![/\\\\]))~i', $state) === 1) {
            $url = $state;
        } elseif (is_numeric($state)) {
            $media = $record->getRelationValue($this->mediaRelation());
            $url = $media instanceof Media ? $media->thumbUrl() : null;
        }

        $url ??= $this->defaultImageUrl;
        $placeholder = null;

        if ($url === null && $this->placeholder !== null) {
            [$icon, $text] = $this->placeholder;
            $placeholder = [$icon instanceof Closure ? $icon($record) : $icon, $text instanceof Closure ? $text($record) : $text];
        }

        $sized = $this->imageWidth !== null || $this->imageHeight !== null;
        $equal = $this->square || $this->circular;
        $width = $this->imageWidth ?? ($equal ? $this->imageHeight : null) ?? 'auto';
        $height = $this->imageHeight ?? ($equal ? $this->imageWidth : null) ?? 'auto';

        return [
            'url' => $url,
            'style' => $sized ? "width: {$width}; height: {$height}" : null,
            'shape' => match (true) {
                $this->circular => 'rounded-full',
                $this->imageWidth === '100%' => '',
                default => 'rounded-md',
            },
            'sized' => $sized,
            // a box of the image's own shape fills it; a free one (a width or a height alone) keeps the image whole
            'cover' => ! $sized || $equal,
            'wide' => $this->imageWidth === '100%',
            'placeholder' => $placeholder,
            'attributes' => $this->extraImgAttributes,
        ];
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
