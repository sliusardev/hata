<?php

namespace Hata\Exports;

use Closure;
use DateTimeInterface;
use Hata\Resources\Resource;
use Hata\Support\Evaluator;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One column of an exported file (Filament's `ExportColumn`): the record's attribute of its name, a relation's through a
 * dot (`maker.name`, read once per chunk), or what `state()` gives. Closures are given `$record`, and `$state` where
 * there is one.
 */
final class ExportColumn
{
    private ?string $label = null;

    private bool $translatesLabel = true;

    private ?Closure $state = null;

    private ?Closure $format = null;

    private ?Closure $columns = null;

    private bool $enabled = true;

    private function __construct(public readonly string $name) {}

    public static function make(string $name): self
    {
        return new self($name);
    }

    /**
     * The column's heading, a translation key or a text; without one the resource's `fields.<name>` line, as in the
     * list (`maker.name` is headed by `fields.maker`), else the name in words.
     * `translate: false` prints the text as it is: for a heading that comes from data.
     */
    public function label(string $label, bool $translate = true): self
    {
        $this->label = $label;
        $this->translatesLabel = $translate;

        return $this;
    }

    /**
     * The value itself, in place of the record's attribute: `fn (Order $record) => $record->total()`.
     */
    public function state(Closure $state): self
    {
        $this->state = $state;

        return $this;
    }

    /**
     * Changes the value for the file: `fn (OrderStatus $state) => $state->label()`. Not called for null.
     */
    public function formatStateUsing(Closure $format): self
    {
        $this->format = $format;

        return $this;
    }

    /**
     * Whether the dialog opens with the column ticked.
     */
    public function enabledByDefault(bool $condition = true): self
    {
        $this->enabled = $condition;

        return $this;
    }

    /**
     * Several columns in place of this one, known only from the records (Hata's own: the fields of a form's messages):
     * the closure is given the export's `$query`, once, before the first row. An empty list keeps the column itself.
     *
     * @param  Closure(Builder<Model>): list<self>  $columns
     */
    public function columnsUsing(Closure $columns): self
    {
        $this->columns = $columns;

        return $this;
    }

    public function isEnabledByDefault(): bool
    {
        return $this->enabled;
    }

    public function heading(Resource $resource): string
    {
        if ($this->label !== null) {
            return $this->translatesLabel ? VendorTranslations::label($this->label) : $this->label;
        }

        // a relation's column is headed by the relation's line, as in the list
        foreach ([$this->name, Str::beforeLast($this->name, '.')] as $name) {
            $line = VendorTranslations::labelAt($resource->translationKey("fields.{$name}"));

            if ($line !== null) {
                return $line;
            }
        }

        return Str::headline(str_replace('.', ' ', $this->name));
    }

    /**
     * The relation the column reads (`maker` of `maker.name`), or null: a dot may lead into a JSON column too.
     */
    public function relation(Model $model): ?string
    {
        $path = Str::beforeLast($this->name, '.');

        return $this->state === null && $path !== $this->name && $model->isRelation(Str::before($path, '.')) ? $path : null;
    }

    public function valueFor(Model $record): mixed
    {
        $value = $this->state !== null
            ? Evaluator::evaluate($this->state, ['record' => $record], [Model::class => $record, $record::class => $record])
            : data_get($record, $this->name);

        if ($value === null) {
            return null;
        }

        return $this->format !== null
            ? Evaluator::evaluate($this->format, ['state' => $value, 'record' => $record], [Model::class => $record, $record::class => $record])
            : ($this->state !== null ? $value : $this->asCast($record, $value));
    }

    /**
     * What only the attribute's cast tells: a `date` has no time to shift, a `decimal` is a number though Laravel keeps it
     * as a text (a longer one than a spreadsheet's 15 digits stays a text).
     */
    private function asCast(Model $record, mixed $value): mixed
    {
        $owner = str_contains($this->name, '.') ? data_get($record, Str::beforeLast($this->name, '.')) : $record;
        $cast = $owner instanceof Model ? ($owner->getCasts()[Str::afterLast($this->name, '.')] ?? null) : null;

        return match (true) {
            ! is_string($cast) => $value,
            $value instanceof DateTimeInterface && preg_match('/^(immutable_)?date(:|$)/', $cast) === 1 => new DateOnly($value),
            is_string($value) && str_starts_with($cast, 'decimal') && is_numeric($value) && strlen($value) <= 16 => (float) $value,
            default => $value,
        };
    }

    /**
     * @param  Builder<Model>  $query
     * @return list<self>
     */
    public function expand(Builder $query): array
    {
        $columns = $this->columns === null ? [] : ($this->columns)($query);

        return $columns === [] ? [$this] : $columns;
    }
}
