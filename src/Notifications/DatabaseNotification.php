<?php

namespace Hata\Notifications;

use Hata\Notifications\Concerns\ShowsInHataBell;
use Illuminate\Notifications\Notification as LaravelNotification;

/**
 * The Laravel notification `Notification::sendToDatabase()` sends: the database channel only, its row of type `hata`
 * with the notification's array (and `format: hata`) as `data`. Sent at once (`notifyNow()`), never queued.
 */
class DatabaseNotification extends LaravelNotification
{
    use ShowsInHataBell;

    /**
     * @param  array<string, mixed>  $data  `Notification::getDatabaseMessage()`
     */
    public function __construct(public readonly array $data) {}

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
        return $this->data;
    }
}
