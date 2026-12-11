<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Public pages in a tree at `/catalog/<parent…>/<slug>` (`/kataloh/…` in Ukrainian). Not registered by default: the
 * tests register it.
 */
class CatalogSectionResource extends Resource
{
    public static string $model = CatalogSection::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Select::make('parent_id')->relationship('parent', 'name'),
            TextInput::make('position')->numeric()->shared(),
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
        return PublicAddress::base(['en' => 'catalog', 'uk' => 'kataloh'])->nestedIn('parent');
    }
}
