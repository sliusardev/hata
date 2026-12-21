<?php

namespace Hata\Forms\Components;

use Hata\Forms\Components\Concerns\HasJsVisibility;
use Hata\Forms\Components\Concerns\ResponsiveColumns;
use Hata\Forms\Components\Contracts\Container;
use Hata\Support\Translation\VendorTranslations;
use InvalidArgumentException;

/**
 * A group of a resource's fields, drawn as a card with a heading (`Section::make('hata_resources.machines.sections.main')
 * ->schema([...])`) and, with `description()`, a line under it, in the main column or, with `aside()`, in the side one. It only arranges the form: its fields
 * are the resource's fields as if they were listed one by one. `visibleJs()`/`hiddenJs()` show or hide the whole card in
 * the browser; its fields stay in the form. `columns()` lays its fields out in a grid, each one column wide unless its
 * `columnSpan()` says otherwise. `collapsible()`, `collapsed()` and `persistCollapsed()` (Filament's names) let the heading
 * fold the card in the browser. `icon()` draws a Flux icon before the heading. `inModal()` takes the card out of the form's
 * flow: a button in the page header (or an item of its "⋮": `inMenu()`) opens it in a flyout drawn inside the record form (a resource's or a content
 * type's form only, at its top level: `Form::make()` and `Tab::schema()` refuse it elsewhere).
 */
class Section implements Container
{
    use HasJsVisibility;

    /**
     * @var list<Field>
     */
    public array $fields = [];

    public bool $isAside = false;

    /**
     * A translation key or a plain string drawn under the heading (`description()`), or null.
     */
    public ?string $descriptionKey = null;

    /**
     * The grid's columns per breakpoint (`columns()`); none stacks the fields.
     *
     * @var array<string, int>
     */
    public array $columns = [];

    /**
     * Whether the heading folds the card (`collapsible()`), it starts folded (`collapsed()`), and its state is kept in
     * the browser (`persistCollapsed()`).
     */
    public bool $isCollapsible = false;

    public bool $isCollapsed = false;

    public bool $persistsCollapsed = false;

    /**
     * A Flux icon (micro) before the heading, and on its header button with `inModal()`.
     */
    public ?string $icon = null;

    /**
     * Whether the card is drawn in a flyout opened from the page header (`inModal()`) instead of in its column.
     */
    public bool $isInModal = false;

    /**
     * Where the page header offers an `inModal()` card: true always in its "⋮" menu, false always a button, null by
     * the width (`inMenu()`).
     */
    public ?bool $inMenu = null;

    final public function __construct(public readonly string $labelKey) {}

    /**
     * A translation key or a plain string for the card's heading.
     */
    public static function make(string $labelKey): static
    {
        return new static($labelKey);
    }

    /**
     * @param  array<mixed>  $fields
     *
     * @throws InvalidArgumentException when an item is not a field (a section holds no section)
     */
    public function schema(array $fields): static
    {
        $this->fields = [];

        foreach ($fields as $field) {
            if (! $field instanceof Field) {
                throw new InvalidArgumentException("The section [{$this->labelKey}] holds fields only.");
            }

            $this->fields[] = $field;
        }

        return $this;
    }

    /**
     * A line under the card's heading (Filament's name): a translation key or a plain string.
     */
    public function description(?string $key): static
    {
        $this->descriptionKey = $key === null || trim($key) === '' ? null : $key;

        return $this;
    }

    /**
     * The text under the heading, or null.
     */
    public function descriptionText(): ?string
    {
        return $this->descriptionKey === null ? null : VendorTranslations::label($this->descriptionKey);
    }

    /**
     * Makes the heading a button that folds the card (Filament's name), in the browser: no request, its fields stay in
     * the form. A card holding a validation error is drawn open.
     */
    public function collapsible(bool $condition = true): static
    {
        $this->isCollapsible = $condition;

        return $this;
    }

    /**
     * Starts the card folded (Filament's name); it makes the card collapsible.
     */
    public function collapsed(bool $condition = true): static
    {
        $this->isCollapsed = $condition;
        $this->isCollapsible = $this->isCollapsible || $condition;

        return $this;
    }

