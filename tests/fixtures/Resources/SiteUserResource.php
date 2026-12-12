<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Resources\UserResource;
use Hata\Tables\Columns\TextColumn;

/**
 * A site's subclass of Hata's users resource, named in `hata.users.resource`: one more field (the workbench users
 * table's `gender` column) and one more column.
 */
class SiteUserResource extends UserResource
{
    public function form(): array
    {
        return [
            ...parent::form(),
            Section::make('Personal')->schema([
                TextInput::make('gender')->rules(['max:20']),
            ]),
        ];
    }

    public function table(): array
    {
        return [
            ...parent::table(),
            TextColumn::make('gender'),
        ];
    }
}
