<?php

namespace Tests\Fixtures\Resources\RelationManagers;

use Hata\Forms\Components\TextInput;

/**
 * A machine's tags with the pivot's note (`Machine::tags()->withPivot('note')`), edited on attach and edit.
 */
class MachineTagsRelationManager extends TagsRelationManager
{
    public function pivotForm(): array
    {
        return [TextInput::make('note')->rules(['max:50'])];
    }
}
