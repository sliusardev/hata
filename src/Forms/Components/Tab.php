<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Support\Translation\VendorTranslations;
use InvalidArgumentException;

/**
 * One tab of `Tabs` (`Tab::make('Prices')->icon('banknotes')->schema([...])`), Filament's names: it holds fields,
 * `Section`s and further `Tabs`, in the main column (no `aside()` inside a tab). Its id (the query string's value
 * and what the form's tab paths name) is `id()`, else taken from its label (`Tabs::ids()`).
 */
class Tab
{
    /**
     * Flux's badge colors.
     */
    public const array BADGE_COLORS = ['zinc', 'red', 'orange', 'amber', 'yellow', 'lime', 'green', 'emerald', 'teal', 'cyan', 'sky', 'blue', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose'];

    /**
     * @var list<Field|Section|Tabs>
     */
    public array $components = [];

    public ?string $icon = null;

    /**
     * @var string|int|(Closure(): (string|int|null))|null
     */
    public string|int|Closure|null $badge = null;

    public string $badgeColor = 'zinc';

    private ?string $id = null;

    final public function __construct(public readonly string $labelKey) {}

    /**
     * A translation key or a plain string for the tab's label.
     */
    public static function make(string $label): static
    {
        return new static($label);
    }

    /**
     * The tab's Heroicon (Flux's name, `banknotes`), drawn before its label.
     */
    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * A badge after the label: a text, a number or a closure giving one (a count), read when the tab is drawn.
     *
     * @param  string|int|(Closure(): (string|int|null))|null  $badge
     */
    public function badge(string|int|Closure|null $badge): static
    {
        $this->badge = $badge;

        return $this;
    }

    /**
     * @throws InvalidArgumentException when the color is not one of Flux's badge colors
     */
    public function badgeColor(string $color): static
    {
        if (! in_array($color, self::BADGE_COLORS, true)) {
            throw new InvalidArgumentException("The badge color [{$color}] of the tab [{$this->labelKey}] is not one of Flux's badge colors (".implode(', ', self::BADGE_COLORS).').');
        }

        $this->badgeColor = $color;

        return $this;
    }

    /**
     * @param  array<mixed>  $components  fields, sections and tabs
     *
     * @throws InvalidArgumentException when an item is none of those, or is sent `aside()`
     */
    public function schema(array $components): static
    {
        $this->components = [];

        foreach ($components as $component) {
            if (! $component instanceof Field && ! $component instanceof Section && ! $component instanceof Tabs) {
                throw new InvalidArgumentException("The tab [{$this->labelKey}] holds fields, sections and tabs only, not [".get_debug_type($component).'].');
            }

            if (! $component instanceof Tabs && $component->isAside) {
                $name = $component instanceof Field ? $component->name : $component->labelKey;

                throw new InvalidArgumentException("The tab [{$this->labelKey}] holds no aside() component: [{$name}] is drawn in the tab. Remove aside().");
            }

            $this->components[] = $component;
        }

        return $this;
    }

    /**
     * The tab's id, when its label repeats or should not name it (`?tab=seo-meta`).
     *
     * @throws InvalidArgumentException when the id is not a slug
     */
    public function id(string $id): static
    {
        if (preg_match(Tabs::ID_FORMAT, $id) !== 1) {
            throw new InvalidArgumentException("The id [{$id}] of the tab [{$this->labelKey}] is not a slug (lower-case letters, digits and single dashes).");
        }

        $this->id = $id;

        return $this;
    }

    /**
     * The id given with `id()`, if any (`Tabs::ids()` gives every tab's).
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    public function getBadge(): string|int|null
    {
        return $this->badge instanceof Closure ? ($this->badge)() : $this->badge;
    }

    public function labelText(): string
    {
        return VendorTranslations::label($this->labelKey);
    }
}
