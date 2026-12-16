<?php

namespace Hata\Forms\Components\Relationships;

use Closure;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RowPlace;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\TableColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany as HasManyRelation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\NestedRules;
use InvalidArgumentException;

/**
 * A resource's field holding the rows of a `hasMany` relation, edited inside the parent's form
 * (`Repeater::make('specs')->relationship()->schema([...])`, named by the model's relation; `relationship('specs')`
 * names it when the field is named otherwise): a card of rows, each the values of the declared sub-fields, saved with
 * the parent in one transaction (new rows inserted, changed ones updated, removed ones deleted). The sub-fields are the
 * scalar kinds (`SUB_FIELDS`); `orderColumn()` keeps the rows' order in a column. Made by `Repeater::relationship()`,
 * never by a site directly: an internal class, so that a content type's `Repeater` (rows stored as JSON) and this one
 * (rows of another table) never share code paths.
 * The form holds `children[<relation>]` as `list<array{id: ?int, …sub-field values}>`; a row's `id` only finds a
 * child of the record being saved, and the foreign key and the order column are set by Hata.
 *
 * With `asList()` the field is instead a read-only card of the related records on the parent's edit page (not on the
 * create page): the first `LIST_COLUMNS` columns of the related model's resource, `LIST_PER_PAGE` rows a page under
 * the page name `<relation>_page`, each linked to its edit page, and an Add button to the related resource's create
 * page with the foreign key in the query string. Such a field is neither edited nor validated nor saved, needs no
 * `schema()`, and its related model must have a resource (checked by `Resources` when the resource is first found).
 *
 * Nothing here touches the database or reads the relation at registration.
 *
 * @internal
 */
class HasManyRepeater extends Field
{
    /**
     * The field kinds a row may hold.
     */
    public const array SUB_FIELDS = [TextInput::class, Textarea::class, DatePicker::class, Toggle::class, Select::class, ColorPicker::class];

    /**
     * How many of the related resource's columns a related list shows.
     */
    public const int LIST_COLUMNS = 3;

    /**
     * The related records a related list shows per page.
     */
    public const int LIST_PER_PAGE = 10;

    /**
     * The model's relation the rows belong to.
     */
    public string $relation = '';

    /**
     * @var list<Field>
     */
    public array $subFields = [];

    /**
     * The child's column that keeps the rows' order (0, 1, …), if any.
     */
    public ?string $orderColumn = null;

    /**
     * Whether the rows change places: a drag by the handle and the up and down buttons (on by default, as Filament's).
     */
    public bool $isReorderable = true;

    public int $maxRows = 100;

    /**
     * Whether the field is a read-only list of the related records (`asList()`) rather than rows edited in the form.
     */
    public bool $isList = false;

    /**
     * The repeater as the rows of the model's `hasMany` relation, carrying what was set on it (label, helper text,
     * rules, side column, sub-fields, `maxItems()`).
     *
     * @param  string  $relation  the name of the model's `hasMany` relation
     */
    public static function from(Repeater $repeater, string $relation): static
    {
        $field = new static($repeater->name);

        foreach (get_object_vars($repeater) as $property => $value) {
            if ($property !== 'name' && $property !== 'maxRows' && property_exists($field, $property)) {
                $field->{$property} = $value;
            }
        }

        if ($repeater->maxRowsGiven) {
            $field->maxRows = $repeater->maxRows;
        }

        $field->relation = $relation;

        return $field;
    }

    /**
     * The model's relation the rows belong to (by default the one named like the field).
     */
    public function relationship(?string $name = null): static
    {
        $this->relation = $name ?? $this->name;

        return $this;
    }

    /**
     * The sub-fields of every row; the kinds and names are checked when the resource is registered
     * (`problemWithSubFields()`).
     *
     * @param  list<Field>  $fields
     */
    public function schema(array $fields): static
    {
        $this->subFields = $fields;

        return $this;
    }

    /**
     * The child's column that keeps the rows in the order the form shows them (`sort` unless named); a drag rewrites
     * it.
     */
    /**
     * Whether the rows change places (Filament's name): `false` draws no drag handle and no up and down buttons, and the
     * page refuses a move. A read-only form draws neither anyway.
     */
    public function reorderable(bool $condition = true): static
    {
        $this->isReorderable = $condition;

        return $this;
    }

    public function orderColumn(string $column = 'sort'): static
    {
        $this->orderColumn = $column;

        return $this;
    }

    /**
     * The most rows the form takes (100 unless set).
     */
    public function maxItems(int $rows): static
    {
        $this->maxRows = max(1, $rows);

        return $this;
    }

    /**
     * Shows the related records as a read-only list on the parent's edit page instead of rows edited in the form.
     */
    public function asList(): static
    {
        $this->isList = true;

        return $this;
    }

    /**
     * The name of the related list's page in the page's state and its address (`machines_page`).
     */
    public function pageName(): string
    {
        return $this->relation.'_page';
    }

    /**
     * The columns of a related list: the first `LIST_COLUMNS` of the related resource's `table()`, as its list draws
     * them.
     *
     * @return list<TableColumn>
     */
    public function listColumns(Resource $related): array
    {
        $columns = [];

        foreach (array_slice($related->tableColumns(), 0, self::LIST_COLUMNS) as $index => $column) {
            $columns[] = $column->toTableColumn($related, ($index + 1) * 10);
        }

        return $columns;
    }

