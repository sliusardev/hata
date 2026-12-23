<?php

namespace Hata\Resources;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Components\Terms;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Search\IndexText;
use Hata\Support\Translation\VendorTranslations;
use Hata\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\NestedRules;
use InvalidArgumentException;
use LogicException;
use UnitEnum;
use WeakMap;

/**
 * A resource's form as the pages and `SaveRecord` use it: a `Hata\Forms\Form` (fields, columns, rules keyed
 * `data.<name>`, `stateFor()` of a record) with what needs the model: the rules of `unique()` fields, of relationship
 * `Select`s and of the rows of a `HasManyRepeater` (`children.<relation>.*.<sub>`), the rows of a record, the search
 * index and the site's labels (`hata_resources.<key>.fields.<name>`). Built once per resource instance (`for()`), so
 * `form()` runs once.
 *
 * A relationship `Select` (`BelongsToSelect`) is named by the relation's foreign key it writes (`data.maker_id`): the
 * form checks that once, the first time its fields are asked for, which reads the relation from a new model (no
 * query). Registration reads `declared()`, so it never does.
 *
 * A field named `column.key` (`specs.color`, as Filament addresses JSON attributes) lives in the model's JSON column
 * `column` (cast to `array`): its state is nested (`data.specs.color`, so are its rules and errors), it reads
 * `data_get($record->column, 'key')`, and a save writes the column whole with the declared keys set into what the
 * record holds, so the keys the form does not declare are kept (`dehydrate()`). The shared-values sync, change
 * detection and copies work on the column (`storageColumn()`); media usages and the search index on the field.
 */
class ResourceForm extends Form
{
    /**
     * @var WeakMap<\Hata\Resources\Resource, self>|null
     */
    private static ?WeakMap $forms = null;

    /**
     * The fields as the resource declares them, those of the sections and tabs in their place.
     *
     * @var list<Field>
     */
    private array $declared = [];

    /**
     * The names of the `searchable()` columns that are the model's own attributes, once asked for.
     *
     * @var list<string>|null
     */
    private ?array $searchableColumns = null;

    private function __construct(private readonly Resource $resource)
    {
        parent::__construct($resource->form(), FormPlace::Resource);

        $this->declared = $this->declaredFields();

        $this->labelsUsing(
            fn (Field $field): string => VendorTranslations::fieldLabel($this->labelKeyFor($field)),
            function (Placeholder $field) use ($resource): ?string {
                if ($field->labelKey !== null) {
                    return $field->heading();
                }

                $line = $resource->translationKey("fields.{$field->name}");

                return Lang::has($line) ? VendorTranslations::label($line) : null;
            },
            fn (Field $field): string => $field->labelKey ?? $resource->translationKey('fields.'.self::labelName($field)),
        );
    }

    public static function for(Resource $resource): self
    {
        self::$forms ??= new WeakMap;

        if (isset(self::$forms[$resource])) {
            return self::$forms[$resource];
        }

        $form = new self($resource);

        // a content type's form is checked as a resource's is at registration, the first time it is built, and kept
        // only once it passed: a form refused once is refused again
        if ($resource->kind() === ResourceKind::Content) {
            app(Resources::class)->checkForm($resource, $form->declared());
        }

        $form->followSlugFromTitle();

        return self::$forms[$resource] = $form;
    }

    /**
     * On a resource with public pages (`publicAddress()`, read here rather than through the registry, which may be
     * building this form), a new record's slug follows its title field (the form's first
     * `TextInput` that is not `numeric()`, the record title's column) as content's always did: the field gets
     * `afterStateUpdatedJs('followSlug($state)')` unless it declares its own. Browser-side; no query.
     */
    private function followSlugFromTitle(): void
    {
        if ($this->resource->publicAddress() === null) {
            return;
        }

        foreach ($this->fields() as $field) {
            if ($field instanceof TextInput && ! $field->isNumeric) {
                if ($field->afterStateUpdatedJs === null) {
                    $field->afterStateUpdatedJs('followSlug($state)');
                }

                return;
            }
        }
    }

    /**
     * The fields as the resource declares them, without reading any relation.
     *
     * @return list<Field>
     */
    public function declared(): array
    {
        return $this->declared;
    }

    /**
     * The fields written to the model's own attributes (the field's name is the attribute): every field but the
     * `HasManyRepeater` ones and those that hold no value (`Placeholder`, which is only drawn). The rules, the values, the save and
     * the search index read these.
     *
     * @return list<Field>
     */
    public function valueFields(): array
    {
        return array_values(array_filter(parent::valueFields(), fn (Field $field): bool => ! $field instanceof HasManyRepeater));
    }

