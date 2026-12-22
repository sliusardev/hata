<?php

namespace Hata\Forms\Components;

use Hata\Forms\Components\Concerns\HasPlaceholder;

class Textarea extends Field
{
    use HasPlaceholder;

    /**
     * The length the text should keep to (`recommendedLength()`), null for none.
     */
    public ?int $recommendedLength = null;

    /**
     * How many lines the input shows (`rows()`).
     */
    public int $rows = 3;

    /**
     * The lines the input shows before it scrolls (Filament's name); it may be dragged taller.
     */
    public function rows(int $rows): static
    {
        $this->rows = max(1, $rows);

        return $this;
    }

    /**
     * The most characters a text may have (`maxLength()`).
     */
    public int $maxLength = 5000;

    /**
     * The most characters the text may have, instead of 5000 (Filament's name); the column must have the room.
     */
    public function maxLength(int $length): static
    {
        $this->maxLength = max(1, $length);

        return $this;
    }

    /**
     * Shows "N / <length>" under the field as one types, turning amber past it: a recommendation, not a rule (Hata's
     * own; Filament has no such method: a limit is `maxLength()`/`rules(['max:…'])`). Counted in the browser by
     * Alpine from the field's state, with no request.
     */
    public function recommendedLength(?int $length): static
    {
        $this->recommendedLength = $length !== null && $length > 0 ? $length : null;

        return $this;
    }

    protected function typeRules(): array
    {
        return ['string', 'max:'.$this->maxLength];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return is_string($formValue) && trim($formValue) !== '' ? trim($formValue) : null;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_string($stored) ? $stored : '';
    }

    public function view(): string
    {
        return 'textarea';
    }
}
