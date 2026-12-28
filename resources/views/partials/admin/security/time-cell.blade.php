{{-- When it was, or a dash. Receives $record; the time is `last_at` of an event and `created_at` of a sign-up. --}}
@php
    $at = ($record->last_at ?? $record->created_at)?->copy()->tz(config('hata.panel.timezone'));
@endphp
@if ($at !== null)
    <time datetime="{{ $at->toIso8601String() }}" title="{{ $at->isoFormat('LL, LT') }}" class="whitespace-nowrap tabular-nums">{{ $at->isoFormat($at->isToday() ? 'LT' : 'll, LT') }}</time>
@else
    <span class="text-zinc-400 dark:text-zinc-500">—</span>
@endif
