<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Tests\Fixtures\Resources\RelationManagers\MachineTagsRelationManager;

/**
 * The browser suite's machines (`browser-machines`): a folded, remembered section in the form and the tags manager
 * under it, whose attach dialog searches on the server once there are 50 tags or more.
 */
class BrowserMachineResource extends MachineResource
{
    public function key(): string
    {
        return 'browser-machines';
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Section::make('Details')->collapsed()->persistCollapsed()->schema([TextInput::make('model')]),
        ];
    }

    public function getRelations(): array
    {
        return [MachineTagsRelationManager::class];
    }
}
