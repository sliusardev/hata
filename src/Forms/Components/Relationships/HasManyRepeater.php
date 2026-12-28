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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany as HasManyRelation;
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
 * A table of related records under the parent, with their own pages and actions, is a relation manager
 * (`Hata\Resources\Resource::getRelations()`), not a field.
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
     * The model's relation the rows belong to.
     */
    public string $relation = '';

    /**
     * The changes of its row actions (`add`, `delete`, `reorder`), from the repeater's `addAction()` …
     *
     * @var array<string, Closure>
     */
    public array $rowActionModifiers = [];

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

    /**
     * Whether the rows belong to the group of translations, not to one record of it.
     */
    public bool $isSharedByTranslations = false;

    public int $minRows = 0;

    public int $maxRows = 100;

    /**
     * The row actions' changes, then the field's own actions.
     *
     * @internal the action runner
     *
     * @return array<array-key, mixed>
     */
    public function actionMap(): array
    {
        return [...$this->rowActionModifiers, ...parent::actionMap()];
    }

    /**
     * The repeater as the rows of the model's `hasMany` relation, carrying what was set on it (label, helper text,
     * rules, side column, sub-fields, `minItems()`, `maxItems()`).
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
     * Whether the rows change places (Filament's name): `false` draws no drag handle and no up and down buttons, and the
     * page refuses a move. A read-only form draws neither anyway.
     */
    public function reorderable(bool $condition = true): static
    {
        $this->isReorderable = $condition;

        return $this;
    }

    /**
     * The child's column that keeps the rows in the order the form shows them (`sort` unless named); a drag rewrites
     * it.
     */
    public function orderColumn(string $column = 'sort'): static
    {
        $this->orderColumn = $column;

        return $this;
    }

    /**
     * The rows belong to the whole group of translations: one set for every language (a product's variants with their
     * prices), seen and edited from each. The relation is keyed by the model's group column
     * (`hasMany(Variant::class, 'product_group', 'translation_group')`), and the resource keeps its groups
     * (`allowsTranslationRegrouping()` returns false), or a record leaving its group would lose the rows; both are
     * checked when the resource is registered. A new translation, empty or a copy, opens with the group's rows and
     * saves them as they are; a user who may not edit its source sees them locked. The rows go with the group's last
     * record deleted for good (`SharedRows`).
     */
    public function sharedByTranslations(bool $condition = true): static
    {
        $this->isSharedByTranslations = $condition;

        return $this;
    }

    /**
     * The fewest rows the form takes (none unless set). A new record then needs its rows, from code too; a save of a
     * stored record that does not name them keeps the ones it has.
     *
     * @throws InvalidArgumentException when `$rows` is below 0
     */
    public function minItems(int $rows): static
    {
        $this->minRows = $rows >= 0 ? $rows : throw new InvalidArgumentException("The field [{$this->name}] takes minItems() of 0 or more, not {$rows}.");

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
     * What is wrong with the declared sub-fields, or null: a kind a row may not hold, a name declared twice, or a
     * sub-field named `id` or like the order column (both set by Hata).
     */
    public function problemWithSubFields(): ?string
    {
        $names = [];

        foreach ($this->subFields as $field) {
            $problem = match (true) {
                ! $this->takesOwnLine($field) && ! array_any(self::SUB_FIELDS, fn (string $kind): bool => $field instanceof $kind) => 'is a '.class_basename($field).', which a row may not hold (TextInput, Textarea, DatePicker, Toggle, Select, ColorPicker)',
                $field->name === 'id' => 'is named id, which Hata keeps',
                $field->name === $this->orderColumn => 'is named like the order column, which Hata sets',
                in_array($field->name, $names, true) => 'is declared twice',
                default => self::problemInOwnRow($field),
            };

            if ($problem !== null) {
                return "The sub-field [{$field->name}] {$problem}";
            }

            $names[] = $field->name;
        }

        return null;
    }

    /**
     * Whether the sub-field is of a site's or a module's own kind, drawn by its own view: what it takes is not known here, so
     * it has a line of the row to itself. Its value is one column's, a list too where the child casts it.
     */
    public function takesOwnLine(Field $field): bool
    {
        return ! str_starts_with($field->viewName(), 'hata::');
    }

    /**
     * What a row of a table refuses in a sub-field: as any row (`Field::problemInRow()`), but `unique()`, which here has
     * a table to check (`uniqueSubFields()`).
     */
    private static function problemInOwnRow(Field $field): ?string
    {
        if ($field instanceof TextInput && $field->isUnique) {
            $field = clone $field;
            $field->isUnique = false;
        }

        return $field->problemInRow();
    }

    /**
     * The sub-fields whose value no other row of the table may hold (`TextInput::unique()`: a variant's `sku`).
     *
     * @return list<TextInput>
     */
    public function uniqueSubFields(): array
    {
        return array_values(array_filter($this->subFields, fn (Field $field): bool => $field instanceof TextInput && $field->isUnique));
    }

    /**
     * A row of the form as a new row of another record: without its id, and a `unique()` sub-field as an empty row's.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function copiedRow(array $row): array
    {
        $row = ['id' => null, ...array_diff_key($row, ['id' => true])];

        foreach ($this->uniqueSubFields() as $field) {
            $row[$field->name] = $field->formValueOf(null, false);
        }

        return $row;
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
     * The record's children in the form's order (the order column, then the key): one query, with `$lock` a locking one.
     *
     * @return list<Model>
     */
    public function children(Model $record, bool $lock = false): array
    {
        $relation = $this->relationOf($record);
        $query = $relation->getQuery();

        if ($this->orderColumn !== null) {
            $query->orderBy($relation->getRelated()->qualifyColumn($this->orderColumn));
        }

        if ($lock) {
            $query->lockForUpdate();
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
     * The rules of the rows at an attribute (`children.specs`): `minItems()` to `maxItems()` rows, each an array, a row's
     * `id` an integer used once, and each sub-field's rules in every row (`children.specs.*.value`). Whether an id names
     * a child of the record is checked by the form (`ResourceForm::rules()`).
     *
     * @return array<string, list<mixed>|NestedRules>
     */
    public function rulesAt(string $attribute): array
    {
        $rules = [
            $attribute => ['sometimes', 'array', 'list', ...($this->minRows > 0 ? ["min:{$this->minRows}"] : []), "max:{$this->maxRows}"],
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

    /**
     * Its rows are saved with the record by the resource's form page, which a relation manager's dialog is not.
     */
    protected function problemInRelationManager(): ?string
    {
        return "is a relationship Repeater (rows saved with the record by its resource's form page), which a relation manager's dialog cannot save. Remove it, or let the manager open the related resource's pages (remove form()).";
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
        return 'hata::partials.admin.resources.fields.has-many-rows';
    }
}
