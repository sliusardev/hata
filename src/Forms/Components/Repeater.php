<?php

namespace Hata\Forms\Components;

use Hata\Forms\Components\Relationships\HasManyRepeater;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A list of rows, each holding the values of the same sub-fields (the slides of a slider: an image, a title, a text).
 * Stored as `list<array<string, mixed>>`, each row's values through its sub-fields' `toStorage()`. The rows belong to
 * each translation: a repeater is never shared, and a new translation gets a copy of them as its own data.
 */
class Repeater extends Field
{
    /**
     * The form's key of a row, so the admin keeps a row's inputs with it when rows are added, moved or removed. Only
     * in the form's state, never stored.
     */
    public const string ROW_KEY = '_key';

    /**
     * @var list<Field>
     */
    public array $subFields = [];

    public int $maxRows = 50;

    /**
     * Whether `maxItems()` was given, so `relationship()` keeps it rather than the relation's own default.
     */
    public bool $maxRowsGiven = false;

    /**
     * The sub-fields of every row. A sub-field may not be shared, translatable, another repeater or rich text
     * (`canBeNested()`), aside, disabled, unique or searched (`problemInRow()`), may not be named like the row key,
     * and names are unique.
     *
     * @param  list<Field>  $fields
     *
     * @throws InvalidArgumentException
     */
    public function schema(array $fields): static
    {
        $names = [];

        foreach ($fields as $field) {
            $problem = match (true) {
                ! $field->canBeNested() => 'cannot be in a row',
                $field->isShared => 'is shared (a row belongs to each translation)',
                $field->isTranslatable => 'is translatable',
                $field->name === self::ROW_KEY => 'is named like the row key',
                in_array($field->name, $names, true) => 'is declared twice',
                default => $field->problemInRow(),
            };

            if ($problem !== null) {
                throw new InvalidArgumentException("The sub-field [{$field->name}] of the repeater [{$this->name}] {$problem}.");
            }

            $names[] = $field->name;
        }

        $this->subFields = $fields;

        return $this;
    }

    /**
     * The most rows the field takes (50 unless set).
     */
    public function maxItems(int $max): static
    {
        $this->maxRows = max(1, $max);
        $this->maxRowsGiven = true;

        return $this;
    }

    /**
     * In a resource's form: the rows of the model's `hasMany` relation (by default the one named like the field),
     * edited inside the parent's form and saved with it (`Repeater::make('specs')->relationship()->schema([...])`).
     * The field becomes a `HasManyRepeater` carrying what was set so far; see that class.
     */
    public function relationship(?string $name = null): HasManyRepeater
    {
        return HasManyRepeater::from($this, $name ?? $this->name);
    }

    /**
     * The list's own rules, a row must be an array, and each sub-field's rules apply in every row
     * (`<attribute>.*.<sub>`).
     */
    public function rulesAt(string $attribute): array
    {
        $rules = [$attribute => $this->validationRules(), "{$attribute}.*" => ['array']];

        foreach ($this->subFields as $field) {
            $rules = [...$rules, ...$field->rulesAt("{$attribute}.*.{$field->name}")];
        }

        return $rules;
    }

    protected function typeRules(): array
    {
        return ['array', 'list', "max:{$this->maxRows}"];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toStorage(mixed $formValue): mixed
    {
        return array_map(function (array $row): array {
            $stored = [];

            foreach ($this->subFields as $field) {
                $stored[$field->name] = $field->toStorage($row[$field->name] ?? null);
            }

            return $stored;
        }, $this->rows($formValue));
    }

    /**
     * The rows as the form binds them, each with a new row key.
     *
     * @return list<array<string, mixed>>
     */
    public function toForm(mixed $stored): mixed
    {
        return array_map($this->formRow(...), $this->rows($stored));
    }

    /**
     * A new row of the form: every sub-field's default (else its empty value) and a new row key.
     *
     * @return array<string, mixed>
     */
    public function emptyRow(): array
    {
        $form = [self::ROW_KEY => Str::lower(Str::random(10))];

        foreach ($this->subFields as $field) {
            $form[$field->name] = $field->formValueOf(null, false);
        }

        return $form;
    }

    public function view(): string
    {
        return 'repeater';
    }

    public function holdsMedia(): bool
    {
        return array_any($this->subFields, fn (Field $field): bool => $field->holdsMedia());
    }

    public function holdsLinks(): bool
    {
        return array_any($this->subFields, fn (Field $field): bool => $field->holdsLinks());
    }

    public function links(mixed $value): array
    {
        $links = [];

        foreach ($this->rows($value) as $row) {
            foreach ($this->subFields as $field) {
                $links = [...$links, ...$field->links($row[$field->name] ?? null)];
            }
        }

        return $links;
    }

    public function mediaIds(mixed $stored): array
    {
        $ids = [];

        foreach ($this->rows($stored) as $row) {
            foreach ($this->subFields as $field) {
                if ($field->holdsMedia()) {
                    $ids = [...$ids, ...$field->mediaIds($row[$field->name] ?? null)];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Every row without the file: each sub-field that holds media drops it as it would on its own.
     */
    public function withoutMedia(mixed $stored, int $mediaId): mixed
    {
        if (! is_array($stored)) {
            return $stored;
        }

        return array_map(function (array $row) use ($mediaId): array {
            foreach ($this->subFields as $field) {
                if ($field->holdsMedia() && array_key_exists($field->name, $row)) {
                    $row[$field->name] = $field->withoutMedia($row[$field->name], $mediaId);
                }
            }

            return $row;
        }, $this->rows($stored));
    }

    /**
     * A list's rows that are arrays, in order.
     *
     * @return list<array<array-key, mixed>>
     */
    private function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<string, mixed>
     */
    private function formRow(array $row): array
    {
        $form = [self::ROW_KEY => Str::lower(Str::random(10))];

        foreach ($this->subFields as $field) {
            $form[$field->name] = $field->toForm($row[$field->name] ?? null);
        }

        return $form;
    }

    /**
     * A row belongs to each translation.
     */
    public function canBeShared(): bool
    {
        return false;
    }

    /**
     * One level of rows.
     */
    public function canBeNested(): bool
    {
        return false;
    }

    /**
     * Its rows are added, removed and moved by the form's actions.
     */
    public function holdsRows(): bool
    {
        return true;
    }

    /**
     * The theme settings page has no row actions.
     */
    public function usableInThemeSettings(): bool
    {
        return false;
    }
}
