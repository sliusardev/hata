<?php

namespace Hata\Actions\Concerns;

use Closure;
use Hata\Actions\Action;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * An action's look: its label, icon, colour, view (link, button, icon button), size, tooltip and extra attributes.
 *
 * @mixin Action
 */
trait HasLook
{
    protected string|Closure|null $label = null;

    /**
     * The translation keys tried, in order, for an action without `label()` (the owner's lines, then Hata's).
     *
     * @var list<string>
     */
    protected array $labelKeys = [];

    protected string|Closure|null $icon = null;

    protected string|Closure|null $color = null;

    protected string $size = 'sm';

    protected bool $isOutlined = false;

    protected string|Closure|null $tooltip = null;

    protected string $iconPosition = 'before';

    /**
     * In a page header: true always in the "⋮" menu, false always a button, null by the width (`inMenu()`).
     */
    protected ?bool $inMenu = null;

    /**
     * @var array<string, mixed>
     */
    protected array $extraAttributes = [];

    /**
     * A translation key, a text, or a closure.
     */
    public function label(string|Closure|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function icon(string|Closure|null $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * `primary`, `success`, `warning`, `danger`, `info` or `gray`.
     */
    public function color(string|Closure|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function button(): static
    {
        $this->view = 'button';

        return $this;
    }

    public function link(): static
    {
        $this->view = 'link';

        return $this;
    }

    /**
     * Drawn as its icon alone (it needs `icon()`), labelled for screen readers and by its tooltip.
     */
    public function iconButton(): static
    {
        $this->view = 'iconButton';

        return $this;
    }

    /**
     * Where a page header draws the action: `inMenu()` always as an item of the header's "⋮" menu, `inMenu(false)`
     * always as a button; not called, a button from `sm` up and an item of "⋮" on a phone (a `primary` one stays a
     * button). Only the page header reads it; elsewhere the action is drawn as its place draws it.
     */
    public function inMenu(bool $condition = true): static
    {
        $this->inMenu = $condition;

        return $this;
    }

    /**
     * True: always in the header's "⋮"; false: always a button; null: by the width.
     */
    public function getInMenu(): ?bool
    {
        return $this->inMenu;
    }

    public function outlined(bool $condition = true): static
    {
        $this->isOutlined = $condition;

        return $this;
    }

    public function size(string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function tooltip(string|Closure|null $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    /**
     * `before` (the default) or `after` the label.
     */
    public function iconPosition(string $position): static
    {
        if (! in_array($position, ['before', 'after'], true)) {
            throw new InvalidArgumentException("The action [{$this->name}] takes the icon position before or after, [{$position}] given.");
        }

        $this->iconPosition = $position;

        return $this;
    }

    /**
     * Attributes added to the button or link (`['data-test' => '…']`); never a `wire:` or `x-` one, which would bypass
     * the runner.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function extraAttributes(array $attributes): static
    {
        foreach (array_keys($attributes) as $key) {
            if (preg_match('/\A(wire:|x-|@|:|on)/i', $key) === 1) {
                throw new InvalidArgumentException("The action [{$this->name}] is given the attribute [{$key}]: an action runs through its own call, so no wire:, x-, @, : or on… attribute.");
            }
        }

        $this->extraAttributes = [...$this->extraAttributes, ...$attributes];

        return $this;
    }

    /**
     * The translation keys tried for an action without `label()`.
     *
     * @internal `ActionList::compile()`
     *
     * @param  list<string>  $keys
     */
    public function labelKeys(array $keys): static
    {
        $this->labelKeys = $keys;

        return $this;
    }

    /**
     * The owner's own line for the action (`labelKeys()`: `hata_resources.<key>.actions.<name>`), when it has one: a
     * ready action whose label is worked out (Create's `createLabel()`) asks it first.
     */
    protected function ownLabelLine(): ?string
    {
        foreach ($this->labelKeys as $key) {
            if (Lang::has($key) && is_string($line = __($key))) {
                return $line;
            }
        }

        return null;
    }

    /**
     * Its `label()`, else the first of its owner's and Hata's lines there is, else its name as a sentence
     * (`forceDelete` is "Force delete").
     */
    public function getLabel(): string
    {
        // a closure that gives null falls back to the lines below
        $label = $this->label === null ? null : $this->evaluate($this->label);

        if (is_string($label)) {
            return VendorTranslations::label($label);
        }

        foreach ([...$this->labelKeys, "hata::actions.{$this->name}"] as $key) {
            if (Lang::has($key) && is_string($line = __($key))) {
                return $line;
            }
        }

        return Str::of($this->name)->snake()->replace(['_', '-'], ' ')->ucfirst()->toString();
    }

    public function getIcon(): ?string
    {
        $icon = $this->evaluate($this->icon);

        return is_string($icon) && $icon !== '' ? $icon : null;
    }

    public function getColor(): ?string
    {
        $color = $this->evaluate($this->color);

        return is_string($color) ? $color : null;
    }

    public function getView(): ?string
    {
        return $this->view;
    }

    public function getSize(): string
    {
        return $this->size;
    }

    public function isOutlined(): bool
    {
        return $this->isOutlined;
    }

    public function getTooltip(): ?string
    {
        $tooltip = $this->evaluate($this->tooltip);

        return is_string($tooltip) ? VendorTranslations::label($tooltip) : null;
    }

    public function getIconPosition(): string
    {
        return $this->iconPosition;
    }

    /**
     * @return array<string, mixed>
     */
    public function getExtraAttributes(): array
    {
        return $this->extraAttributes;
    }
}
