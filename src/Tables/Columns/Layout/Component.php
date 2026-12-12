<?php

namespace Hata\Tables\Columns\Layout;

use Hata\Tables\Columns\Column;
use InvalidArgumentException;

/**
 * A layout component of a card (`Stack`, `Split`; Filament's names), for a table drawn as a card grid
 * (`contentGrid()`): it holds columns and other layout components and arranges them in the card. The columns inside
 * are compiled into the list registries in their order, as flat ones are; the arrangement stays with the page or the
 * resource. A table without `contentGrid()` refuses them when it registers.
 */
abstract class Component
{
    /**
     * @param  list<Column|Component>  $components
     */
    final protected function __construct(public readonly array $components) {}

    /**
     * @param  array<array-key, Column|Component>  $components
     */
    public static function make(array $components): static
    {
        foreach ($components as $component) {
            /** @phpstan-ignore instanceof.alwaysTrue, booleanAnd.alwaysFalse */
            if (! $component instanceof Column && ! $component instanceof self) {
                throw new InvalidArgumentException('A '.class_basename(static::class).' holds columns and layout components, ['.get_debug_type($component).'] given.');
            }
        }

        return new static(array_values($components));
    }

    /**
     * The columns inside, nested ones too, in their order.
     *
     * @return list<Column>
     */
    public function columns(): array
    {
        return self::flatten($this->components);
    }

    /**
     * The columns of a `table()` that may hold layout components, in their order.
     *
     * @param  list<Column|Component>  $components
     * @return list<Column>
     */
    public static function flatten(array $components): array
    {
        $columns = [];

        foreach ($components as $component) {
            array_push($columns, ...($component instanceof self ? $component->columns() : [$component]));
        }

        return $columns;
    }

    /**
     * The card's arrangement of a `table()`: a `Stack` of its items when one of them is a layout component, else null
     * (the card draws the columns one per line).
     *
     * @param  list<Column|Component>  $table
     * @param  string  $owner  names the table in the error ("The page [reports]")
     *
     * @throws InvalidArgumentException when the table has layout components and no card grid
     */
    public static function layoutOf(array $table, bool $grid, string $owner): ?Stack
    {
        foreach ($table as $component) {
            if ($component instanceof self) {
                if (! $grid) {
                    throw new InvalidArgumentException("{$owner} cannot be registered: its table() has a ".class_basename($component).', and layout components need contentGrid() (a table stays tabular).');
                }

                return Stack::make($table);
            }
        }

        return null;
    }

    /**
     * The classes of the component's box in the card.
     */
    abstract public function classes(): string;
}
