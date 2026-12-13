<?php

namespace Tests\Fixtures\Account;

use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Livewire\Account\ProfilePage;

/**
 * A site's subclass of Hata's Profile page, named in `hata.account.profile_page`: one more field (the workbench users
 * table's `gender` column) and a relationship field (the workbench user's `fixtureTags()`).
 */
class SiteProfilePage extends ProfilePage
{
    public function form(): array
    {
        return [
            ...parent::form(),
            Section::make('Personal')->schema([
                TextInput::make('gender')->label('Gender')->rules(['max:20']),
                CheckboxList::make('fixtureTags')->label('Tags')->relationship(),
            ]),
        ];
    }
}
