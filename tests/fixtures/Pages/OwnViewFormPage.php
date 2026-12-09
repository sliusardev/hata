<?php

namespace Tests\Fixtures\Pages;

use Hata\Forms\Components\TextInput;
use Hata\Pages\Page;
use Illuminate\Contracts\View\View;

/**
 * A page with a form and a view of its own, which draws the form with `{{ $this->form }}` under its own header.
 */
class OwnViewFormPage extends Page
{
    public function form(): array
    {
        return [
            TextInput::make('motto'),
        ];
    }

    public function save(): void
    {
        $this->form->getState();
    }

    public function render(): View
    {
        return view()->file(dirname(__DIR__).'/views/pages/own-view-form.blade.php');
    }
}
