{{-- What a message says, its first fields on a line each, without the sender's (RecordMessagesRelationManager). Receives $record. --}}
@php
    $fields = $record->filledFields();
    unset($fields[$record->senderField() ?? '']);
@endphp
<span class="block max-w-md min-w-0 space-y-0.5 text-sm font-normal">
    @forelse (array_slice($fields, 0, 4, true) as $name => $text)
        <span class="block truncate text-zinc-600 dark:text-zinc-300"><span class="text-zinc-400 dark:text-zinc-500">{{ $name }}:</span> {{ Str::limit(Str::squish($text), 160) }}</span>
    @empty
        <span class="text-zinc-400 dark:text-zinc-500">—</span>
    @endforelse
</span>
