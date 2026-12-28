{{-- What happened, what it deleted, and on a phone, where there is no room for their columns, the address and how many times. Receives $record. --}}
@php
    $eventAddress = $record->address();
    $eventDetails = $record->details();
@endphp
<div class="whitespace-normal">
    <span>{{ $record->type->label() }}</span>
    @if ($eventDetails !== null)
        <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $eventDetails }}</span>
    @endif
    @if ($eventAddress !== null)
        <span class="block text-xs break-all text-zinc-500 md:hidden dark:text-zinc-400">{{ $eventAddress }}{{ $record->count > 1 ? ' × '.$record->count : '' }}</span>
    @endif
</div>
