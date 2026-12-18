{{--
    Hata's toast stack (spec notifications): an Alpine component (`hataToasts`, resources/js/notifications.js) at the
    bottom end of the screen, kept through `wire:navigate` (`@persist`). It shows what a `hata-notify` event on window
    carries: the end of a Livewire request, the flash element of a full page (<x-hata::notifications.flash>), or
    `window.Hata.notify()`. A manual popover, so it sits in the top layer over modals. It starts with the icons of
    the four statuses, drawn here by Flux (the browser cannot draw a Flux icon by its name).
--}}
@persist('hata-notifications')
    <div
        x-data="hataToasts({ icons: @js(app(\Hata\Notifications\ToastDelivery::class)->statusIcons()) })"
        x-on:hata-notify.window="receive($event.detail)"
        popover="manual"
        role="region"
        aria-live="polite"
        aria-label="{{ __('hata::notifications.region') }}"
        class="pointer-events-none fixed inset-auto end-0 bottom-0 m-0 flex max-h-dvh w-full flex-col items-end gap-2 overflow-visible border-0 bg-transparent p-3 text-start sm:w-auto sm:p-6"
        data-test="hata-toasts"
    >
        <template x-for="notification in toasts" :key="notification.id">
            <div
                x-show="notification.visible"
                x-transition:enter="transition duration-150 ease-out motion-reduce:transition-none"
                x-transition:enter-start="translate-y-2 opacity-0"
                x-transition:enter-end="translate-y-0 opacity-100"
                x-transition:leave="transition duration-100 ease-in motion-reduce:transition-none"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                x-on:mouseenter="hold(notification, 'hovered', true)"
                x-on:mouseleave="hold(notification, 'hovered', false)"
                x-on:focusin="hold(notification, 'focused', true)"
                x-on:focusout="$el.contains($event.relatedTarget) || hold(notification, 'focused', false)"
                :role="notification.status === 'danger' ? 'alert' : 'status'"
                class="pointer-events-auto w-full sm:w-96"
            >
                <x-hata::notifications.item />
            </div>
        </template>
    </div>
@endpersist
