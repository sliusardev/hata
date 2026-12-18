{{--
    One notification, drawn in the browser from `notification` (an Alpine template): a toast, or a row of the bell's
    list (`bell`, with `unread` and the row's links in the slot, under the body). The host component brings
    `notificationView` (resources/js/notifications.js) and `dismiss(notification)`. Title, body and labels are set with
    `x-text`; the only markup set is an icon's SVG, drawn by the server from a checked Flux icon name.
--}}
@props(['bell' => false, 'unread' => false])

<div
    @class(['relative flex items-start gap-3 rounded-xl border p-3.5', 'shadow-lg' => ! $bell])
    :class="cardClass(notification)"
    data-test="hata-notification"
>
    <span
        x-show="iconSvg(notification) !== ''"
        x-html="iconSvg(notification)"
        class="flex shrink-0 [&>svg]:size-5"
        :class="iconClass(notification)"
        aria-hidden="true"
    ></span>

    <div class="min-w-0 flex-1">
        <p
            x-show="notification.title !== ''"
            x-text="notification.title"
            class="text-sm font-medium break-words text-zinc-800 dark:text-white"
        ></p>
        <p
            x-show="notification.body !== ''"
            x-text="notification.body"
            class="text-sm break-words whitespace-pre-line"
            :class="notification.title !== '' ? 'mt-1 text-zinc-500 dark:text-zinc-300' : 'font-medium text-zinc-800 dark:text-white'"
        ></p>

        <div x-show="notification.actions.length > 0" class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
            <template x-for="(action, index) in notification.actions" :key="index">
                <span class="contents">
                    <template x-if="action.url">
                        <a
                            :href="action.url"
                            :target="action.shouldOpenUrlInNewTab ? '_blank' : null"
                            :rel="action.shouldOpenUrlInNewTab ? 'noopener noreferrer' : null"
                            x-on:click="runAction(notification, action, $event)"
                            class="inline-flex items-center gap-1.5 font-medium whitespace-nowrap transition-colors"
                            :class="actionClass(action)"
                            data-test="hata-notification-action"
                        >
                            <span x-show="actionIcon(action) !== ''" x-html="actionIcon(action)" class="flex [&>svg]:size-4" aria-hidden="true"></span>
                            <span x-text="action.label"></span>
                        </a>
                    </template>
                    <template x-if="! action.url">
                        <button
                            type="button"
                            x-on:click="runAction(notification, action, $event)"
                            class="inline-flex items-center gap-1.5 font-medium whitespace-nowrap transition-colors"
                            :class="actionClass(action)"
                            data-test="hata-notification-action"
                        >
                            <span x-show="actionIcon(action) !== ''" x-html="actionIcon(action)" class="flex [&>svg]:size-4" aria-hidden="true"></span>
                            <span x-text="action.label"></span>
                        </button>
                    </template>
                </span>
            </template>
        </div>

        {{ $slot }}
    </div>

    @if ($bell)
        @if ($unread)
            <span class="mt-1.5 size-2 shrink-0 rounded-full bg-[var(--color-accent)]" data-test="hata-bell-unread-dot">
                <span class="sr-only">{{ __('hata::notifications.bell.unread') }}</span>
            </span>
        @endif
    @else
        <button
            type="button"
            x-on:click="dismiss(notification)"
            class="-my-1.5 -me-1.5 inline-flex size-8 shrink-0 items-center justify-center rounded-md text-zinc-400 transition-colors hover:bg-zinc-800/5 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-white/15 dark:hover:text-white"
            aria-label="{{ __('hata::notifications.close') }}"
            data-test="hata-notification-close"
        >
            <flux:icon.x-mark variant="mini" class="size-5" />
        </button>
    @endif
</div>
