<?php

namespace Tests\Fixtures;

use Hata\Support\Content\ContentType;

/**
 * Test-only taxonomy of the products fixture type, for the tests that need a taxonomy of a type of their own.
 */
class BrandsType extends ContentType
{
    public function key(): string
    {
        return 'brands';
    }

    public function label(): string
    {
        return 'Brand';
    }

    public function pluralLabel(): string
    {
        return 'Brands';
    }

    public function icon(): string
    {
        return 'tag';
    }

    public function hierarchical(): bool
    {
        return false;
    }

    public function base(string $locale): ?string
    {
        return 'brands';
    }

    public function taxonomyOf(): array
    {
        return ['products'];
    }
}
