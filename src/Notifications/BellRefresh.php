<?php

namespace Hata\Notifications;

/**
 * Asked for by `Notification::sendToDatabase(…, isEventDispatched: true)` when the signed-in user is a recipient:
 * `ToastDelivery` adds one `hata-notifications-changed` dispatch to the Livewire response, so the bell on the page
 * counts again. Scoped to the request; taken (and cleared) by the response.
 */
class BellRefresh
{
    private bool $requested = false;

    public function request(): void
    {
        $this->requested = true;
    }

    public function take(): bool
    {
        $requested = $this->requested;
        $this->requested = false;

        return $requested;
    }
}
