<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;
use Tests\Fixtures\Resources\RelationManagers\MachinesRelationManager;

class MakerResource extends Resource
{
    public static string $model = Maker::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('country'),
            Select::make('parent_id')->relationship('parent', 'name'),
        ];
    }

    /**
     * The list and the edit page are the site's own (tests/fixtures/views/livewire): the list extends Hata's, the edit
     * page extends nothing of Hata's. Create stays Hata's.
     */
    public function getPages(): array
    {
        return ['index' => 'fixtures.makers-index', 'edit' => 'fixtures.maker-edit'];
    }

    public function getRelations(): array
    {
        return [MachinesRelationManager::class];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('country'),
            TextColumn::make('machines_count')->counts('machines')->sortable(),
        ];
    }
}
