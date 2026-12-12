<?php

namespace Hata\Forms\Components;

class Toggle extends Field
{
    public function validationRules(): array
    {
        return ['boolean', ...$this->addedRules()];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return (bool) $formValue;
    }

    public function toForm(mixed $stored): mixed
    {
        return (bool) $stored;
    }

    public function view(): string
    {
        return 'toggle';
    }
}
