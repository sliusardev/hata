<?php

namespace Tests\Fixtures\Resources\RelationManagers;

use Hata\Resources\RelationManagers\RelationManager;
use Tests\Fixtures\Resources\PromoBlocksResource;

/**
 * An author's promo blocks (`Author::promos()`, a `hasMany` of `Entry`), named to the promo blocks' group: each row is
 * its own member's.
 */
class AuthorPromosRelationManager extends RelationManager
{
    protected static string $relationship = 'promos';

    protected static ?string $relatedResource = PromoBlocksResource::class;
}
