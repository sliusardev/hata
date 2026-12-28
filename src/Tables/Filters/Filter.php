<?php

namespace Hata\Tables\Filters;

use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Exception;
use Hata\Pages\Page;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\TableFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Stringable;
use UnitEnum;

/**
 * One filter of a resource's list, described in `Resource::filters()` and compiled to a `TableFilter` (a select)
 * under the resource's target. A filter is one of the kinds, named as in Filament: `SelectFilter` (a fixed list of
 * values with `options()`, or a `belongsTo` or `belongsToMany` relation's records with `relationship()`), `TernaryFilter` (a yes/no
 * attribute) and Hata's own `DateFilter` (a preset range of dates). The same definitions filter a page's table
 * (`Hata\Pages\Page::filters()`), of a model's records or of an array's (each kind but the relation filter has an
 * applier for each).
 */
abstract class Filter
{
    /**
     * The most related records a relation filter lists; a relation with more needs the site's own `TableFilter`.
     */
    public const int RELATION_LIMIT = 200;

    /**
     * The ranges of a date filter.
     */
    public const array DATE_RANGES = ['today', '7d', '30d', 'year'];

    protected ?string $label = null;

    /**
     * Whether Clear filters keeps the filter's value (`persistsOnClear()`).
     */
    protected bool $persistsOnClear = false;

    /**
     * Whether the filter narrows the rows only, not the tab counts or "Empty the trash" (`rowsOnly()`).
     */
    protected bool $rowsOnly = false;

    /**
     * How the filter narrows the list: `select`, `toggle`, `relation` or `date`.
     */
    protected string $kind = 'select';

    /**
     * @var array<array-key, string>
     */
    protected array $options = [];

    /**
     * The `belongsTo` or `belongsToMany` relation a relation filter reads (by default the filter's name).
     */
    protected ?string $relation = null;

    /**
     * `SelectFilter::query()`.
     *
     * @var (Closure(Builder<*>, string): mixed)|null
     */
    protected ?Closure $queryCallback = null;

    protected string $titleAttribute = 'name';

    /**
     * Narrows or orders the related records a relation filter offers.
     *
     * @var (Closure(Builder<Model>): mixed)|null
     */
    protected ?Closure $modifyQuery = null;

    /**
     * Names each related record of a relation filter (read as models then), instead of the title attribute.
     *
     * @var (Closure(Model): string)|null
     */
    protected ?Closure $optionLabelFromRecord = null;

