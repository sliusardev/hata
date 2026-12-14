<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Public pages at the site's root, in a tree (`/<parent…>/<slug>`), beside content's pages. Not registered by
 * default: the tests register it.
 */
class LandingResource extends Resource
{
    public static string $model = Landing::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Select::make('parent_id')->relationship('parent', 'name'),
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
        return PublicAddress::root()->nestedIn('parent');
    }
}
