<?php

namespace Hata\Actions;

use InvalidArgumentException;

/**
 * Several actions drawn as one dropdown (Filament's `ActionGroup`): `ActionGroup::make([...])->label('More')->icon(…)`;
 * `dropdown(false)` draws them inline, set apart by a divider. Each action keeps its own name, checks and modal: the
 * runner finds it by its name inside the group. In a page header a group drawn as the "⋮" icon (not `button()`, not
 * `dropdown(false)`) is no menu of its own: its actions join the header's one "⋮" menu, set apart (`mergesIntoHeaderMenu()`).
 */
class ActionGroup
{
    protected ?string $label = null;

    protected ?string $icon = 'ellipsis-vertical';

    protected ?string $color = null;

    protected ?string $view = null;

    protected ?string $tooltip = null;

    protected string $dropdownPlacement = 'bottom-end';

    protected bool $isDropdown = true;

    /**
     * @param  list<Action>  $actions
     */
    final public function __construct(protected array $actions) {}

    /**
     * @param  array<array-key, mixed>  $actions
     *
     * @throws InvalidArgumentException when an item is no action (groups do not nest)
     */
    public static function make(array $actions): static
    {
        foreach ($actions as $action) {
            if (! $action instanceof Action) {
                throw new InvalidArgumentException('An ActionGroup holds actions, '.get_debug_type($action).' given (groups do not nest).');
            }
        }

        return new static(array_values($actions));
    }

    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function color(?string $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function button(): static
    {
        $this->view = 'button';

        return $this;
    }

    public function iconButton(): static
    {
        $this->view = 'iconButton';

        return $this;
    }

    public function tooltip(?string $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    /**
     * Where the dropdown opens: `bottom-end` (the default), `bottom-start`, `top-end`, `top-start`.
     */
    public function dropdownPlacement(string $placement): static
    {
        if (! in_array($placement, ['bottom-end', 'bottom-start', 'top-end', 'top-start'], true)) {
            throw new InvalidArgumentException("An ActionGroup opens bottom-end, bottom-start, top-end or top-start, [{$placement}] given.");
        }

        $this->dropdownPlacement = $placement;

        return $this;
    }

    /**
     * `dropdown(false)`: its actions inline, set apart by a divider.
     */
    public function dropdown(bool $condition = true): static
    {
        $this->isDropdown = $condition;

        return $this;
    }

    /**
     * @return list<Action>
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * @param  list<Action>  $actions
     *
     * @internal `ActionList::compile()`: the group with its compiled copies
     */
    public function withActions(array $actions): static
    {
        $group = clone $this;
        $group->actions = $actions;

        return $group;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function getView(): ?string
    {
        return $this->view;
    }

    public function getTooltip(): ?string
    {
        return $this->tooltip;
    }

    public function getDropdownPlacement(): string
    {
        return $this->dropdownPlacement;
    }

    /**
     * Whether a page header draws the group's actions in its own "⋮" menu (the group's default look) instead of as
     * the group.
     */
    public function mergesIntoHeaderMenu(): bool
    {
        return $this->isDropdown && $this->view !== 'button';
    }

    public function isDropdown(): bool
    {
        return $this->isDropdown;
    }
}
