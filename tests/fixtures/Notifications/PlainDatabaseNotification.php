<?php

namespace Tests\Fixtures\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A database notification of the host's own, not Hata's (its `type` is its class): the bell neither lists nor counts it.
 */
class PlainDatabaseNotification extends Notification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return ['title' => 'Not Hata\'s', 'format' => 'hata'];
    }
}
