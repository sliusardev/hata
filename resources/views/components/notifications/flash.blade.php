{{--
    The toasts waiting in the session, handed to the persisted stack (<x-hata::notifications.toasts>) as one
    `hata-notify` event once Alpine has started this page; nothing when none wait. Not persisted itself, so a
    `wire:navigate` landing draws it again. A navigate request shows the list but leaves it in the session, since a
    prefetch looks the same to the server (Hata\Notifications\ToastDelivery::forPage()).
--}}
@php($detail = app(\Hata\Notifications\ToastDelivery::class)->forPage(request()))

@if ($detail !== null)
    <div
        x-data
        x-init="$nextTick(() => window.dispatchEvent(new CustomEvent('{{ \Hata\Notifications\Notification::EVENT }}', { detail: @js($detail) })))"
        data-test="hata-notifications-flash"
        hidden
    ></div>
@endif
