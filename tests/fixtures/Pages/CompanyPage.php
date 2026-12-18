<?php

namespace Tests\Fixtures\Pages;

use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Notifications\Notification;
use Hata\Pages\Page;

/**
 * A site's page with a form for the page form's tests (listed in the suite's `hata.pages`): a field of each kind a
 * page form takes, a side column, a repeater and a placeholder. `mount()` fills it from the session when the test
 * put values there; `save()` keeps what `getState()` returned in `$stored`, and with `$failAfterState` adds an error
 * after it, as a page whose own check fails would; its toast is titled `$toastHeading` (the saved text its body) when
 * one is set, and with `$redirectAfterSave` it leaves for the dashboard on its own.
 */
class CompanyPage extends Page
{
    /**
     * @var array<string, mixed>|null
     */
    public ?array $stored = null;

    public bool $failAfterState = false;

    public ?string $toastHeading = null;

    public bool $redirectAfterSave = false;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Select::make('legal_form')->options(['llc' => 'LLC', 'sole' => 'Sole trader', 'jsc' => 'JSC']),
            TextInput::make('staff')->integer(),
            DatePicker::make('founded_on'),
            RichEditor::make('about')->toolbarButtons(['bold', 'link']),
            Section::make('Brand')->schema([
                MediaFile::make('logo_id')->accept('image'),
                Gallery::make('photos'),
            ])->aside(),
            Repeater::make('offices')->schema([TextInput::make('city')]),
            Placeholder::make('note')->content('A note'),
            Placeholder::make('where')->content(fn ($record, $context): string => 'Drawn for '.($context?->target ?? 'nothing').($record === null ? ' without a record' : '')),
        ];
    }

    public function mount(): void
    {
        $stored = session('company');

        if (is_array($stored)) {
            $this->form->fill($stored);
        }
    }

    public function save(): void
    {
        $this->stored = $this->form->getState();

        if ($this->failAfterState) {
            $this->addError('data.name', 'Taken by another company.');

            return;
        }

        Notification::make()
            ->title($this->toastHeading ?? __('hata::forms.saved'))
            ->body($this->toastHeading !== null ? __('hata::forms.saved') : null)
            ->success()
            ->send();

        if ($this->redirectAfterSave) {
            $this->redirect(url('/admin'), navigate: true);
        }
    }
}
