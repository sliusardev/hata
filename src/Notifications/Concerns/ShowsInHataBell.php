<?php

namespace Hata\Notifications\Concerns;

use Hata\Notifications\Notification;

/**
 * For a site's own Laravel notification (mail and bell from one class): its database row gets the type the bell
 * lists (`hata`), so the bell draws it. Its `toDatabase()` returns `Notification::make()->…->getDatabaseMessage()`.
 */
trait ShowsInHataBell
{
    public function databaseType(object $notifiable): string
    {
        return Notification::DATABASE_TYPE;
    }
}
