<?php

namespace Tests\Fixtures\Resources\RelationManagers;

use Hata\Content\Types\PagesType;
use Hata\Resources\RelationManagers\RelationManager;

/**
 * An author's pages (`Author::pages()`, a `hasMany` of `Entry`), named to the pages content type: the type narrows the
 * records and lays out the table.
 */
class AuthorPagesRelationManager extends RelationManager
{
    protected static string $relationship = 'pages';

    protected static ?string $relatedResource = PagesType::class;
}
