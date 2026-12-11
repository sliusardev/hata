<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Public pages under a section's, for the foreign key a delete for good leaves to the database. Not registered by
 * default: the tests register it.
 */
class CatalogPartResource extends Resource
{
    public static string $model = CatalogPart::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Select::make('section_id')->relationship('section', 'name'),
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
        return PublicAddress::under(CatalogSectionResource::class, 'section');
    }
}
