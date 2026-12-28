{{--
    The letter and the short text of a message as typed. The letter is a site's Blade, drawn in a frame that runs
    nothing. Receives $letters: per language, `language`, `subject`, `html`, `short` (HTML; null for a customer's message), `link`, `fellBack`.
--}}
<div class="space-y-4" x-data="{ language: 0, phone: false }" data-test="outbox-preview">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex gap-1">
            @if (count($letters) > 1)
                @foreach ($letters as $index => $letter)
                    <flux:button size="sm" type="button" x-on:click="language = {{ $index }}" x-bind:aria-pressed="language === {{ $index }}" x-bind:data-current="language === {{ $index }}" class="data-current:!bg-zinc-200 dark:data-current:!bg-zinc-600">{{ $letter['language'] }}</flux:button>
                @endforeach
            @endif
        </div>
        <div class="flex gap-1">
            <flux:button size="sm" type="button" icon="computer-desktop" x-on:click="phone = false" x-bind:aria-pressed="! phone" :aria-label="__('hata::outbox.preview.computer')" />
            <flux:button size="sm" type="button" icon="device-phone-mobile" x-on:click="phone = true" x-bind:aria-pressed="phone" :aria-label="__('hata::outbox.preview.phone')" />
        </div>
    </div>
    @foreach ($letters as $index => $letter)
        <div class="space-y-3" x-show="language === {{ $index }}" @if ($index > 0) x-cloak @endif>
            @if ($letter['fellBack'])
                <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('hata::outbox.preview.fell_back')" />
            @endif
            <flux:heading>{{ $letter['subject'] }}</flux:heading>
            <iframe sandbox="" srcdoc="{{ $letter['html'] }}" title="{{ $letter['subject'] }}" class="mx-auto h-[32rem] w-full rounded-lg border border-zinc-200 bg-white dark:border-zinc-700" x-bind:style="phone && 'max-width: 375px'"></iframe>
            @if ($letter['short'] !== null)
                <flux:heading size="sm">{{ __('hata::outbox.preview.short') }}</flux:heading>
                {{-- escaped by ChannelMessage::html(), but for its own <b> and <code> --}}
                <div class="max-w-sm space-y-2" data-test="outbox-preview-short">
                    <div class="rounded-lg bg-zinc-100 p-4 text-sm whitespace-pre-line break-words dark:bg-zinc-800">{!! $letter['short'] !!}</div>
                    @if ($letter['link'] !== null)
                        <div class="rounded-lg bg-zinc-100 p-2 text-center text-sm font-medium dark:bg-zinc-800">{{ $letter['link'] }}</div>
                    @endif
                </div>
            @endif
        </div>
    @endforeach
</div>
