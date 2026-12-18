<?php

namespace Tests\Fixtures\Resources;

use Tests\Fixtures\Resources\RelationManagers\CategoryProductsRelationManager;

/**
 * Product categories listing their products' manager: a translatable parent and child, booted with routes by the
 * tests that need both (`withBootConfig()`).
 */
class ShelfCategoryResource extends ProductCategoryResource
{
    public function key(): string
    {
        return 'shelf-categories';
    }

    public function getRelations(): array
    {
        return [CategoryProductsRelationManager::class];
    }
}
