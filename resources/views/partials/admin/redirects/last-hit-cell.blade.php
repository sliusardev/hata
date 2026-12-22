{{-- When a redirect was last used, or a dash (RedirectResource::table()). Receives $record. --}}
@php
    $used = $record->last_hit_at?->copy()->tz(config('hata.panel.timezone'));
@endphp
@if ($used !== null)
    <time datetime="{{ $used->toIso8601String() }}" title="{{ $used->isoFormat('LL, LT') }}" class="tabular-nums">{{ $used->isoFormat($used->isToday() ? 'LT' : 'll') }}</time>
@else
    <span class="text-zinc-400 dark:text-zinc-500">—</span>
@endif
