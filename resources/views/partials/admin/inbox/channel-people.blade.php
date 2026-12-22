{{--
    How people get on the list of a channel that writes to who wrote first (a Placeholder in "Who gets messages" of
    FormChannelResource). Receives $record, the channel.
--}}
@php($url = $record->peopleUrl())
<div class="space-y-3" data-test="channel-people">
    @if ($url === null)
        <flux:callout variant="warning" icon="exclamation-triangle" :text="__('hata::inbox.channels.people.no_bot')" data-test="channel-people-no-bot" />
    @else
        <flux:text>{{ __('hata::inbox.channels.people.how') }}</flux:text>
        <div class="flex flex-wrap gap-2 sm:flex-nowrap">
            <flux:input readonly :value="$url" :aria-label="__('hata::inbox.channels.people.link')" class="min-w-0 flex-1" x-on:focus="$event.target.select()" />
            <x-hata::admin.copy-button :text="$url" :label="__('hata::common.copy.action')" size="base" />
        </div>
    @endif
</div>
