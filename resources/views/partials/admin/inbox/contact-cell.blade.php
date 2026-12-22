{{-- What a message is answered by, its address or phone, as a link (FormMessageResource::table()). Receives $record. --}}
@php
    $contact = \Hata\Inbox\Contacts::of($record);
@endphp
@if ($contact !== null)
    <a href="{{ \Hata\Inbox\Contacts::href($contact) }}" class="block max-w-56 truncate text-zinc-600 hover:underline dark:text-zinc-300">{{ $contact }}</a>
@else
    <span class="text-zinc-400 dark:text-zinc-500">—</span>
@endif
