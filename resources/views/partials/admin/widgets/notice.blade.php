{{--
    A notice (Hata\Widgets\NoticeWidget): Flux's callout in its colour, with its icon, heading, message (a string
    escaped, an Htmlable as markup) and links; nothing when `notice` is null (`data-hata-hidden`: in a widget grid its
    cell is not drawn either, resources/css/app.css). A dismissible one (`dismissKey`) is hidden before the page is
    painted when this browser closed it (localStorage), and its close button hides it and remembers.
--}}
@php($dismissKey = $notice['dismissKey'] ?? null)
<div
    @if ($notice === null)
        data-hata-hidden data-test="notice-empty"
    @else
        data-test="notice"
    @endif
    @if ($dismissKey !== null)
        data-notice-key="{{ $dismissKey }}"
        x-data="{ dismiss() { try { localStorage.setItem(this.$root.dataset.noticeKey, '1') } catch (e) {} this.$root.setAttribute('data-hata-hidden', '') } }"
    @endif
>
    @if ($notice !== null)
        @if ($notice['dismissKey'] !== null)
            <script>(() => { const n = document.currentScript.parentElement; try { if (localStorage.getItem(n.dataset.noticeKey)) n.setAttribute('data-hata-hidden', ''); } catch (e) {} })();</script>
        @endif
        <flux:callout :color="$notice['color']" :icon="$notice['icon']" icon:variant="outline">
            @if (filled($notice['heading']))
                <flux:callout.heading data-test="notice-heading">{{ $notice['heading'] }}</flux:callout.heading>
            @endif
            <flux:callout.text data-test="notice-message">{{ $notice['message'] }}</flux:callout.text>

            @if ($notice['actions'] !== [])
                <x-slot name="actions">
                    @foreach ($notice['actions'] as $action)
                        <flux:button
                            size="sm"
                            :icon="$action->getIcon()"
                            :href="$action->getUrl()"
                            :target="$action->shouldOpenUrlInNewTab() ? '_blank' : null"
                            :rel="$action->shouldOpenUrlInNewTab() ? 'noopener' : null"
                            :wire:navigate="! $action->shouldOpenUrlInNewTab() && $action->getUrl() !== null"
                            data-test="notice-action"
                        >{{ $action->getLabel() }}</flux:button>
                    @endforeach
                </x-slot>
            @endif

            @if ($notice['dismissKey'] !== null)
                <x-slot name="controls">
                    <flux:button
                        size="sm"
                        variant="ghost"
                        icon="x-mark"
                        :aria-label="__('hata::dashboard.notice_dismiss')"
                        x-on:click="dismiss()"
                        data-test="notice-dismiss"
                    />
                </x-slot>
            @endif
        </flux:callout>
    @endif
</div>
