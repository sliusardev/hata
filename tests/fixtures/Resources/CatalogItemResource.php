<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Public pages under a section's, sharing the catalogue's base; the summary, a drawing and a gallery are public, the
 * cost never. Not
 * registered by default: the tests register it.
 */
class CatalogItemResource extends Resource
{
    public static string $model = CatalogItem::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Select::make('section_id')->relationship('section', 'name'),
            Textarea::make('summary'),
            TextInput::make('secret_cost')->numeric(),
            MediaFile::make('photo_id'),
            MediaFile::make('drawing_id')->accept('image'),
            Gallery::make('gallery'),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable(),
        ];
    }

    public function publicAddress(): ?PublicAddress
    {
        return PublicAddress::under(CatalogSectionResource::class, 'section')
            ->fields(['summary', 'drawing_id', 'gallery'])
            ->description('summary')
            ->image('photo_id');
    }
}
