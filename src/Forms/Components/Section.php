<?php

namespace Hata\Forms\Components;

use Hata\Forms\Components\Concerns\HasJsVisibility;
use Hata\Support\Translation\VendorTranslations;
use InvalidArgumentException;

/**
 * A group of a resource's fields, drawn as a card with a heading (`Section::make('hata_resources.machines.sections.main')
 * ->schema([...])`), in the main column or, with `aside()`, in the side one. It only arranges the form: its fields
 * are the resource's fields as if they were listed one by one. `visibleJs()`/`hiddenJs()` show or hide the whole card in
 * the browser; its fields stay in the form.
 */
class Section
{
    use HasJsVisibility;

    /**
     * @var list<Field>
     */
    public array $fields = [];

    public bool $isAside = false;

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
     * Draws the section in the side column of the form.
     */
    public function aside(): static
    {
        $this->isAside = true;

        return $this;
    }

    public function labelText(): string
    {
        return VendorTranslations::label($this->labelKey);
    }
}
