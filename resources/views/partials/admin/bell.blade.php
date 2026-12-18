{{--
    The bell of a panel with `->databaseNotifications()` (Hata\Livewire\Notifications\DatabaseNotifications): drawn
    once per page, by the `app/sidebar` and `app/header` layouts only.

    @var \Hata\Panels\Panel $panel
--}}
@livewire(\Hata\Livewire\Notifications\DatabaseNotifications::class, ['pollingInterval' => $panel->getDatabaseNotificationsPollingInterval()], key('hata-bell'))
