{{-- The record a message is about, linked for who may open it (FormMessageResource::table(), message-details). Receives $record. --}}
@php
    $subject = \Hata\Support\Admin\RecordLink::to($record, auth()->user());
@endphp
@if ($subject === null)
    <span class="text-zinc-400 dark:text-zinc-500">—</span>
@elseif ($subject['title'] === null)
    <span class="text-zinc-500 dark:text-zinc-400">{{ __('hata::inbox.messages.subject_gone') }}</span>
@elseif ($subject['url'] !== null)
    <a href="{{ $subject['url'] }}" wire:navigate title="{{ $subject['title'] }}" class="block max-w-56 truncate text-zinc-600 hover:underline dark:text-zinc-300" data-test="message-subject">{{ $subject['title'] }}</a>
@else
    <span title="{{ $subject['title'] }}" class="block max-w-56 truncate text-zinc-600 dark:text-zinc-300">{{ $subject['title'] }}</span>
@endif
