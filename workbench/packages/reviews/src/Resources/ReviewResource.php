<?php

namespace Acme\Reviews\Resources;

use Acme\Reviews\Models\Review;
use Hata\Actions\Action;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Resources\RelationManagers\DeliveriesRelationManager;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\TernaryFilter;

/**
 * Every label comes from the package's files: none is written here.
 */
class ReviewResource extends Resource
{
    public static string $model = Review::class;

    public function translationPrefix(): string
    {
        return 'acme-reviews::';
    }

    public function navigationGroup(): string
    {
        return 'reviews';
    }

    public function form(): array
    {
        return [TextInput::make('author')->required(), TextInput::make('rating')->integer()->required(), Toggle::make('approved')];
    }

    public function table(): array
    {
        return [TextColumn::make('author'), TextColumn::make('rating')];
    }

    public function filters(): array
    {
        return [TernaryFilter::make('approved')];
    }

    public function recordActions(): array
    {
        return [Action::make('approve')->action(fn (Review $record) => $record->update(['approved' => true]))];
    }

    public function getRelations(): array
    {
        return [RepliesRelationManager::class, DeliveriesRelationManager::class];
    }
}