    /**
     * The fields saved after the record: the `CheckboxList`s that do (`CheckboxList::savesRelationship()`: a
     * `belongsToMany` relation, or fixed options with `saveRelationshipsUsing()`) and a content type's `Terms`;
     * validated and filled like the other value fields, but never written to an attribute; `SaveRecord` saves them
     * after the record (`saveRelationship()`).
     *
     * @return list<CheckboxList|Terms>
     */
    public function relationshipLists(): array
    {
        return array_values(array_filter($this->fields(), fn (Field $field): bool => $field instanceof Terms || ($field instanceof CheckboxList && $field->savesRelationship())));
    }

    /**
     * `Form::dehydrate()` without the relationship `CheckboxList`s, which are no attribute of the model, and with the
     * fields of a JSON column (`column.key`) written into it: the column as the record holds it (none for a new
     * record) with each declared key set, so a key the form does not declare is kept.
     *
     * @param  array<array-key, mixed>  $state
     * @return array<string, mixed>
     */
    public function dehydrate(array $state, ?Model $record = null, ?FormContext $context = null): array
    {
        $stored = parent::dehydrate($this->flattened($state), $record, $context);

        foreach ($this->relationshipLists() as $field) {
            unset($stored[$field->name]);
        }

        $columns = [];

        foreach ($this->valueFields() as $field) {
            if (! array_key_exists($field->name, $stored) || ! str_contains($field->name, '.')) {
                continue;
            }

            $column = self::storageColumn($field);
            $columns[$column] ??= self::arrayOf($record?->getAttribute($column));
            Arr::set($columns[$column], self::storageKey($field), $stored[$field->name]);
            unset($stored[$field->name]);
        }

        return [...$stored, ...$columns];
    }

    /**
     * The state with each JSON column field's nested value (`['specs' => ['color' => …]]`) also under its own name
     * (`specs.color`), as `Form` reads a field's value by its name.
     *
     * @param  array<array-key, mixed>  $state
     * @return array<array-key, mixed>
     */
    private function flattened(array $state): array
    {
        foreach ($this->valueFields() as $field) {
            if (str_contains($field->name, '.') && ! array_key_exists($field->name, $state) && Arr::has($state, $field->name)) {
                $state[$field->name] = Arr::get($state, $field->name);
            }
        }

        return $state;
    }

