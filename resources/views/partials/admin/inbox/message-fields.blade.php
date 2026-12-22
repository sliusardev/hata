{{--
    What the visitor filled in (a Placeholder of FormMessageResource): each field's name and its text, with its line
    breaks; a whole text that is an address, a phone or a web page is a link (Contacts::href()). All of it is a stranger's
    text: printed escaped. Receives $record.
--}}
@php
    $fields = $record->filledFields();
@endphp
@if ($fields === [])
    <flux:text>{{ __('hata::inbox.messages.nothing_filled') }}</flux:text>
@else
    <dl class="divide-y divide-zinc-100 dark:divide-zinc-800" data-test="message-fields">
        @foreach ($fields as $name => $text)
            @php
                $href = \Hata\Inbox\Contacts::href($text);
            @endphp
            <div class="grid gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-4 sm:gap-4">
                <dt class="text-sm font-medium break-words text-zinc-500 dark:text-zinc-400">{{ $name }}</dt>
                <dd class="min-w-0 text-sm break-words whitespace-pre-line text-zinc-900 sm:col-span-3 dark:text-white">@if ($href !== null)<a href="{{ $href }}" @if (str_starts_with(strtolower($href), 'http')) target="_blank" rel="noopener noreferrer nofollow" @endif class="text-accent-content hover:underline">{{ $text }}</a>@else{{ $text }}@endif</dd>
            </div>
        @endforeach
    </dl>
@endif
