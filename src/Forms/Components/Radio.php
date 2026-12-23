<?php

namespace Hata\Forms\Components;

use Hata\Forms\Components\Concerns\ResponsiveColumns;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\FormPlace;
use InvalidArgumentException;
use LogicException;

/**
 * A choice of fixed options drawn as radio buttons (Filament's `Radio`): `Radio::make('format')->options([...])`, the
 * options stacked, in a row with `inline()`, or as selectable cards in a grid with `cards()` and `columns()`; a line
 * under an option with `descriptions()`, and colour dots in its card with Hata's own `swatches()` (Filament has no
 * counterpart). It is a `Select` underneath: the same `options()` (labels are translation keys, translated as a
 * select's), `disableOptionWhen()`, value rules (one of the options, not a disabled one unless it is the value the
 * form started with) and storage (the option's value as a string), so every place that reads a select's value reads a
 * radio's too. It has no empty choice and no dropdown: `placeholder()` and `searchable()` mean nothing here, and
 * `getSearchResultsUsing()` is refused.
 *
 * Applies wherever a `Select` does: a resource's form, a page's form, a content type, a theme's settings (a manifest
 * declares it as any field: `Radio::make('preset')->options([...])->cards()->swatches([...])`) and a repeater's rows.
 * No query: the options are given.
 */
class Radio extends Select
{
    /**
     * Matches a colour a swatch may hold: a hex colour or a CSS colour function (`oklch(0.6 0.2 250)`), nothing that
     * could end the `style` attribute's declaration.
     */
    public const string SWATCH_PATTERN = '/^(#[0-9a-fA-F]{3,8}|(?!url\()[a-z-]+\([0-9a-zA-Z.,%\s\/-]*\))$/D';

    public bool $isInline = false;

    public bool $asCards = false;

    /**
     * The cards' grid per breakpoint (`columns()`), none for one card per row.
     *
     * @var array<string, int>
     */
    public array $columns = [];

    /**
     * @var array<string, string>
     */
    public array $descriptions = [];

    /**
     * @var array<string, list<string>>
     */
    public array $swatches = [];

    /**
     * The Blade view drawn at the top of each card (`optionPreview()`), or null.
     */
    public ?string $optionPreview = null;

    /**
     * The options in a row instead of stacked (Filament's name).
     */
    public function inline(bool $condition = true): static
    {
        $this->isInline = $condition;

        return $this;
    }

    /**
     * The options drawn as selectable cards (Hata's name; Filament's `ToggleButtons` and its radio cards are near):
     * each card holds the option's swatches, label and description, the chosen one highlighted.
     */
    public function cards(bool $condition = true): static
    {
        $this->asCards = $condition;

        return $this;
    }

    /**
     * The cards in a grid (Filament's name): a number of columns from the `lg` breakpoint up, or a number per
     * breakpoint (`['default' => 2, 'sm' => 3]`), as `Section::columns()` takes it.
     *
     * @param  int|array<string, int>  $columns
     *
     * @throws InvalidArgumentException for an unknown breakpoint or a count outside 1 to 12
     */
    public function columns(int|array $columns): static
    {
        $this->columns = ResponsiveColumns::columns($columns, "The radio [{$this->name}]'s columns()");

        return $this;
    }

    /**
     * A line under an option (Filament's name): `value => translation key or text`.
     *
     * @param  array<int|string, string>  $descriptions
     */
    public function descriptions(array $descriptions): static
    {
        $this->descriptions = [];

        foreach ($descriptions as $value => $description) {
            $this->descriptions[(string) $value] = $description;
        }

        return $this;
    }

    /**
     * Colour dots in an option's card (Hata's own, no Filament counterpart): `value => ['#2563eb', 'oklch(…)', …]`.
     *
     * @param  array<int|string, list<string>>  $swatches
     *
     * @throws InvalidArgumentException when a colour is not a hex colour or a CSS colour function
     */
    public function swatches(array $swatches): static
    {
        $this->swatches = [];

        foreach ($swatches as $value => $colors) {
            foreach ($colors as $color) {
                if (preg_match(self::SWATCH_PATTERN, trim($color)) !== 1) {
                    throw new InvalidArgumentException("The radio [{$this->name}]'s swatches() for [{$value}]: a colour is a hex colour or a CSS colour function.");
                }
            }

            $this->swatches[(string) $value] = array_map(trim(...), $colors);
        }

        return $this;
    }

    /**
     * A Blade view drawn at the top of each option's card, such as a small drawing of a layout (Hata's own): it
     * receives the option's `$value`.
     */
    public function optionPreview(string $view): static
    {
        $this->optionPreview = $view;

        return $this;
    }

    /**
     * The description's translation key or text of an option, or null.
     */
    public function descriptionOf(int|string $value): ?string
    {
        return $this->descriptions[(string) $value] ?? null;
    }

    /**
     * @return list<string>
     */
    public function swatchesOf(int|string $value): array
    {
        return $this->swatches[(string) $value] ?? [];
    }

    /**
     * The classes of the box holding the options: the cards' grid, a row, or a stack.
     */
    public function optionsClasses(): string
    {
        if ($this->asCards) {
            return implode(' ', ['grid', 'gap-3', ...(isset($this->columns['default']) ? [] : ['grid-cols-1']), ...ResponsiveColumns::classes($this->columns, 'grid-cols')]);
        }

        return $this->isInline ? 'flex flex-wrap gap-x-6 gap-y-3' : 'space-y-3';
    }

    public function problemIn(FormPlace $place): ?string
    {
        if ($this->searchResultsCallback !== null) {
            return 'uses getSearchResultsUsing(): a radio draws every option it has. Use a Select for a search.';
        }

        if ($this->searchableOptions === true) {
            return 'uses searchable(): a radio draws every option it has, with no dropdown to search. Remove searchable(), or use a Select.';
        }

        return parent::problemIn($place);
    }

    /**
     * @throws LogicException always: a radio draws the options it is given; a record chosen among related ones is a
     *                        `Select` with `relationship()`
     */
    public function relationship(string $name, string $titleAttribute = 'name'): BelongsToSelect
    {
        throw new LogicException("The radio [{$this->name}] cannot take relationship(): use a Select for a related record.");
    }

    public function view(): string
    {
        return 'radio';
    }
}
