<?php

namespace Hata\Resources;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Hata\Fields\Field;
use Hata\Fields\Info;
use Hata\Fields\Number;
use Hata\Fields\Text;
use Hata\Resources\Fields\BelongsTo;
use Hata\Resources\Fields\HasMany;
use Hata\Resources\Fields\Section;
use Hata\Resources\Tables\Column;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;
use WeakMap;

/**
 * A resource's form as the pages and `SaveRecord` use it: its fields with the sections taken away, the two columns
 * of the layout, the validation rules keyed by their place in the form's data (`data.<name>`, and
 * `children.<relation>.*.<sub>` for the rows of a `HasMany`), the form values of a record and its rows, and the
 * labels. Built once per resource instance (`for()`), so `form()` runs once.
 *
 * A `BelongsTo` field is named by the relation it declares and written to the relation's foreign key: the form binds
 * it to that attribute (`data.maker_id`) the first time its fields are asked for, which reads the relation from a new
 * model (no query). Registration reads `declared()`, so it never does.
 *
 * A `HasMany` declared `asList()` is no part of the form: it is left out of the fields, the layout (a section that
 * held only related lists is dropped), the rules and the values, and the edit page draws it as a card (`relatedLists()`).
 */
class ResourceForm
{
    /**
     * @var WeakMap<\Hata\Resources\Resource, self>|null
     */
    private static ?WeakMap $forms = null;

    /**
     * The fields as the resource declares them, those of the sections in their place.
     *
     * @var list<Field>
     */
    private array $declared = [];

    /**
     * @var list<Field|Section>
     */
    private array $items = [];

    /**
     * @var list<Field>|null
     */
    private ?array $fields = null;

    /**
     * @var array{main: list<Field|Section>, side: list<Field|Section>}|null
     */
    private ?array $layout = null;

    /**
     * The names of the `searchable()` columns that are the model's own attributes, once asked for.
     *
     * @var list<string>|null
     */
    private ?array $searchableColumns = null;

    private function __construct(private readonly Resource $resource)
    {
        foreach ($resource->form() as $item) {
            if ($item instanceof Section) {
                $this->declared = [...$this->declared, ...$item->fields];
            } else {
                $this->declared[] = $item;
            }

            $this->items[] = $item;
        }
    }

    public static function for(Resource $resource): self
    {
        self::$forms ??= new WeakMap;

        return self::$forms[$resource] ??= new self($resource);
    }

    /**
     * The fields as the resource declares them, without reading any relation: a `BelongsTo` is named by its relation.
     *
     * @return list<Field>
     */
    public function declared(): array
    {
        return $this->declared;
    }

    /**
     * Every field, in order, those of the sections in their place, a `BelongsTo` named by its foreign key.
     *
     * @return list<Field>
     */
    public function fields(): array
    {
        $this->bind();

        return $this->fields ?? [];
    }

    /**
     * The fields written to the model's own attributes (the field's name is the attribute): every field but the
     * `HasMany` ones and those that hold no value (`Info`, which is only drawn). The rules, the values, the save and
     * the search index read these.
     *
     * @return list<Field>
     */
    public function plain(): array
    {
        return array_values(array_filter($this->fields(), fn (Field $field): bool => ! $field instanceof HasMany && $field->holdsValue()));
    }

    /**
     * The `HasMany` fields whose rows are edited inside the form.
     *
     * @return list<HasMany>
     */
    public function inlineChildren(): array
    {
        return array_values(array_filter($this->fields(), fn (Field $field): bool => $field instanceof HasMany));
    }

    /**
     * The `HasMany` fields declared `asList()`, in their order: read-only cards of related records on the edit page.
     *
     * @return list<HasMany>
     */
    public function relatedLists(): array
    {
        return array_values(array_filter($this->declared, fn (Field $field): bool => $field instanceof HasMany && $field->isList));
    }

