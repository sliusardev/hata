<?php

namespace Tests\Fixtures\Pages;

use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Pages\Page;

/**
 * A page whose sections open in dialogs from its header: one with every field hidden, one by the width, one always in
 * "⋮", one always a button, shown in the browser once the name is filled. `save()` keeps what `getState()` returned.
 */
class ModalSectionsPage extends Page
{
    /**
     * @var array<string, mixed>
     */
    public array $saved = [];

    public function key(): string
    {
        return 'modal-sections';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Section::make('Hidden')->inModal()->schema([Toggle::make('secret')->hidden()]),
            Section::make('Bank')->icon('banknotes')->collapsible()->inModal()->aside()->schema([TextInput::make('iban')->required()]),
            Section::make('Notes')->inMenu()->schema([TextInput::make('note')]),
            Section::make('Contacts')->inMenu(false)->visibleJs('$get(\'name\') !== \'\' && $get(\'name\') !== null')->schema([TextInput::make('phone')]),
        ];
    }

    public function save(): void
    {
        $this->saved = $this->form->getState();
    }
}
