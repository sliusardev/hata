<?php

namespace Tests\Fixtures\Pages;

use Hata\Actions\Action;
use Hata\Notifications\Notification;
use Hata\Pages\Page;
use Illuminate\Contracts\View\View;

/**
 * A page for the notifications' browser tests (tests/Browser/NotificationsTest.php): a button that sends a toast with
 * an action and redirects with navigate, as a save does, and a GET (`?greet=1`) that sends a toast as it renders.
 */
class ToastsPage extends Page
{
    public function title(): string
    {
        return 'Toasts';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function mount(): void
    {
        if (request()->boolean('greet')) {
            Notification::make()->title('Hello-From-Get')->info()->persistent()->send();
        }
    }

    public function sendAndGo(): void
    {
        Notification::make()
            ->title('Saved-And-Moved')
            ->success()
            ->persistent()
            ->actions([Action::make('open')->label('Open-Reports')->button()->url(route('admin.pages.reports'))])
            ->send();

        $this->redirect(route('admin.pages.reports'), navigate: true);
    }

    public function render(): View
    {
        return view()->file(dirname(__DIR__).'/views/pages/toasts.blade.php');
    }
}
