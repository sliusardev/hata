{{-- When a message came: the time today, else the date; the whole of it in the tooltip. Receives $record. --}}
@php
    $came = $record->created_at?->copy()->tz(config('hata.panel.timezone'));
@endphp
@if ($came !== null)
    <time datetime="{{ $came->toIso8601String() }}" title="{{ $came->isoFormat('LL, LT') }}" class="tabular-nums">{{ $came->isoFormat($came->isToday() ? 'LT' : 'll') }}</time>
@endif
