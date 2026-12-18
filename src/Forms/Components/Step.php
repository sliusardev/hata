<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Support\Translation\VendorTranslations;

/**
 * One step of an action's form (Filament's `Step`): `Step::make('Details')->description('…')->icon('user')
 * ->schema([TextInput::make('name')])`, given to `Action::steps()` and valid only there. The modal draws the steps as a
 * numbered header with Back and Next; Next validates the fields of the current step only, and Submit (on the last)
 * the whole form.
 */
final class Step
{
    private ?string $description = null;

    private ?string $icon = null;

    /**
     * @var array<mixed>|Closure
     */
    private array|Closure $components = [];

    private function __construct(private readonly string $label) {}

    /**
     * @param  string  $label  a translation key or a text
     */
    public static function make(string $label): self
    {
        return new self($label);
    }

    public function description(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * The step's fields and sections, as a form's.
     *
     * @param  array<mixed>|Closure  $components
     */
    public function schema(array|Closure $components): self
    {
        $this->components = $components;

        return $this;
    }

    public function getLabel(): string
    {
        return VendorTranslations::label($this->label);
    }

    public function getDescription(): ?string
    {
        return $this->description === null ? null : VendorTranslations::label($this->description);
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    /**
     * The step's components, a closure's evaluated with what the action gives it.
     *
     * @param  Closure(Closure): mixed  $evaluate
     * @return array<mixed>
     */
    public function getComponents(Closure $evaluate): array
    {
        $components = $this->components instanceof Closure ? $evaluate($this->components) : $this->components;

        return is_array($components) ? $components : [];
    }
}
