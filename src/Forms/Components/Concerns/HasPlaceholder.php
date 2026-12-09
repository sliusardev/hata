<?php

namespace Hata\Forms\Components\Concerns;

/**
 * `placeholder()`: a text shown inside the empty input (a translation key or plain text). On a `Select` it is the
 * label of the empty choice instead of "None".
 */
trait HasPlaceholder
{
    public ?string $placeholderKey = null;

    /**
     * A translation key, or plain text, shown inside the empty input (on a select: the label of the empty choice).
     */
    public function placeholder(string $key): static
    {
        $this->placeholderKey = $key;

        return $this;
    }

    public function getPlaceholder(): ?string
    {
        if ($this->placeholderKey === null) {
            return null;
        }

        $text = __($this->placeholderKey);

        return is_string($text) ? $text : $this->placeholderKey;
    }
}