    /**
     * The `HasMany` field of the relation, if the form has one.
     */
    public function hasMany(string $relation): ?HasMany
    {
        foreach ($this->inlineChildren() as $field) {
            if ($field->relation === $relation) {
                return $field;
            }
        }

        return null;
    }

    public function field(string $name): ?Field
    {
        foreach ($this->fields() as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }

    /**
     * The fields and sections of the main column and of the side one, in order.
     *
     * @return array{main: list<Field|Section>, side: list<Field|Section>}
     */
    public function layout(): array
    {
        $this->bind();

        return $this->layout ?? ['main' => [], 'side' => []];
    }

    /**
     * The `BelongsTo` field of the relation, as the form holds it (named by its foreign key).
     */
    public function belongsTo(string $relation): ?BelongsTo
    {
        foreach ($this->fields() as $field) {
            if ($field instanceof BelongsTo && $field->relation === $relation) {
                return $field;
            }
        }

        return null;
    }

    /**
     * The rules of the plain fields, keyed `data.<name>` (and deeper for a field holding rows), and of the rows of the
     * `HasMany` fields, keyed `children.<relation>…`. A `unique()` field may not hold a value another record of the
     * model holds, within the resource's `scopeFor()`; a `BelongsTo` holds the key of a record its choices offer
     * (`exists` through its `scope()` and `scopeFor()`); a row's `id` names a child of the record (none for a new
     * record), read in one query per relation the first time a row carries an id.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(?Model $record): array
    {
        $rules = [];

        foreach ($this->plain() as $field) {
            $rules = [...$rules, ...$field->rulesAt("data.{$field->name}")];

            if (($field instanceof Text || $field instanceof Number) && $field->isUnique) {
                $rules["data.{$field->name}"][] = $this->uniqueRule($field, $record);
            }

            if ($field instanceof BelongsTo) {
                $rules["data.{$field->name}"][] = $field->existsRule($this->resource, $record);
            }
        }

        foreach ($this->inlineChildren() as $field) {
            $attribute = "children.{$field->relation}";
            $rules = [...$rules, ...$field->rulesAt($attribute)];
            $rules["{$attribute}.*.id"][] = $this->childRule($field, $record);
        }

        return $rules;
    }

    /**
     * The labels of the form's values for the validation messages, keyed like the rules: each plain field's, each
     * `HasMany`'s (also for a row's id) and each of its sub-fields' in every row.
     *
     * @return array<string, string>
     */
    public function attributeLabels(): array
    {
        $labels = [];

        foreach ($this->plain() as $field) {
            $labels["data.{$field->name}"] = $this->labelFor($field);
        }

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
     * The form values of the record's plain fields, or each field's empty value for a new record.
     *
     * @return array<string, mixed>
     */
    public function fill(?Model $record): array
    {
        $values = [];

        foreach ($this->plain() as $field) {
            $values[$field->name] = $field->toForm($record === null ? null : self::storedValue($record->getAttribute($field->name)));
        }

        return $values;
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

        foreach ($this->plain() as $field) {
            if ($field->isSearchable) {
                $value = array_key_exists($field->name, $stored) ? $stored[$field->name] : self::storedValue($record->getAttribute($field->name));
                $texts[$field->name] = $field->searchText($value);
            }
        }

        $this->searchableColumns ??= array_values(array_map(
            fn (Column $column): string => $column->name,
            array_filter($this->resource->table(), fn (Column $column): bool => $column->isSearchable() && ! $column->isRelated()),
        ));
        $attributes = $record->getAttributes();

        foreach ($this->searchableColumns as $name) {
            if (! isset($texts[$name]) && array_key_exists($name, $attributes)) {
                $texts[$name] = $record->getAttribute($name);
            }
        }

        return $texts;
    }

    /**
     * The rows of each `HasMany` field as the form holds them (`relation => list<row>`), in their order: one query
     * per relation for a saved record, none for a new one.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function fillChildren(?Model $record): array
    {
        $children = [];

        foreach ($this->inlineChildren() as $field) {
            $children[$field->relation] = $record === null || ! $record->exists ? [] : array_map(
                fn (Model $child): array => $field->formRow($child, self::storedValue(...)),
                $field->children($record),
            );
        }

        return $children;
    }

    /**
     * A sub-field's label in the rows of a `HasMany`: its own key when it set one, else the site's
     * `hata_resources.<key>.rows.<relation>.<name>`.
     */
    public function rowLabelFor(HasMany $field, Field $subField): string
    {
        return VendorTranslations::label($subField->labelKey ?? "hata_resources.{$this->resource->key()}.rows.{$field->relation}.{$subField->name}");
    }

    /**
     * The field's label: its own key when it set one, else the site's `hata_resources.<key>.fields.<name>` (a
     * `BelongsTo`'s or a `HasMany`'s relation name).
     */
    public function labelFor(Field $field): string
    {
        $name = $field instanceof BelongsTo || $field instanceof HasMany ? $field->relation : $field->name;

        return VendorTranslations::label($field->labelKey ?? "hata_resources.{$this->resource->key()}.fields.{$name}");
    }

    /**
     * An `Info`'s heading, by the same convention as the other fields' labels: its own key when it set one, else
     * the site's `hata_resources.<key>.fields.<name>` when that line exists, else none.
     */
    public function headingFor(Info $field): ?string
    {
        if ($field->labelKey !== null) {
            return $field->heading();
        }

        $key = "hata_resources.{$this->resource->key()}.fields.{$field->name}";

        return Lang::has($key) ? VendorTranslations::label($key) : null;
    }

    /**
     * Binds each `BelongsTo` to the relation's foreign key, once, and lays the bound fields out in their columns,
     * leaving out the related lists.
     */
    private function bind(): void
    {
        if ($this->fields !== null) {
            return;
        }

        $model = null;
        $fields = [];
        $layout = ['main' => [], 'side' => []];
        $bound = function (Field $field) use (&$model): Field {
            if (! $field instanceof BelongsTo) {
                return $field;
            }

            $model ??= $this->resource->newModel();

            return $field->bindTo($field->attribute($model));
        };

        $inForm = fn (Field $field): bool => ! $field instanceof HasMany || ! $field->isList;

        foreach ($this->items as $item) {
            if ($item instanceof Section) {
                $section = $item;
                $sectionFields = array_map($bound, array_values(array_filter($item->fields, $inForm)));

                if ($sectionFields === [] && $item->fields !== []) {
                    continue;
                }

                // A section holding a `BelongsTo` or a related list is drawn with the form's own fields; the
                // resource's own stays as it is.
                if ($sectionFields !== $item->fields) {
                    $section = Section::make($item->labelKey)->fields($sectionFields);
                    $section->isAside = $item->isAside;
                }

                $fields = [...$fields, ...$section->fields];
                $layout[$item->isAside ? 'side' : 'main'][] = $section;
            } elseif ($inForm($item)) {
                $field = $bound($item);
                $fields[] = $field;
                $layout[$item->isAside ? 'side' : 'main'][] = $field;
            }
        }

        $this->fields = $fields;
        $this->layout = $layout;
    }

    /**
     * An attribute as the fields store it: a cast date as `Y-m-d`, an enum as its value.
     */
    private static function storedValue(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof BackedEnum => $value->value,
            default => $value,
        };
    }

    /**
     * The rule that a row's id names a child of the record through the relation (`validation.exists`): never for a
     * new record. The children's ids are read once, the first time a row carries one.
     */
    private function childRule(HasMany $field, ?Model $record): Closure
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

    private function uniqueRule(Field $field, ?Model $record): mixed
    {
        $model = $this->resource->newModel();

        return Rule::unique($model::class, $field->name)
            ->ignore($record?->getKey(), $model->getKeyName())
            ->where(fn (Builder $query) => $this->resource->scopeFor($model->newModelQuery()->setQuery($query), $record));
    }
}
