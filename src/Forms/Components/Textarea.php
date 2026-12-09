<?php

namespace Hata\Forms\Components;

use Hata\Forms\Components\Concerns\HasPlaceholder;

class Textarea extends Field
{
    use HasPlaceholder;

    protected function typeRules(): array
    {
        return ['string', 'max:5000'];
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
