<?php

namespace Tests\Fixtures\Resources\RelationManagers;

use Hata\Resources\RelationManagers\RelationManager;

/**
 * A category's products (`ProductCategory::products()`): translatable records, so their resource's pages.
 */
class CategoryProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';
}
