<?php

namespace Hata\Forms\Components;

use Closure;

/**
 * A colour as `#rrggbb`, chosen with the browser's colour picker or typed beside it; stored lowercase.
 */
class ColorPicker extends Field
{
    public const string PATTERN = '/^#[0-9a-fA-F]{6}$/D';

    protected function typeRules(): array
    {
        return [
            'string',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || preg_match(self::PATTERN, trim($value)) !== 1) {
                    $fail(__('hata::content.form.color_invalid'));
                }
            },
        ];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return is_string($formValue) && preg_match(self::PATTERN, trim($formValue)) === 1 ? strtolower(trim($formValue)) : null;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_string($stored) ? $stored : '';
    }

    public function view(): string
    {
        return 'color';
    }
}