    /**
     * The form state, a JSON column field's value nested under its column (`data.specs.color`), as the inputs bind it.
     *
     * @param  array<string, mixed>|Model|null  $stored
     * @param  (Closure(array<string, mixed>): array<string, mixed>)|null  $mutate
     * @return array<string, mixed>
     */
    public function formState(array|Model|null $stored, ?Closure $mutate = null): array
    {
        $state = parent::formState(is_array($stored) ? $this->flattened($stored) : $stored, $mutate);

        foreach ($this->valueFields() as $field) {
            if (str_contains($field->name, '.') && array_key_exists($field->name, $state)) {
                $value = $state[$field->name];
                unset($state[$field->name]);
                Arr::set($state, $field->name, $value);
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<int>
     */
    public function mediaIds(array $state, ?Closure $keep = null): array
    {
        return parent::mediaIds($this->flattened($state), $keep);
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<int>
     */
    public function editorImageIds(array $state): array
    {
        return parent::editorImageIds($this->flattened($state));
    }

    /**
     * The model attribute a field is stored in: its name, or for a field in a JSON column (`specs.color`) the part
     * before the first dot (`specs`).
     */
    public static function storageColumn(Field $field): string
    {
        return explode('.', $field->name, 2)[0];
    }

    /**
     * The field's place inside its JSON column (`color` of `specs.color`), or null for a field that is an attribute.
     */
    public static function storageKey(Field $field): ?string
    {
        return explode('.', $field->name, 2)[1] ?? null;
    }

    /**
     * The field's value as a record stores it: its attribute through `storedValue()`, or its key in its JSON column.
     */
    public static function recordValue(Field $field, Model $record): mixed
    {
        $key = self::storageKey($field);

        return $key === null ? Form::storedValue($record->getAttribute($field->name)) : data_get(self::arrayOf($record->getAttribute(self::storageColumn($field))), $key);
    }

    /**
     * The field's value in what a save writes (`dehydrate()`'s result, keyed by attribute), and whether it is there.
     *
     * @param  array<string, mixed>  $stored
     * @return array{bool, mixed}
     */
    public static function storedValueOf(Field $field, array $stored): array
    {
        $key = self::storageKey($field);

        if ($key === null) {
            return [array_key_exists($field->name, $stored), $stored[$field->name] ?? null];
        }

        $column = $stored[self::storageColumn($field)] ?? null;

        return is_array($column) && Arr::has($column, $key) ? [true, Arr::get($column, $key)] : [false, null];
    }

    /**
     * Sets a field's stored value into what a save writes: its attribute, or its key in its JSON column (the column
     * as `$stored` holds it, else as the record does).
     *
     * @param  array<string, mixed>  $stored
     */
    public static function putStored(array &$stored, Field $field, mixed $value, ?Model $record = null): void
    {
        $key = self::storageKey($field);

        if ($key === null) {
            $stored[$field->name] = $value;

            return;
        }

        $column = self::storageColumn($field);
        $values = array_key_exists($column, $stored) ? self::arrayOf($stored[$column]) : self::arrayOf($record?->getAttribute($column));
        Arr::set($values, $key, $value);
        $stored[$column] = $values;
    }

    /**
     * What a save writes with each JSON column of the fields started from `$base`'s column instead of the record's:
     * a new translation's shared column takes its source's keys that no field declares, the declared ones as given.
     *
     * @param  array<string, mixed>  $stored
     * @param  list<Field>  $fields
     * @return array<string, mixed>
     */
    public static function onColumnsOf(array $stored, array $fields, Model $base): array
    {
        $columns = [];

        foreach ($fields as $field) {
            $key = self::storageKey($field);

            if ($key === null) {
                continue;
            }

            $column = self::storageColumn($field);
            $columns[$column] ??= self::arrayOf($base->getAttribute($column));
            [$given, $value] = self::storedValueOf($field, $stored);

            if ($given) {
                Arr::set($columns[$column], $key, $value);
            }
        }

        return [...$stored, ...$columns];
    }

    /**
     * The distinct attributes the fields are stored in, in order.
     *
     * @param  list<Field>  $fields
     * @return list<string>
     */
    public static function storageColumns(array $fields): array
    {
        return array_values(array_unique(array_map(self::storageColumn(...), $fields)));
    }

    /**
     * A JSON column's value as an array (a cast column gives one; a raw one is decoded).
     *
     * @return array<array-key, mixed>
     */
    private static function arrayOf(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    /**
     * A relationship `CheckboxList` reads the keys of its related records (`CheckboxList::relatedKeys()`: the loaded
     * relation, else one query of the keys), a new record none; a `CheckboxList` of fixed options saved by
     * `saveRelationshipsUsing()` reads nothing (its `formatStateUsing()` gives its state); every other field its
     * attribute.
     *
     * @return array{mixed, bool}
     */
    protected function modelValue(Field $field, Model $model): array
    {
        if ($field instanceof CheckboxList && $field->isRelationship()) {
            return $model->exists ? [$field->relatedKeys($model), true] : [null, false];
        }

        // a taxonomy's terms: the record's, the relation read once for every taxonomy
        if ($field instanceof Terms) {
            return $model->exists ? [$field->idsOf($model), true] : [null, false];
        }

        // fixed options saved by `saveRelationshipsUsing()`: no attribute to read, `formatStateUsing()` gives the state
        if ($field instanceof CheckboxList && $field->savesRelationship()) {
            return [null, $model->exists];
        }

        if (str_contains($field->name, '.')) {
            return [self::recordValue($field, $model), $model->exists || array_key_exists(self::storageColumn($field), $model->getAttributes())];
        }

        return parent::modelValue($field, $model);
    }

    /**
     * The name a field's label line is keyed by (`<…>.fields.<name>`): a relationship `Select`'s and a
     * `HasManyRepeater`'s relation, else the field's name.
     */
    public static function labelName(Field $field): string
    {
        return $field instanceof BelongsToSelect || $field instanceof HasManyRepeater ? $field->relation : $field->name;
    }

    /**
     * The `HasManyRepeater` fields whose rows are edited inside the form.
     *
     * @return list<HasManyRepeater>
     */
    public function inlineChildren(): array
    {
        return array_values(array_filter($this->fields(), fn (Field $field): bool => $field instanceof HasManyRepeater));
    }

    /**
     * The `HasManyRepeater` field of the relation, if the form has one.
     */
    public function hasMany(string $relation): ?HasManyRepeater
    {
        foreach ($this->inlineChildren() as $field) {
            if ($field->relation === $relation) {
                return $field;
            }
        }

        return null;
    }

    /**
     * The relationship `Select` of the relation.
     */
    public function belongsTo(string $relation): ?BelongsToSelect
    {
        foreach ($this->fields() as $field) {
            if ($field instanceof BelongsToSelect && $field->relation === $relation) {
                return $field;
            }
        }

        return null;
    }

    /**
     * The rules of the value fields that are not disabled (`Form::rules()`), keyed `data.<name>` (and deeper for a field holding rows), and of the rows of the
     * `HasManyRepeater` fields, keyed `children.<relation>…`. A `unique()` field may not hold a value another record of the
     * model holds, within the resource's `scopeFor()` (and, for a `Translatable` model, within the record's language,
     * trashed rows counted); a `BelongsToSelect` holds the key of a record its choices offer (`exists` through its
     * `modifyQueryUsing()` and `scopeFor()`, in the record's language between translatable models); a row's `id` names
     * a child of the record (none for a new record; for a new translation, the rows its group shares:
     * `sharedByTranslations()`, through the context's source), read in one query per relation the first time a row carries an id.
     *
     * The record may be an unsaved model with its `locale` set: a new record of a translatable resource, whose language
     * limits `unique()` and the relationships; everything else treats it as no record (a create form).
     *
     * @return array<string, list<mixed>|NestedRules>
     */
    public function rules(?Model $record = null, ?FormContext $context = null): array
    {
        $language = $record;
        $record = $record !== null && $record->exists ? $record : null;
        $rules = parent::rules($record, $context);

        foreach ($this->enabledValueFields($record, $context) as $field) {
            if ($field instanceof TextInput && $field->isUnique) {
                $rules[self::STATE_PATH.".{$field->name}"] = [...self::listAt($rules, self::STATE_PATH.".{$field->name}"), $this->uniqueRule($field, $language, $context)];
            }

            if ($field instanceof BelongsToSelect) {
                $rules[self::STATE_PATH.".{$field->name}"] = [...self::listAt($rules, self::STATE_PATH.".{$field->name}"), $field->existsRule($this->resource, $language)];
            }
        }

        foreach ($this->inlineChildren() as $field) {
            if ($this->isFieldDisabled($field, $record, $context) || $this->isFieldHidden($field, $record, $context)) {
                continue;
            }

            $attribute = "children.{$field->relation}";
            $rules = [...$rules, ...$field->rulesAt($attribute)];

            // a new record has no rows to keep, so code that names none is refused; a translation joins its group's
            if ($field->minRows > 0 && $record === null && ! ($field->isSharedByTranslations && $context?->source !== null)) {
                $rules[$attribute] = ['required', ...array_values(array_filter(self::listAt($rules, $attribute), fn (mixed $rule): bool => $rule !== 'sometimes'))];
            }

            if ($field->uniqueSubFields() !== []) {
                $rules[$attribute] = [...self::listAt($rules, $attribute), $this->uniqueRowsRule($field, $record ?? ($field->isSharedByTranslations ? $context?->source : null))];
            }

            $rules["{$attribute}.*.id"] = [...self::listAt($rules, "{$attribute}.*.id"), $this->childRule($field, $record ?? ($field->isSharedByTranslations ? $context?->source : null))];
        }

        return $rules;
    }

    /**
     * Refused: a resource's form is validated by `SaveRecord`, together with the rows of its `HasManyRepeater` fields
     * (`children.*`) and the record they belong to; validating `data` alone would apply the rows' rules to nothing.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     *
     * @throws LogicException always
     */
    public function validateState(array $state, ?Model $record = null): array
    {
        throw new LogicException('The form of the resource ['.$this->resource->key().'] is validated and saved by SaveRecord (with its related rows), not by validateState() or getState().');
    }

    /**
     * The labels of the form's values for the validation messages, keyed like the rules: each value field's, each
     * `HasManyRepeater`'s (also for a row's id) and each of its sub-fields' in every row; with the form's state, the
     * values of its lists' items (`Form::attributeLabels()`).
     *
     * @param  array<string, mixed>  $state
     * @return array<string, string>
     */
    public function attributeLabels(array $state = []): array
    {
        $labels = parent::attributeLabels($state);

        foreach ($this->inlineChildren() as $field) {
            $labels["children.{$field->relation}"] = $this->labelFor($field);
            $labels["children.{$field->relation}.*.id"] = $this->labelFor($field);

            foreach ($field->subFields as $subField) {
                $labels["children.{$field->relation}.*.{$subField->name}"] = $this->rowLabelFor($field, $subField);
            }
        }

        return $labels;
    }

    /**
     * What a `Searchable` record's index is made of (`Searchable::searchableText()`): the text of the `searchable()`
     * fields, each from `$stored` (the values a save is writing) or else the record's attribute as the fields store
     * it, and the `searchable()` columns that are the record's own attributes, at most `IndexText::FIELD_LIMIT` characters of
     * each. Reads no relation and runs no query.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public function searchTexts(Model $record, array $stored = []): array
    {
        $texts = [];

        foreach ($this->valueFields() as $field) {
            if ($field->isSearchable) {
                [$given, $value] = self::storedValueOf($field, $stored);
                $texts[$field->name] = $field->searchText($given ? $value : self::recordValue($field, $record));
            }
        }

        $this->searchableColumns ??= array_values(array_map(
            fn (Column $column): string => $column->name,
            array_filter($this->resource->tableColumns(), fn (Column $column): bool => $column->isSearchable() && ! $column->isRelated()),
        ));
        $attributes = $record->getAttributes();

        foreach ($this->searchableColumns as $name) {
            if (! isset($texts[$name]) && array_key_exists($name, $attributes)) {
                $texts[$name] = self::columnText($record->getAttribute($name), $attributes[$name]);
            }
        }

        return array_map(fn (mixed $text): mixed => is_string($text) ? IndexText::ofField($text) : $text, $texts);
    }

    /**
     * The rows of each `HasManyRepeater` field as the form holds them (`relation => list<row>`), in their order: one query
     * per relation for a saved record, none for a new one.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function fillChildren(?Model $record): array
    {
        $children = [];

        foreach ($this->inlineChildren() as $field) {
            $children[$field->relation] = $record === null || ! $record->exists ? [] : $this->rowsOf($field, $record);
        }

        return $children;
    }

    /**
     * The saved record's rows of one `HasManyRepeater` field as the form holds them, in their order: one query.
     *
     * @return list<array<string, mixed>>
     */
    public function rowsOf(HasManyRepeater $field, Model $record): array
    {
        return array_map(fn (Model $child): array => $field->formRow($child, Form::storedValue(...)), $field->children($record));
    }

    /**
     * A sub-field's label in the rows of a `HasManyRepeater`: its own key when it set one, else the site's
     * `hata_resources.<key>.rows.<relation>.<name>`.
     */
    public function rowLabelFor(HasManyRepeater $field, Field $subField): string
    {
        return VendorTranslations::label($subField->labelKey ?? $this->resource->translationKey("rows.{$field->relation}.{$subField->name}"));
    }

    /**
     * Checks once that each relationship `Select` is named by its relation's foreign key and that each relationship
     * `CheckboxList` names a `belongsToMany` relation, and lays the fields out in their columns.
     *
     * @throws InvalidArgumentException when a relationship `Select` is named otherwise, or a relationship
     *                                  `CheckboxList`'s relation is not a `belongsToMany` of the model
     */
    protected function bind(): void
    {
        if ($this->fields !== null) {
            return;
        }

        $model = null;

        $this->arrange(
            null,
            function (Field $field) use (&$model): void {
                if ($field instanceof CheckboxList && $field->isRelationship()) {
                    $model ??= $this->resource->newModel();
                    $field->relationOf($model);

                    return;
                }

                if (! $field instanceof BelongsToSelect) {
                    return;
                }

                $model ??= $this->resource->newModel();
                $attribute = $field->attribute($model);

                if ($attribute !== $field->name) {
                    throw new InvalidArgumentException("The Select [{$field->name}] of the resource [{$this->resource->key()}] chooses the relation [{$field->relation}], which writes [{$attribute}]: name the field {$attribute}.");
                }
            },
        );
    }

    /**
     * A searchable column's text for the index: an enum cast's value (a pure enum's name) and a date cast's stored
     * text, which the index would otherwise drop as not scalar.
     */
    private static function columnText(mixed $value, mixed $raw): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => is_string($raw) ? $raw : $value->format('Y-m-d H:i:s'),
            default => $value,
        };
    }

    /**
     * The rule that a row's id names a child of the record through the relation (`validation.exists`): never without
     * one (a new record). The children's ids are read once, the first time a row carries one.
     */
    private function childRule(HasManyRepeater $field, ?Model $record): Closure
    {
        $ids = null;

        return function (string $attribute, mixed $value, Closure $fail) use ($field, $record, &$ids): void {
            if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                return;
            }

            if ($record === null || ! $record->exists) {
                $fail(__('validation.exists'));

                return;
            }

            $relation = $field->relationOf($record);
            $ids ??= $relation->getQuery()->pluck($relation->getRelated()->getQualifiedKeyName())->map(fn (mixed $id): int => (int) $id)->all();

            if (! in_array((int) $value, $ids, true)) {
                $fail(__('validation.exists'));
            }
        };
    }

    /**
     * The rule of the rows' `unique()` sub-fields (`validation.unique`, on the row's own field): no other row of the form
     * holds the value (upper and lower case the same), and no row of the table but the row itself and those this save
     * removes. A value two saved rows exchange is refused: the database would refuse the first of the two writes. One
     * query per such sub-field with a value.
     */
    private function uniqueRowsRule(HasManyRepeater $field, ?Model $record): Closure
    {
        return function (string $attribute, mixed $rows, Closure $fail) use ($field, $record): void {
            if (! is_array($rows)) {
                return;
            }

            $relation = $field->relationOf($record ?? $this->resource->newModel());
            $child = $relation->getRelated();
            $foreignKey = $relation->getForeignKeyName();
            $parentKey = $record === null ? null : (string) $relation->getParentKey();
            $ids = array_map(fn (mixed $row): ?int => is_array($row) && is_numeric($row['id'] ?? null) ? (int) $row['id'] : null, $rows);

            foreach ($field->uniqueSubFields() as $subField) {
                $values = [];

                foreach ($rows as $index => $row) {
                    $value = is_array($row) ? $subField->toStorage($row[$subField->name] ?? null) : null;

                    if (is_scalar($value) && $value !== '') {
                        $values[$index] = $value;
                    }
                }

                if ($values === []) {
                    continue;
                }

                $same = fn (mixed $value): string => mb_strtolower((string) $value);
                $holders = [];

                foreach ($child->newModelQuery()->whereIn($subField->name, array_values($values))->toBase()->get([$child->getKeyName(), $foreignKey, $subField->name]) as $stored) {
                    $stored = (array) $stored;
                    $id = (int) $stored[$child->getKeyName()];

                    if ($parentKey === null || (string) $stored[$foreignKey] !== $parentKey || in_array($id, $ids, true)) {
                        $holders[$same($stored[$subField->name])][] = $id;
                    }
                }

                $taken = [];

                foreach ($values as $index => $value) {
                    $key = $same($value);

                    if (isset($taken[$key]) || array_diff($holders[$key] ?? [], [$ids[$index]]) !== []) {
                        $fail("{$attribute}.{$index}.{$subField->name}", __('validation.unique'));
                    }

                    $taken[$key] = true;
                }
            }
        };
    }

    /**
     * The rule that no other record holds the value as it would be stored (`validation.unique`): the value through
     * the field's `toStorage()` and `dehydrateStateUsing()` (a lowercased e-mail is checked lowercased), within
     * `scopeFor()`; on a `Translatable` model within the record's language (an unsaved record carries the language of
     * the new one; without one, the site's default), trashed rows counted as a database unique index would. One query
     * when the value is not empty.
     */
    private function uniqueRule(Field $field, ?Model $record, ?FormContext $context): Closure
    {
        $model = $this->resource->newModel();
        $saved = $record !== null && $record->exists ? $record : null;
        $locale = null;

        if ($this->resource->isTranslatable()) {
            $locale = $record?->getAttribute('locale');
            $locale = is_string($locale) && $locale !== '' ? $locale : app(ContentLocales::class)->defaultCode();
        }

        return function (string $attribute, mixed $value, Closure $fail) use ($field, $model, $saved, $locale, $context): void {
            $stored = $field->dehydrateState($field->toStorage($value), $saved, $context);

            if ($stored === null || $stored === '' || ! is_scalar($stored)) {
                return;
            }

            // a field in a JSON column compares its key (`specs->code`)
            $query = $model->newModelQuery()->where($model->qualifyColumn(str_replace('.', '->', $field->name)), $stored);

            if ($saved !== null) {
                $query->whereKeyNot($saved->getKey());
            }

            if ($locale !== null) {
                $query->where($model->qualifyColumn('locale'), $locale);
            }

            if ($this->resource->scopeFor($query, $saved)->exists()) {
                $fail(__('validation.unique'));
            }
        };
    }
}
