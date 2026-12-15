<?php

namespace Hata\Forms\Components\Builder;

use Closure;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RowPlace;
use Hata\Forms\Components\RowsField;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Stringable;

/**
 * A kind of block of a `Builder` (Filament's `Builder\Block`): a name, stored as the block's `type` and naming its
 * theme view, and the fields a block of the kind holds. Not a field: a named schema.
 */
final class Block
{
    /**
     * @var list<Field>
     */
    public array $fields = [];

    public ?string $icon = null;

    public ?int $maxItems = null;

    /**
     * The kind's name in the picker and the header: a text, or a closure given the block's values (`?array $state`).
     */
    private string|Closure|null $label = null;

    /**
     * @throws InvalidArgumentException when the name is not a view file's name (`[a-z0-9_-]`, a letter or digit first)
     */
    private function __construct(public readonly string $name)
    {
        if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $name) !== 1) {
            throw new InvalidArgumentException("The block name [{$name}] must be lower-case letters, digits, dashes and underscores, starting with a letter or a digit: it names the block's view file.");
        }
    }

    /**
     * @throws InvalidArgumentException when the name is not a view file's name
     */
    public static function make(string $name): static
    {
        return new self($name);
    }

    /**
     * The fields of a block of the kind. A field may sit in a block (`canSitIn()`: no builder, tree or relationship
     * field; a plain `Repeater`, whose rows are checked again as the rows of a block's repeater), follows the rules of
     * an item's field (`problemInRow()`), is neither shared nor translatable (a block belongs to each translation), is
     * not named like the row key, and names are unique.
     *
     * @param  list<Field>  $fields
     *
     * @throws InvalidArgumentException
     */
    public function schema(array $fields): static
    {
        $names = [];

        foreach ($fields as $field) {
            $problem = self::problemOf($field, RowPlace::Block, $names);

            if ($problem === null && $field instanceof Repeater) {
                foreach ($field->subFields as $subField) {
                    $rowProblem = self::problemOf($subField, RowPlace::BlockRow, []);

                    if ($rowProblem !== null) {
                        $problem = "holds the sub-field [{$subField->name}], which {$rowProblem}";

                        break;
                    }
                }
            }

            if ($problem !== null) {
                throw new InvalidArgumentException("The field [{$field->name}] of the block [{$this->name}] {$problem}.");
            }

            $names[] = $field->name;
        }

        $this->fields = $fields;

        return $this;
    }

    /**
     * The kind's name in the picker and the header (Filament's name): a text, or a closure given the block's values
     * (`?array $state`, null in the picker).
     */
    public function label(string|Closure $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * A Heroicon name for the picker and the header (`photo`).
     */
    public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * The most blocks of the kind in one field.
     */
    /**
     * @throws InvalidArgumentException when `$max` is below 1
     */
    public function maxItems(int $max): static
    {
        if ($max < 1) {
            throw new InvalidArgumentException("The block [{$this->name}] takes maxItems() of 1 or more, not {$max}.");
        }

        $this->maxItems = $max;

        return $this;
    }

    /**
     * The kind's name: its `label()` (a closure's text; one that gives no text, `''`, `false` or `null`, is passed
     * over), else the site's
     * translation `$translated`, else the headline of its name (`hero_banner` → "Hero Banner").
     *
     * @param  array<array-key, mixed>|null  $state
     */
    public function labelFor(?array $state, ?string $translated): string
    {
        $label = $this->label instanceof Closure ? ($this->label)($state) : $this->label;

        $text = is_scalar($label) || $label instanceof Stringable ? (string) $label : '';

        return $label !== false && $text !== '' ? $text : ($translated ?? Str::headline($this->name));
    }

    /**
     * What is wrong with the field in an item at `$place` next to the fields named `$names`, or null.
     *
     * @param  list<string>  $names
     */
    private static function problemOf(Field $field, RowPlace $place, array $names): ?string
    {
        $item = $place === RowPlace::Block ? 'a block' : 'a row';

        return match (true) {
            ! $field->canSitIn($place) => "cannot be in {$item}",
            $field->isShared => "is shared ({$item} belongs to each translation)",
            $field->isTranslatable => 'is translatable',
            $field->name === RowsField::ROW_KEY => 'is named like the row key',
            in_array($field->name, $names, true) => 'is declared twice',
            default => $field->problemInRow($place),
        };
    }
}
