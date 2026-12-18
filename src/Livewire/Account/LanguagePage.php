<?php

namespace Hata\Livewire\Account;

use Hata\Forms\Components\Select;
use Hata\Notifications\Notification;
use Hata\Pages\AccountPage;
use Illuminate\Support\Facades\Auth;

/**
 * The account's Language page (`/settings/language`, `account.language`): the signed-in user's interface language
 * (`users.locale`), one of `hata.panel.interface_locales` (the dropdown search above seven, decision 98). Save
 * stores it and reloads the page in full with a toast in the new language, so the interface and `<html lang>`
 * switch (decision 9).
 */
final class LanguagePage extends AccountPage
{
    public function key(): string
    {
        return 'language';
    }

    public function title(): string
    {
        return (string) __('hata::settings.nav.language');
    }

    public function navigationIcon(): string
    {
        return 'language';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    public function form(): array
    {
        /** @var array<string, string> $locales */
        $locales = config('hata.panel.interface_locales');

        return [
            Select::make('locale')
                ->label('hata::settings.language.label')
                ->helperText('hata::settings.language.description')
                ->options($locales)
                ->required(),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(['locale' => Auth::user()->locale ?? app()->getLocale()]);
    }

    public function save(): void
    {
        $locale = (string) $this->form->getState()['locale'];

        Auth::user()->update(['locale' => $locale]);

        app()->setLocale($locale);

        $this->finished = true;

        Notification::make()->title(__('hata::settings.language.saved'))->success()->send();

        // A full reload, so the interface and <html lang> are drawn in the new language.
        $this->redirect($this->formUrl());
    }
}
