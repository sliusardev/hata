<?php

namespace Hata\Resources;

use BackedEnum;
use DateTimeInterface;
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
 */
class ResourceForm
{
    /**
     * @var WeakMap<\Hata\Resources\Resource, self>|null
     */
    private static ?WeakMap $forms = null;

    /**
     * @var list<Field>
     */
    private array $fields = [];

    /**
     * @var array{main: list<Field|Section>, side: list<Field|Section>}
     */
    private array $layout = ['main' => [], 'side' => []];

    private function __construct(private readonly Resource $resource)
    {
        foreach ($resource->form() as $item) {
            if ($item instanceof Section) {
                $this->fields = [...$this->fields, ...$item->fields];
            } else {
                $this->fields[] = $item;
            }

            $this->layout[$item->isAside ? 'side' : 'main'][] = $item;
        }
    }

    public static function for(Resource $resource): self
    {
        self::$forms ??= new WeakMap;

        return self::$forms[$resource] ??= new self($resource);
    }

    /**
     * Every field, in order, those of the sections in their place.
     *
     * @return list<Field>
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * The fields written to the model's own attributes (the field's name is the attribute).
     *
     * @return list<Field>
     */
    public function plain(): array
    {
        return $this->fields;
    }

    public function field(string $name): ?Field
    {
        foreach ($this->fields as $field) {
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
        return $this->layout;
    }

    /**
     * The rules of the plain fields, keyed `data.<name>` (and deeper for a field holding rows). A `unique()` field
     * may not hold a value another record of the model holds, within the resource's `scopeFor()`.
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
     * The field's label: its own key when it set one, else the site's `resources.<key>.fields.<name>`.
     */
    public function labelFor(Field $field): string
    {
        return (string) __($field->labelKey ?? "resources.{$this->resource->key()}.fields.{$field->name}");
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
