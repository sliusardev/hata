<?php

namespace Hata\Forms\Components;

use Hata\Support\Translation\VendorTranslations;
use InvalidArgumentException;

/**
 * A number chosen on a range input (Filament 4's `Slider`): `Slider::make('quality')->range(50, 100)`, with the
 * current value drawn beside the label as it moves (Alpine, no request) and, with `rangeLabels()`, a word under each
 * end ("Smaller file" … "Better quality").
 *
 * Stores an int (a float when `step()` is a fraction), null when empty; validates `numeric`, `integer` for a whole
 * step, and `between:<min>,<max>`. Everywhere.
 */
class Slider extends Field
{
    public int|float $minValue = 0;

    public int|float $maxValue = 100;

    public int|float $step = 1;

    public ?string $minLabelKey = null;

    public ?string $maxLabelKey = null;

    /**
     * The smallest and the largest value (Filament's name).
     *
     * @throws InvalidArgumentException when the minimum is not below the maximum
     */
    public function range(int|float $minValue, int|float $maxValue): static
    {
        if ($minValue >= $maxValue) {
            throw new InvalidArgumentException("The slider [{$this->name}]: range() needs a minimum below the maximum.");
        }

        $this->minValue = $minValue;
        $this->maxValue = $maxValue;

        return $this;
    }

    /**
     * The step between two values (Filament's name), 1 by default.
     *
     * @throws InvalidArgumentException when the step is not above zero
     */
    public function step(int|float $step): static
    {
        if ($step <= 0) {
            throw new InvalidArgumentException("The slider [{$this->name}]: step() needs a step above zero.");
        }

        $this->step = $step;

        return $this;
    }

    /**
     * A word under each end of the range (Hata's own): translation keys or plain strings, null for none.
     */
    public function rangeLabels(?string $min, ?string $max): static
    {
        $this->minLabelKey = $min;
        $this->maxLabelKey = $max;

        return $this;
    }

    public function minLabel(): ?string
    {
        return $this->minLabelKey === null ? null : VendorTranslations::label($this->minLabelKey);
    }

    public function maxLabel(): ?string
    {
        return $this->maxLabelKey === null ? null : VendorTranslations::label($this->maxLabelKey);
    }

    protected function typeRules(): array
    {
        return ['numeric', ...($this->isWhole() ? ['integer'] : []), "between:{$this->minValue},{$this->maxValue}"];
    }

    public function toStorage(mixed $formValue): mixed
    {
        if (! is_numeric($formValue)) {
            return null;
        }

        return $this->isWhole() ? (int) $formValue : (float) $formValue;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_numeric($stored) ? $stored + 0 : null;
    }

    public function view(): string
    {
        return 'slider';
    }

    private function isWhole(): bool
    {
        return is_int($this->step) && is_int($this->minValue);
    }
}
