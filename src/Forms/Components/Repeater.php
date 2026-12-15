<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use InvalidArgumentException;
use Stringable;

/**
 * A list of rows, each holding the values of the same sub-fields (the slides of a slider: an image, a title, a text).
 * Stored as `list<array<string, mixed>>`, each row's values through its sub-fields' `toStorage()`. The rows belong to
 * each translation: a repeater is never shared, and a new translation gets a copy of them as its own data. The walks
 * over the rows, the row key and the fold, clone and count methods are the row core's (`RowsField`).
 */
class Repeater extends RowsField
{
    /**
     * @var list<Field>
     */
    public array $subFields = [];

    /**
     * The row's header: a text, or a closure given the row's state (`?array $state`); null for "Row n" and the row's
     * first text value.
     */
    public string|Closure|null $itemLabel = null;

    /**
     * The sub-fields of every row. A sub-field may not be shared, translatable, a list or a tree (`canSitIn()`), aside,
     * disabled, unique or searched (`problemInRow()`), may not be named like the row key, and names are unique.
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
                ! $field->canSitIn(RowPlace::Row) => 'cannot be in a row',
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
     * The header of each row (Filament's name): a text, or a closure given the row's state (`?array $state`).
     */
    public function itemLabel(string|Closure $label): static
    {
        $this->itemLabel = $label;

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

    public function fieldsOf(array $item): ?array
    {
        return $this->subFields;
    }

    public function dataOf(array $item): array
    {
        return $item;
    }

    /**
     * The row's values are the row itself; its key stays.
     */
    public function withData(array $item, array $data): array
    {
        return array_key_exists(self::ROW_KEY, $item) ? [self::ROW_KEY => $item[self::ROW_KEY], ...$data] : $data;
    }

    /**
     * A new row of the form: every sub-field's default (else its empty value) and a new row key. Null for a block's
     * name (a repeater's rows have no kinds).
     *
     * @return array<string, mixed>|null
     */
    public function emptyItem(?string $type = null): ?array
    {
        if ($type !== null) {
            return null;
        }

        $form = [self::ROW_KEY => self::newKey()];

        foreach ($this->subFields as $field) {
            $form[$field->name] = $field->formValueOf(null, false);
        }

        return $form;
    }

    /**
     * `itemLabel()` when given (a closure's text; one that gives no text, `''`, `false` or `null`, is passed over), else "Row n" and the row's
     * first non-empty text value ("Row 2 · Roofs").
     */
    public function itemHeader(array $item, int $index, ?string $labelKey = null): string
    {
        $data = $this->dataOf($item);
        unset($data[self::ROW_KEY]);
        $label = $this->itemLabel instanceof Closure ? ($this->itemLabel)($data) : $this->itemLabel;

        $text = is_scalar($label) || $label instanceof Stringable ? (string) $label : '';

        if ($label !== false && $text !== '') {
            return $text;
        }

        $row = __('hata::content.form.rows.row', ['number' => $index + 1]);
        $text = self::firstText($this->subFields, $data);

        return $text === null ? $row : "{$row} · {$text}";
    }

    public function schemaFields(): array
    {
        return $this->subFields;
    }

    protected function labelPathOf(array $item): string
    {
        return 'fields';
    }

    /**
     * A plain repeater may be a block's field (one level of rows inside a block), never a row's.
     */
    public function canSitIn(RowPlace $place): bool
    {
        return $place === RowPlace::Block;
    }

    public function view(): string
    {
        return 'repeater';
    }
}
