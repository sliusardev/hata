<?php

namespace Hata\Resources\Tables;

use Closure;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\TableFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

/**
 * One filter of a resource's list, described in `Resource::filters()` and compiled to a `TableFilter` (a select)
 * under the resource's target: a fixed list of values, a yes/no toggle, a `BelongsTo` relation's records, or a
 * preset range of dates.
 */
class Filter
{
    /**
     * The most related records a relation filter lists; a relation with more needs the site's own `TableFilter`.
     */
    public const int RELATION_LIMIT = 200;

    /**
     * The ranges of a date filter.
     */
    public const array DATE_RANGES = ['today', '7d', '30d', 'year'];

    private ?string $label = null;

    /**
     * @param  'select'|'toggle'|'relation'|'date'  $kind
     * @param  array<array-key, string>  $options
     */
    final protected function __construct(
        public readonly string $kind,
        public readonly string $name,
        private readonly array $options = [],
        private readonly string $display = 'name',
    ) {}

    /**
     * The attribute equal to one of the values (value => label: a translation key or a plain string).
     *
     * @param  array<array-key, string>  $options
     */
    public static function select(string $attribute, array $options): static
    {
        return new static('select', $attribute, $options);
    }

    /**
     * A boolean attribute, yes or no.
     */
    public static function toggle(string $attribute): static
    {
        return new static('toggle', $attribute);
    }

    /**
     * A `BelongsTo` relation's records by their display column, at most `RELATION_LIMIT` of them.
     */
    public static function relation(string $relation, string $display = 'name'): static
    {
        return new static('relation', $relation, display: $display);
    }

    /**
     * A date attribute within today, the last 7 or 30 days, or this year (in the admin's timezone).
     */
    public static function date(string $attribute): static
    {
        return new static('date', $attribute);
    }

    /**
     * A translation key or a plain string; by default the site's `hata_resources.<key>.fields.<name>`.
     */
    public function label(string $key): static
    {
        $this->label = $key;

        return $this;
    }

    /**
     * The filter as the list registries hold it.
     */
    public function toTableFilter(Resource $resource, int $order): TableFilter
    {
        return new TableFilter(
            key: $this->name,
            label: $this->label ?? "hata_resources.{$resource->key()}.fields.{$this->name}",
            options: $this->optionsReader($resource),
            apply: $this->applier($resource),
            order: $order,
        );
    }

    /**
     * @return Closure(mixed): array<array-key, string>
     */
    private function optionsReader(Resource $resource): Closure
    {
        return match ($this->kind) {
            'select' => fn (): array => $this->options,
            'toggle' => fn (): array => ['1' => 'hata::resources.filters.toggle.yes', '0' => 'hata::resources.filters.toggle.no'],
            'date' => fn (): array => array_combine(self::DATE_RANGES, array_map(fn (string $range): string => "hata::resources.filters.date.{$range}", self::DATE_RANGES)),
            default => function () use ($resource): array {
                $relation = $this->belongsTo($resource);
                $related = $relation->getRelated();

                /** @var array<array-key, string> */
                return $related->newQuery()
                    ->orderBy($related->qualifyColumn($this->display))
                    ->limit(self::RELATION_LIMIT)
                    ->pluck($this->display, $relation->getOwnerKeyName())
                    ->map(fn (mixed $label): string => (string) $label)
                    ->all();
            },
        };
    }

    /**
     * @return Closure(Builder<*>, string): mixed
     */
    private function applier(Resource $resource): Closure
    {
        return match ($this->kind) {
            'select' => function (Builder $query, string $value): void {
                $query->where($query->qualifyColumn($this->name), $value);
            },
            'toggle' => function (Builder $query, string $value): void {
                $query->where($query->qualifyColumn($this->name), $value === '1');
            },
            'relation' => function (Builder $query, string $value) use ($resource): void {
                $query->where($query->qualifyColumn($this->belongsTo($resource)->getForeignKeyName()), $value);
            },
            default => function (Builder $query, string $value): void {
                $now = Date::now((string) config('hata.admin.timezone'))->toImmutable();
                $start = match ($value) {
                    '7d' => $now->subDays(7)->startOfDay(),
                    '30d' => $now->subDays(30)->startOfDay(),
                    'year' => $now->startOfYear(),
                    default => $now->startOfDay(),
                };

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
     * @return BelongsTo<Model, Model>
     */
    private function belongsTo(Resource $resource): BelongsTo
    {
        $model = $resource->newModel();
        $relation = method_exists($model, $this->name) ? $model->{$this->name}() : null;

        if (! $relation instanceof BelongsTo) {
            throw new InvalidArgumentException("The relation filter [{$this->name}] of the resource [{$resource->key()}] needs a BelongsTo relation of that name.");
        }

        return $relation;
    }
}
