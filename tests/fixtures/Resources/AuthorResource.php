<?php

namespace Tests\Fixtures\Resources;

use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\Resources\RelationManagers\AuthorPagesRelationManager;
use Tests\Fixtures\Resources\RelationManagers\AuthorPromosRelationManager;

/**
 * Authors with their pages and promo blocks under the record. Not registered by default; open to every user.
 */
class AuthorResource extends Resource
{
    public static string $model = Author::class;

    public function key(): string
    {
        return 'authors';
    }

    public function form(): array
    {
        return [];
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }

    public function getRelations(): array
    {
        return [AuthorPagesRelationManager::class, AuthorPromosRelationManager::class];
    }

    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        return true;
    }
}
