{{--
    The bell (Hata\Livewire\Notifications\DatabaseNotifications, spec notifications): the button with the unread badge,
    and the flyout with the list, drawn only while it is open. Each row is drawn by the shared item partial
    (<x-hata::notifications.item bell>), keyed by its id and read state so a change draws it anew. Text reaches the
    browser as data (`@js`, set with `x-text`), never as markup.

    @var int $unreadCount
    @var string $badge
    @var list<array{key: string, notification: array<string, mixed>, unread: bool, time: ?string}> $items
    @var array<string, string> $icons  the SVGs the listed rows name, registered once by the element before the list
    @var bool $hasRows  the page holds rows, drawn or not (a row that no longer passes the checks is not drawn)
    @var bool $hasMore
--}}
<div
    class="flex items-center"
    data-test="hata-bell"
    @if ($pollingInterval !== null) wire:poll.{{ $pollingInterval }} @endif
>
    <div class="relative">
        <flux:button
            variant="ghost"
            size="sm"
            square
            icon="bell"
            x-on:click="$wire.set('open', true)"
            :aria-label="$unreadCount > 0 ? __('hata::notifications.bell.button_unread', ['count' => $badge]) : __('hata::notifications.bell.button')"
            data-test="hata-bell-button"
        />

        @if ($unreadCount > 0)
            <span
                class="pointer-events-none absolute -end-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[var(--color-accent)] px-1 text-[0.625rem] leading-none font-semibold text-[var(--color-accent-foreground)] tabular-nums ring-2 ring-white dark:ring-zinc-900"
                aria-hidden="true"
                data-test="hata-bell-badge"
            >{{ $badge }}</span>
        @endif
    </div>

    <flux:modal wire:model.self="open" variant="flyout" class="w-full md:w-[30rem]" data-test="hata-bell-flyout">
        <div class="flex min-h-full flex-col gap-5">
            <div class="space-y-3 pe-8">
                <div class="flex items-center gap-2">
                    <flux:heading size="lg">{{ __('hata::notifications.bell.heading') }}</flux:heading>
                    @if ($unreadCount > 0)
                        <flux:badge size="sm" color="zinc" inset="top bottom">{{ $badge }}</flux:badge>
                    @endif
                </div>

                @if ($open && ($hasRows || $unreadCount > 0))
                    <div class="flex items-center gap-4 text-sm">
                        @if ($unreadCount > 0)
                            <button type="button" wire:click="markAllNotificationsAsRead" class="font-medium text-[var(--color-accent-content)] underline-offset-4 hover:underline" data-test="hata-bell-mark-all">
                                {{ __('hata::notifications.bell.mark_all_read') }}
                            </button>
                        @endif
                        @if ($hasRows)
                            <button type="button" wire:click="clearNotifications" class="font-medium text-red-600 underline-offset-4 hover:underline dark:text-red-400" data-test="hata-bell-clear">
                                {{ __('hata::notifications.bell.clear') }}
                            </button>
                        @endif
                    </div>
                @endif
            </div>

            @if (! $open)
                <div class="flex flex-1 items-center justify-center py-16" data-test="hata-bell-loading">
                    <flux:icon.loading class="size-6 text-zinc-400" />
                    <span class="sr-only">{{ __('hata::notifications.bell.loading') }}</span>
                </div>
            @elseif ($items === [])
                <div class="flex flex-1 flex-col items-center justify-center gap-3 py-16 text-center" data-test="hata-bell-empty">
                    <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 dark:bg-zinc-700">
                        <flux:icon.bell-slash class="size-6 text-zinc-400" />
                    </span>
                    <flux:text>{{ __('hata::notifications.bell.empty') }}</flux:text>
                </div>
            @else
                <div wire:key="hata-bell-icons-{{ md5(implode(',', array_keys($icons))) }}" x-data="hataBellIcons(@js($icons))" hidden></div>

                <ul class="space-y-3" data-test="hata-bell-list">
                    @foreach ($items as $item)
                        <li
                            wire:key="hata-bell-{{ $item['key'] }}-{{ $item['unread'] ? 'unread' : 'read' }}"
                            x-data="hataBellItem(@js($item['notification']), @js($item['key']), @js($item['unread']))"
                            data-test="hata-bell-item"
                        >
                            <x-hata::notifications.item bell :unread="$item['unread']">
                                <div class="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    <span>{{ $item['time'] }}</span>
                                    <span class="flex items-center gap-3">
                                        <button type="button" wire:click="{{ $item['unread'] ? 'markAsRead' : 'markAsUnread' }}(@js($item['key']))" class="font-medium hover:text-zinc-800 hover:underline dark:hover:text-white" data-test="hata-bell-toggle-read">
                                            {{ $item['unread'] ? __('hata::notifications.bell.mark_read') : __('hata::notifications.bell.mark_unread') }}
                                        </button>
                                        <button type="button" wire:click="removeNotification(@js($item['key']))" class="font-medium hover:text-red-600 hover:underline dark:hover:text-red-400" data-test="hata-bell-delete">
                                            {{ __('hata::notifications.bell.delete') }}
                                        </button>
                                    </span>
                                </div>
                            </x-hata::notifications.item>
                        </li>
                    @endforeach
                </ul>

                @if ($hasMore)
                    <div class="flex justify-center">
                        <flux:button variant="ghost" size="sm" wire:click="loadMore" data-test="hata-bell-more">
                            {{ __('hata::notifications.bell.more') }}
                        </flux:button>
                    </div>
                @endif
            @endif
        </div>
    </flux:modal>
</div>
