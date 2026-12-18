<?php

namespace Tests\Fixtures\Notifications;

use Hata\Notifications\Notification;
use Livewire\Component;

/**
 * A component that sends toasts, for the delivery tests (tests/Feature/Notifications/ToastDeliveryTest.php).
 */
class ToastSender extends Component
{
    public function notify(string $title = 'Saved'): void
    {
        Notification::make()->title($title)->success()->send();
    }

    public function notifyAndRedirect(bool $navigate): void
    {
        Notification::make()->title('Moved')->send();

        $this->redirect('/somewhere', navigate: $navigate);
    }

    public function notifyTwiceWithOneId(): void
    {
        Notification::make('same')->title('Again')->send();
        Notification::make('same')->title('Again')->send();
    }

    public function sendToMe(bool $isEventDispatched = true): void
    {
        Notification::make()->title('Export ready')->success()->sendToDatabase(auth()->user(), isEventDispatched: $isEventDispatched);
    }

    public function render(): string
    {
        return '<div>sender</div>';
    }
}
