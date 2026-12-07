<?php

namespace Hata\Resources;

use BackedEnum;
use DateTimeInterface;
use Hata\Resources\Fields\BelongsTo;
use Hata\Resources\Fields\Section;
use Hata\Support\Content\Fields\Field;
use Hata\Support\Content\Fields\Number;
use Hata\Support\Content\Fields\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;
use WeakMap;

/**
 * A resource's form as the pages and `SaveRecord` use it: its fields with the sections taken away, the two columns
 * of the layout, the validation rules keyed by their place in the form's data (`data.<name>`), the form values of a
 * record and the labels. Built once per resource instance (`for()`), so `form()` runs once.
 *
 * A `BelongsTo` field is named by the relation it declares and written to the relation's foreign key: the form binds
 * it to that attribute (`data.maker_id`) the first time its fields are asked for, which reads the relation from a new
 * model (no query). Registration reads `declared()`, so it never does.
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
     * The fields written to the model's own attributes (the field's name is the attribute).
     *
     * @return list<Field>
     */
    public function plain(): array
    {
        return $this->fields();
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
     * The rules of the plain fields, keyed `data.<name>` (and deeper for a field holding rows). A `unique()` field
     * may not hold a value another record of the model holds, within the resource's `scopeFor()`; a `BelongsTo`
     * holds the key of a record its choices offer (`exists` through its `scope()` and `scopeFor()`).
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

        return $rules;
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
     * The field's label: its own key when it set one, else the site's `resources.<key>.fields.<name>` (a
     * `BelongsTo`'s relation name).
     */
    public function labelFor(Field $field): string
    {
        $name = $field instanceof BelongsTo ? $field->relation : $field->name;

        return (string) __($field->labelKey ?? "resources.{$this->resource->key()}.fields.{$name}");
    }

    /**
     * Binds each `BelongsTo` to the relation's foreign key, once, and lays the bound fields out in their columns.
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

        foreach ($this->items as $item) {
            if ($item instanceof Section) {
                $section = $item;
                $sectionFields = array_map($bound, $item->fields);

                // A section holding a `BelongsTo` is drawn with the bound field; the resource's own stays as it is.
                if ($sectionFields !== $item->fields) {
                    $section = Section::make($item->labelKey)->fields($sectionFields);
                    $section->isAside = $item->isAside;
                }

                $fields = [...$fields, ...$section->fields];
                $layout[$item->isAside ? 'side' : 'main'][] = $section;
            } else {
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

    private function uniqueRule(Field $field, ?Model $record): mixed
    {
        $model = $this->resource->newModel();

        return Rule::unique($model::class, $field->name)
            ->ignore($record?->getKey(), $model->getKeyName())
            ->where(fn (Builder $query) => $this->resource->scopeFor($model->newModelQuery()->setQuery($query), $record));
    }
}
