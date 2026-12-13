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
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Translation\VendorTranslations;
use Hata\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;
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
 * A `HasManyRepeater` declared `asList()` is no part of the form: it is left out of the fields, the layout (a section that
 * held only related lists is dropped), the rules and the values, and the edit page draws it as a card (`relatedLists()`).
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

        $key = $resource->key();

        $this->labelsUsing(
            function (Field $field) use ($key): string {
                $name = self::labelName($field);

                return VendorTranslations::label($field->labelKey ?? "hata_resources.{$key}.fields.{$name}");
            },
            function (Placeholder $field) use ($key): ?string {
                if ($field->labelKey !== null) {
                    return $field->heading();
                }

                $line = "hata_resources.{$key}.fields.{$field->name}";

                return Lang::has($line) ? VendorTranslations::label($line) : null;
            },
        );
    }

    public static function for(Resource $resource): self
    {
        self::$forms ??= new WeakMap;

        return self::$forms[$resource] ??= new self($resource);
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
     * The `CheckboxList` fields saved after the record (`CheckboxList::savesRelationship()`: a `belongsToMany`
     * relation, or fixed options with `saveRelationshipsUsing()`): validated and filled like the other value fields,
     * but never written to an attribute; `SaveRecord` saves them after the record.
     *
     * @return list<CheckboxList>
     */
    public function relationshipLists(): array
    {
        return array_values(array_filter($this->fields(), fn (Field $field): bool => $field instanceof CheckboxList && $field->savesRelationship()));
    }

    /**
     * `Form::dehydrate()` without the relationship `CheckboxList`s, which are no attribute of the model.
     *
     * @param  array<array-key, mixed>  $state
     * @return array<string, mixed>
     */
    public function dehydrate(array $state, ?Model $record = null, ?FormContext $context = null): array
    {
        $stored = parent::dehydrate($state, $record, $context);

        foreach ($this->relationshipLists() as $field) {
            unset($stored[$field->name]);
        }

        return $stored;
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

        // fixed options saved by `saveRelationshipsUsing()`: no attribute to read, `formatStateUsing()` gives the state
        if ($field instanceof CheckboxList && $field->savesRelationship()) {
            return [null, $model->exists];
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
     * The `HasManyRepeater` fields declared `asList()`, in their order: read-only cards of related records on the edit page.
     *
     * @return list<HasManyRepeater>
     */
    public function relatedLists(): array
    {
        return array_values(array_filter($this->declared, fn (Field $field): bool => $field instanceof HasManyRepeater && $field->isList));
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
     * a child of the record (none for a new record), read in one query per relation the first time a row carries an id.
     *
     * The record may be an unsaved model with its `locale` set: a new record of a translatable resource, whose language
     * limits `unique()` and the relationships; everything else treats it as no record (a create form).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(?Model $record = null, ?FormContext $context = null): array
    {
        $language = $record;
        $record = $record !== null && $record->exists ? $record : null;
        $rules = parent::rules($record, $context);

        foreach ($this->enabledValueFields($record, $context) as $field) {
            if ($field instanceof TextInput && $field->isUnique) {
                $rules[self::STATE_PATH.".{$field->name}"][] = $this->uniqueRule($field, $language, $context);
            }

            if ($field instanceof BelongsToSelect) {
                $rules[self::STATE_PATH.".{$field->name}"][] = $field->existsRule($this->resource, $language);
            }
        }

        foreach ($this->inlineChildren() as $field) {
            if ($this->isFieldDisabled($field, $record, $context) || $this->isFieldHidden($field, $record, $context)) {
                continue;
            }

            $attribute = "children.{$field->relation}";
            $rules = [...$rules, ...$field->rulesAt($attribute)];
            $rules["{$attribute}.*.id"][] = $this->childRule($field, $record);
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
     * `HasManyRepeater`'s (also for a row's id) and each of its sub-fields' in every row.
     *
     * @return array<string, string>
     */
    public function attributeLabels(): array
    {
        $labels = parent::attributeLabels();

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
     * it, and the `searchable()` columns that are the record's own attributes. Reads no relation and runs no query.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public function searchTexts(Model $record, array $stored = []): array
    {
        $texts = [];

        foreach ($this->valueFields() as $field) {
            if ($field->isSearchable) {
                $value = array_key_exists($field->name, $stored) ? $stored[$field->name] : Form::storedValue($record->getAttribute($field->name));
                $texts[$field->name] = $field->searchText($value);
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

        return $texts;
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
            $children[$field->relation] = $record === null || ! $record->exists ? [] : array_map(
                fn (Model $child): array => $field->formRow($child, Form::storedValue(...)),
                $field->children($record),
            );
        }

        return $children;
    }

    /**
     * A sub-field's label in the rows of a `HasManyRepeater`: its own key when it set one, else the site's
     * `hata_resources.<key>.rows.<relation>.<name>`.
     */
    public function rowLabelFor(HasManyRepeater $field, Field $subField): string
    {
        return VendorTranslations::label($subField->labelKey ?? "hata_resources.{$this->resource->key()}.rows.{$field->relation}.{$subField->name}");
    }

    /**
     * Checks once that each relationship `Select` is named by its relation's foreign key and that each relationship
     * `CheckboxList` names a `belongsToMany` relation, and lays the fields out in their columns, leaving out the related
     * lists.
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
            fn (Field $field): bool => ! $field instanceof HasManyRepeater || ! $field->isList,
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
     * The rule that a row's id names a child of the record through the relation (`validation.exists`): never for a
     * new record. The children's ids are read once, the first time a row carries one.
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

            $query = $model->newModelQuery()->where($model->qualifyColumn($field->name), $stored);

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