    /**
     * One page of the record's related records for a related list: the relation within the related resource's
     * `getEloquentQuery()`, with the columns' eager loads, in the related resource's default order. The count and the page
     * query, and one query per eager load, whatever the number of records.
     *
     * @param  list<TableColumn>  $columns
     * @return LengthAwarePaginator<int, Model>
     */
    public function relatedPage(Model $record, Resource $related, array $columns): LengthAwarePaginator
    {
        $relation = $this->relationOf($record);
        $query = $related->recordQuery()->where($relation->getQualifiedForeignKeyName(), $relation->getParentKey());

        foreach ($columns as $column) {
            if ($column->with instanceof Closure) {
                ($column->with)($query);
            } elseif ($column->with !== []) {
                $query->with($column->with);
            }
        }

        [$sort, $direction] = $related->defaultSort();
        $model = $query->getModel();
        $query->orderBy($model->qualifyColumn($sort), $direction);

        if ($sort !== $model->getKeyName()) {
            $query->orderBy($model->getQualifiedKeyName(), $direction);
        }

        /** @var LengthAwarePaginator<int, Model> */
        return $query->paginate(self::LIST_PER_PAGE, ['*'], $this->pageName());
    }

    /**
     * What is wrong with the declared sub-fields, or null: a kind a row may not hold, a name declared twice, or a
     * sub-field named `id` or like the order column (both set by Hata).
     */
    public function problemWithSubFields(): ?string
    {
        $names = [];

        foreach ($this->subFields as $field) {
            $problem = match (true) {
                ! array_any(self::SUB_FIELDS, fn (string $kind): bool => $field instanceof $kind) => 'is a '.class_basename($field).', which a row may not hold (TextInput, Textarea, DatePicker, Toggle, Select, ColorPicker)',
                $field->name === 'id' => 'is named id, which Hata keeps',
                $field->name === $this->orderColumn => 'is named like the order column, which Hata sets',
                in_array($field->name, $names, true) => 'is declared twice',
                default => $field->problemInRow(),
            };

            if ($problem !== null) {
                return "The sub-field [{$field->name}] {$problem}";
            }

            $names[] = $field->name;
        }

        return null;
    }

    /**
     * The relation of the model (a record, or a new model for its names); builds it without a query.
     *
     * @return HasManyRelation<Model, Model>
     *
     * @throws InvalidArgumentException when the model has no `hasMany` relation of the field's name
     */
    public function relationOf(Model $model): HasManyRelation
    {
        $relation = method_exists($model, $this->relation) ? $model->{$this->relation}() : null;

        if (! $relation instanceof HasManyRelation) {
            throw new InvalidArgumentException('The model ['.$model::class."] has no hasMany relation [{$this->relation}].");
        }

        return $relation;
    }

    /**
     * The record's children in the form's order (the order column, then the key): one query.
     *
     * @return list<Model>
     */
    public function children(Model $record): array
    {
        $relation = $this->relationOf($record);
        $query = $relation->getQuery();

        if ($this->orderColumn !== null) {
            $query->orderBy($relation->getRelated()->qualifyColumn($this->orderColumn));
        }

        return array_values($query->orderBy($relation->getRelated()->getQualifiedKeyName())->get()->all());
    }

    /**
     * A row of the form: the child's id (null for a new row) and its sub-fields' form values (a new row's from their
     * defaults).
     *
     * @param  Closure(mixed): mixed  $stored  turns an attribute into the value the fields store
     * @return array<string, mixed>
     */
    public function formRow(?Model $child, Closure $stored): array
    {
        $row = ['id' => $child === null ? null : (int) $child->getKey()];

        foreach ($this->subFields as $field) {
            $row[$field->name] = $field->formValueOf($child === null ? null : $stored($child->getAttribute($field->name)), $child !== null);
        }

        return $row;
    }

    /**
     * The rules of the rows at an attribute (`children.specs`): at most `maxItems()` rows, each an array, a row's `id`
     * an integer used once, and each sub-field's rules in every row (`children.specs.*.value`). Whether an id names
     * a child of the record is checked by the form (`ResourceForm::rules()`).
     *
     * @return array<string, list<mixed>|NestedRules>
     */
    public function rulesAt(string $attribute): array
    {
        $rules = [
            $attribute => ['sometimes', 'array', 'list', "max:{$this->maxRows}"],
            "{$attribute}.*" => ['array'],
            "{$attribute}.*.id" => ['nullable', 'integer', 'distinct'],
        ];

        foreach ($this->subFields as $field) {
            $rules = [...$rules, ...$field->rulesAt("{$attribute}.*.{$field->name}")];
        }

        return $rules;
    }

    public function canBeShared(): bool
    {
        return false;
    }

    public function canSitIn(RowPlace $place): bool
    {
        return false;
    }

    public function usableInThemeSettings(): bool
    {
        return false;
    }

    public function onlyInResources(): bool
    {
        return true;
    }

    public function view(): string
    {
        return $this->isList ? 'hata::partials.admin.resources.fields.has-many-list' : 'hata::partials.admin.resources.fields.has-many-rows';
    }
}