    /**
     * @param  string  $name  the attribute filtered (a relation filter: its key)
     */
    final protected function __construct(public readonly string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * A translation key or a plain string; by default the site's `hata_resources.<key>.fields.<name>` (on a page: `hata_pages.<key>.fields.<name>`).
     */
    public function label(string $key): static
    {
        $this->label = $key;

        return $this;
    }

    /**
     * Keeps the filter's value when the list's filters are cleared: the filter says what the list is about (a type of
     * records), so it does not count as filtering either.
     */
    public function persistsOnClear(bool $condition = true): static
    {
        $this->persistsOnClear = $condition;

        return $this;
    }

    /**
     * Narrows the rows shown only: the Publication tabs' counts and "Empty the trash" ignore it (a filter about where
     * a record sits rather than which records the list is about).
     */
    public function rowsOnly(bool $condition = true): static
    {
        $this->rowsOnly = $condition;

        return $this;
    }

    /**
     * The filter as the list registries hold it.
     */
    public function toTableFilter(Resource|Page|RelationManager $owner, int $order): TableFilter
    {
        if ($this->kind === 'select' && $this->options === []) {
            throw new InvalidArgumentException("The SelectFilter [{$this->name}] of [{$owner->key()}] offers nothing: give it options() or relationship().");
        }

        return new TableFilter(
            key: $this->name,
            // a relation manager without a related resource has no site lines of its own: the name made readable
            label: $this->label ?? ($owner instanceof RelationManager ? Str::headline($this->name) : $owner->translationKey("fields.{$this->name}")),
            options: $this->optionsReader($owner),
            apply: $this->queryCallback ?? $this->applier($owner),
            order: $order,
            applyToCollection: $this->collectionApplier(),
            persistsOnClear: $this->persistsOnClear,
            rowsOnly: $this->rowsOnly,
        );
    }

    /**
     * Whether the filter reads a relation's records (`SelectFilter::relationship()`) or has a `query()` of its own: it needs a query, so a table of
     * array records refuses it.
     */
    public function isRelation(): bool
    {
        return $this->kind === 'relation' || $this->queryCallback !== null;
    }

    /**
     * How the filter narrows a table of array records, on each row's raw value: a select keeps the rows equal to the
     * option, a ternary the truthy or the falsy ones, a date filter those in the range (a date without a time compared
     * as a calendar day of the admin's timezone). A relation filter has none.
     *
     * @return (Closure(array<string, mixed>, string): bool)|null
     */
    private function collectionApplier(): ?Closure
    {
        return match ($this->kind) {
            'select' => fn (array $row, string $value): bool => self::scalarText(data_get($row, $this->name)) === $value,
            'toggle' => fn (array $row, string $value): bool => (bool) data_get($row, $this->name) === ($value === '1'),
            'date' => function (array $row, string $value): bool {
                $state = data_get($row, $this->name);
                [$start, $now] = self::dateRange($value);

                if ($state instanceof CarbonInterface) {
                    return $state->betweenIncluded($start, $now->endOfDay());
                }

                $text = self::scalarText($state);

                if ($text === null || $text === '') {
                    return false;
                }

                if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $text) === 1) {
                    return $text >= $start->toDateString() && $text <= $now->toDateString();
                }

                try {
                    return Date::parse($text)->betweenIncluded($start, $now->endOfDay());
                } catch (Exception) {
                    return false; // not a date: outside every range
                }
            },
            default => null,
        };
    }

    /**
     * The start of a date range and now, in the admin's timezone.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private static function dateRange(string $range): array
    {
        $now = Date::now((string) config('hata.panel.timezone'))->toImmutable();

        return [match ($range) {
            '7d' => $now->subDays(7)->startOfDay(),
            '30d' => $now->subDays(30)->startOfDay(),
            'year' => $now->startOfYear(),
            default => $now->startOfDay(),
        }, $now];
    }

    private static function scalarText(mixed $value): ?string
    {
        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof UnitEnum => $value->name,
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value), $value instanceof Stringable => (string) $value,
            default => null,
        };
    }

    /**
     * @return Closure(mixed): array<array-key, string>
     */
    private function optionsReader(Resource|Page|RelationManager $owner): Closure
    {
        return match ($this->kind) {
            'select' => fn (): array => $this->options,
            'toggle' => fn (): array => ['1' => 'hata::resources.filters.toggle.yes', '0' => 'hata::resources.filters.toggle.no'],
            'date' => fn (): array => array_combine(self::DATE_RANGES, array_map(fn (string $range): string => "hata::resources.filters.date.{$range}", self::DATE_RANGES)),
            default => function () use ($owner): array {
                $relation = $this->relationOf($owner);
                $related = $relation->getRelated();
                $key = $relation instanceof BelongsTo ? $relation->getOwnerKeyName() : $relation->getRelatedKeyName();
                $query = $related->newQuery();

                if ($this->modifyQuery !== null) {
                    ($this->modifyQuery)($query);
                }

                if (($query->getQuery()->orders ?? []) === []) {
                    $query->orderBy($related->qualifyColumn($this->titleAttribute));
                }

                $query->limit(self::RELATION_LIMIT);
                $label = $this->optionLabelFromRecord;

                if ($label !== null) {
                    $options = [];

                    foreach ($query->get() as $record) {
                        $options[(string) $record->getAttribute($key)] = (string) $label($record);
                    }

                    return $options;
                }

                /** @var array<array-key, string> */
                return $query
                    ->pluck($this->titleAttribute, $key)
                    ->map(fn (mixed $label): string => (string) $label)
                    ->all();
            },
        };
    }

    /**
     * @return Closure(Builder<*>, string): mixed
     */
    private function applier(Resource|Page|RelationManager $owner): Closure
    {
        return match ($this->kind) {
            'select' => function (Builder $query, string $value): void {
                $query->where($query->qualifyColumn($this->name), $value);
            },
            'toggle' => function (Builder $query, string $value): void {
                $query->where($query->qualifyColumn($this->name), $value === '1');
            },
            'relation' => function (Builder $query, string $value) use ($owner): void {
                $relation = $this->relationOf($owner);

                if ($relation instanceof BelongsTo) {
                    $query->where($query->qualifyColumn($relation->getForeignKeyName()), $value);

                    return;
                }

                // a `belongsToMany`: the records holding the chosen related record
                $query->whereHas($relation->getRelationName(), fn (Builder $related) => $related->where($relation->getRelated()->qualifyColumn($relation->getRelatedKeyName()), $value));
            },
            default => function (Builder $query, string $value): void {
                [$start, $now] = self::dateRange($value);

                $column = $query->qualifyColumn($this->name);

                // A date without a time is a calendar day of the admin's timezone, compared as a day (the `date` cast
                // may store it with a midnight time); a datetime is stored in UTC, so the period's bounds are converted.
                if ($query->getModel()->hasCast($this->name, ['date', 'immutable_date'])) {
                    $query->whereDate($column, '>=', $start->toDateString())->whereDate($column, '<=', $now->toDateString());

                    return;
                }

                $query->whereBetween($column, [$start->utc(), $now->endOfDay()->utc()]);
            },
        };
    }

    /**
     * @return BelongsTo<Model, Model>|BelongsToMany<Model, Model>
     */
    private function relationOf(Resource|Page|RelationManager $owner): BelongsTo|BelongsToMany
    {
        $model = $owner->newModel();
        $name = $this->relation ?? $this->name;
        $relation = method_exists($model, $name) ? $model->{$name}() : null;

        if (! $relation instanceof BelongsTo && ! $relation instanceof BelongsToMany) {
            throw new InvalidArgumentException("The relation filter [{$this->name}] of [{$owner->key()}] needs a BelongsTo or BelongsToMany relation [{$name}].");
        }

        return $relation;
    }
}
