<?php

namespace Hata\Tables\Columns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A column drawing the value as text (`TextColumn::make('name')`), or as a badge (`badge()`), a date (`date()`) or a
 * relation's count (`TextColumn::make('machines_count')->counts('machines')`).
 *
 * A text column can shorten a long value: `limit()` and `words()` cut it (the whole value becomes the tooltip),
 * `lineClamp()` hides the lines after the first few, `wrap()` lets it wrap, `tooltip()` names the text shown on hover.
 * Only the drawn text is shortened: search and sort read the whole value.
 *
 * A text, badge or count column draws its value through `formatStateUsing(fn ($state, $record) => …)`, else through
 * `labels([value => label])`, else, on a resource's list, through the option labels of the form's `Select` of the same
 * name; then it is shortened. Search and sort read the stored value.
 *
 * `weight()`, `size()` and `color()` style the drawn text (a card's title, a muted line), in a table and in a card.
 *
 * `description()` draws a small muted line under the value (or above it), as Filament's: on a resource with public
 * pages the list's first text column has the record's public address there by default.
 */
class TextColumn extends Column
{
    /**
     * The date in the admin's timezone (a date without a time is shown as it is).
     */
    public function date(): static
    {
        $this->format = 'date';

        return $this;
    }

    /**
     * The value in a badge, colored by value (`['new' => 'sky', 'done' => 'green']`; zinc for the others).
     *
     * @param  array<string, string>  $colors
     */
    public function badge(array $colors = []): static
    {
        $this->format = 'badge';
        $this->colors = $colors;

        return $this;
    }

    /**
     * The number of the record's related rows (`withCount`): the column is named `<relation>_count`, Laravel's name of
     * the counted attribute (`TextColumn::make('machines_count')->counts('machines')`). Sortable with `sortable()`.
     *
     * @throws InvalidArgumentException when the column is named otherwise
     */
    public function counts(string $relation): static
    {
        $expected = Str::snake($relation).'_count';

        if ($this->name !== $expected) {
            throw new InvalidArgumentException("The column [{$this->name}] counts [{$relation}], so it is named {$expected}.");
        }

        $this->countOf = $relation;

        return $this;
    }

    /**
     * Cuts the drawn text to `$length` characters and adds `$end`; a cut value is shown whole on hover.
     */
    public function limit(int $length = 100, string $end = '…'): static
    {
        $this->limit = $this->atLeastOne('limit', $length);
        $this->limitEnd = $end;

        return $this;
    }

    /**
     * Cuts the drawn text to `$words` words and adds `$end`; a cut value is shown whole on hover.
     */
    public function words(int $words = 100, string $end = '…'): static
    {
        $this->words = $this->atLeastOne('words', $words);
        $this->wordsEnd = $end;

        return $this;
    }

    /**
     * Shows at most `$lines` lines of the text and hides the rest; the cell wraps.
     */
    public function lineClamp(int $lines): static
    {
        $this->lineClamp = $this->atLeastOne('lineClamp', $lines);

        return $this;
    }

    /**
     * Lets the text wrap inside the cell (a table's cells stay on one line otherwise).
     */
    public function wrap(): static
    {
        $this->wrap = true;

        return $this;
    }

    /**
     * The text shown on hovering the value: a translation key or a plain string, or a `Closure(Model): ?string`
     * reading the row's record (no query of its own: read what the page already loaded).
     *
     * @param  string|Closure(Model): mixed  $tooltip
     */
    public function tooltip(string|Closure $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    /**
     * The text drawn for the value: the closure receives the stored value and the row's record and returns the text
     * (no query of its own: read what the page already loaded). A badge keeps its colour by the stored value; search
     * and sort read the stored value; `limit()` and `words()` shorten the returned text.
     *
     * @param  Closure(mixed, Model): mixed  $format
     */
    public function formatStateUsing(Closure $format): static
    {
        $this->formatState = $format;

        return $this;
    }

    /**
     * The text drawn for each stored value (`['in_work' => 'hata_resources.orders.statuses.in_work']`): a translation
     * key or a plain string; a value without a label is drawn as stored. On a resource's list a column named like a
     * `Select` of the form has that Select's option labels without it.
     *
     * @param  array<array-key, string>  $labels
     */
    public function labels(array $labels): static
    {
        $this->labels = $labels;

        return $this;
    }

    /**
     * A small muted line under the value (`'below'`, the default) or above it (`'above'`), truncated to the cell: a
     * translation key or a plain string, or a `Closure(Model): ?string` reading the row's record (no query of its
     * own: read what the page already loaded). Null draws none: on a resource with public pages it turns off the
     * public address its list's first column shows by default; any other description replaces it.
     *
     * @param  string|(Closure(Model): mixed)|null  $description
     */
    public function description(string|Closure|null $description, string $position = 'below'): static
    {
        $this->description = $description;
        $this->describes = true;
        $this->descriptionPosition = $this->oneOf('description', $position, ['below', 'above']);

        return $this;
    }

    /**
     * The text's weight: `medium`, `semibold` or `bold`.
     */
    public function weight(string $weight): static
    {
        $this->weight = $this->oneOf('weight', $weight, ['medium', 'semibold', 'bold']);

        return $this;
    }

    /**
     * The text's size: `xs`, `sm`, `base` or `lg`.
     */
    public function size(string $size): static
    {
        $this->size = $this->oneOf('size', $size, ['xs', 'sm', 'base', 'lg']);

        return $this;
    }

    /**
     * The text's color: `gray` (a muted line), `primary` (the panel's accent), `danger`, `success` or `warning`. A
     * badge is coloured by `badge([value => color])` instead.
     */
    public function color(string $color): static
    {
        $this->textColor = $this->oneOf('color', $color, ['gray', 'primary', 'danger', 'success', 'warning']);

        return $this;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function oneOf(string $method, string $value, array $allowed): string
    {
        if (! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException("A text column's {$method}() is ".implode(', ', $allowed).", [{$value}] given.");
        }

        return $value;
    }
}
