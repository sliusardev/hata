<?php

namespace Hata\Forms\Components;

use Closure;

/**
 * A value the form holds and gives back without drawing it (Filament's name): what a repeater's row is about, set by the
 * page. The browser can still change it, as any value of a form, so `rules()` say what it may be.
 */
class Hidden extends Field
{
    protected function typeRules(): array
    {
        return [
            function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_scalar($value)) {
                    $fail('validation.string')->translate();
                }
            },
        ];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return is_scalar($formValue) && $formValue !== '' ? $formValue : null;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_scalar($stored) ? $stored : null;
    }

    /**
     * Never drawn: the forms and the rows pass the field over.
     */
    public function view(): string
    {
        return 'hidden';
    }
}
