<?php

namespace Hata\Livewire\Account;

use Hata\Pages\AccountPage;
use Illuminate\Contracts\View\View;

/**
 * The account's Appearance page (`/settings/appearance`, `account.appearance`): light, dark or the system's, kept
 * in the browser (`$flux.appearance`), so no form, no Save and no request when it changes.
 */
final class AppearancePage extends AccountPage
{
    public function key(): string
    {
        return 'appearance';
    }

    public function title(): string
    {
        return (string) __('hata::settings.nav.appearance');
    }

    public function navigationIcon(): string
    {
        return 'swatch';
    }

    public function navigationSort(): int
    {
        return 40;
    }

    protected function naturalContentWidth(): string
    {
        return '3xl';
    }

    public function render(): View
    {
        return view('hata::admin.account.appearance');
    }
}
