<?php

namespace Tests\Fixtures\Forms;

use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use InvalidArgumentException;

/**
 * A test-only container: its fields in a plain CSS grid, drawn by a view of its own (`fixtures::forms.test-grid`).
 * Proves the form core reaches containers only through `Container` and `Hata\Forms\Schema`.
 */
class TestGrid implements Container
{
    /**
     * @var list<Field>
     */
    public array $fields = [];

    public bool $aside = false;

    public static function make(): static
    {
        return new static;
    }

    /**
     * @param  array<mixed>  $fields
     */
    public function schema(array $fields): static
    {
        $this->fields = [];

        foreach ($fields as $field) {
            if (! $field instanceof Field) {
                throw new InvalidArgumentException('The test grid holds fields only.');
            }

            $this->fields[] = $field;
        }

        return $this;
    }

    public function aside(): static
    {
        $this->aside = true;

        return $this;
    }

    public function children(): array
    {
        return $this->fields;
    }

    public function isAside(): bool
    {
        return $this->aside;
    }

    public function view(): string
    {
        return 'fixtures::forms.test-grid';
    }

    public function withChildren(array $children): static
    {
        return (clone $this)->schema(array_values($children));
    }
}
