{{-- Who signed up, and on a phone, where there is no room for the columns, the state and the address. Receives $record. --}}
<div class="min-w-0 whitespace-normal">
    <span class="break-all">{{ $record->user?->email ?? '—' }}</span>
    <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $record->user?->name }}</span>
    <span class="block text-xs text-zinc-500 md:hidden dark:text-zinc-400">{{ __('hata::security.sign_ups.states.'.$record->state()) }}@if ($record->ip !== null) · {{ $record->ip }}@endif</span>
</div>