    /**
     * Keeps the card's open or folded state in the browser (Filament's name), under
     * `hata.collapsed.<form target>.section.<heading key>@<place>` (`collapseKey()`); it makes the card collapsible.
     */
    public function persistCollapsed(bool $condition = true): static
    {
        $this->persistsCollapsed = $condition;
        $this->isCollapsible = $this->isCollapsible || $condition;

        return $this;
    }

    /**
     * The key the card's state is kept under in the form's scope: `section.`, its heading key and its place in the form
     * (`$at`, the form view's group key), so two sections of one heading keep their own.
     */
    public function collapseKey(string $at = ''): string
    {
        $key = 'section.'.(preg_replace('/[^A-Za-z0-9._-]+/', '-', $this->labelKey) ?? $this->labelKey);

        return $at === '' ? $key : $key.'@'.$at;
    }

    /**
     * A Flux icon drawn (micro) before the heading (Filament's name), and on the header button of an `inModal()` card.
     */
    public function icon(?string $icon): static
    {
        $this->icon = $icon === null || trim($icon) === '' ? null : $icon;

        return $this;
    }

    /**
     * Takes the card out of the form's flow: a button in the page header, before Save, labelled with its heading (and
     * icon), opens it in a flyout drawn inside the record form, so the form's Save saves its fields and the flyout's
     * Done only closes it; a refused save with an error in it opens it again. It is never folded there
     * (`collapsible()` is ignored in the flyout), and with `aside()` it leaves the side column too. A resource's or a
     * content type's section only, at the top of its form: a page's, a theme's, a dialog's or a tab's form refuses it.
     */
    public function inModal(bool $condition = true): static
    {
        $this->isInModal = $condition;

        return $this;
    }

    /**
     * Where the page header offers the card's flyout (it sends the card to one: `inModal()`): `inMenu()` always as an
     * item of the header's "⋮" menu, `inMenu(false)` always as a button; not called, a button from `sm` up and an
     * item of "⋮" on a phone.
     */
    public function inMenu(bool $condition = true): static
    {
        $this->inMenu = $condition;
        $this->isInModal = true;

        return $this;
    }

    public function isInModal(): bool
    {
        return $this->isInModal;
    }

    /**
     * Draws the section in the side column of the form.
     */
    public function aside(): static
    {
        $this->isAside = true;

        return $this;
    }

    /**
     * Lays the fields out in columns (Filament's name): a number of columns from the `lg` breakpoint up (one below, so a
     * phone stacks them), or a number per breakpoint (`['default' => 1, 'md' => 2, 'xl' => 3]`), 1 to 12. A field
     * takes one column, or what its `columnSpan()` says.
     *
     * @param  int|array<string, int>  $columns
     *
     * @throws InvalidArgumentException for an unknown breakpoint or a count outside 1 to 12
     */
    public function columns(int|array $columns): static
    {
        $columns = ResponsiveColumns::columns($columns, "The section [{$this->labelKey}]'s columns()");
        $this->columns = $columns;

        return $this;
    }

    /**
     * The classes of the box holding the fields: a grid with `columns()`, else the fields stacked.
     */
    public function gridClasses(): string
    {
        if ($this->columns === []) {
            return 'space-y-6';
        }

        return implode(' ', ['grid', 'gap-6', ...(isset($this->columns['default']) ? [] : ['grid-cols-1']), ...ResponsiveColumns::classes($this->columns, 'grid-cols')]);
    }

    public function labelText(): string
    {
        return VendorTranslations::label($this->labelKey);
    }

    /**
     * @return list<Field>
     */
    public function children(): array
    {
        return $this->fields;
    }

    public function isAside(): bool
    {
        return $this->isAside;
    }

    /**
     * The card with its heading, its description and its fields (in its `columns()` grid).
     */
    public function view(): string
    {
        return 'hata::partials.admin.forms.section';
    }

    /**
     * @param  array<int, Field|Container>  $children
     */
    public function withChildren(array $children): static
    {
        return (clone $this)->schema(array_values($children));
    }
}
