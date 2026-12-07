<?php

namespace Hata\Support\Content\Fields;

class Number extends Field
{
    /**
     * In a resource's form: no other record of the model may hold the same value (the record itself excepted).
     */
    public bool $isUnique = false;

    public function unique(): static
    {
        $this->isUnique = true;

        return $this;
    }

    protected function typeRules(): array
    {
        return ['numeric'];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return is_numeric($formValue) ? $formValue + 0 : null;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_numeric($stored) ? $stored : '';
    }

    public function view(): string
    {
        return 'number';
    }
}
