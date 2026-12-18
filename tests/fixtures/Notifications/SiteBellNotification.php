<?php

namespace Tests\Fixtures\Notifications;

use Hata\Notifications\Concerns\ShowsInHataBell;
use Hata\Notifications\Notification as HataNotification;
use Illuminate\Notifications\Notification;

/**
 * A site's own Laravel notification that also draws in Hata's bell (`ShowsInHataBell`, `getDatabaseMessage()`).
 */
class SiteBellNotification extends Notification
{
    use ShowsInHataBell;

    public function __construct(private readonly string $title = 'Order shipped') {}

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
        return HataNotification::make()->title($this->title)->info()->getDatabaseMessage();
    }
}
