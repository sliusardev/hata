@props(['column', 'record', 'context', 'cellUrl' => null, 'cellPlaceholder' => null])

@php
    $cellValue = $column->value instanceof \Closure ? ($column->value)($record, $context) : null;
    $cellEmpty = $column->value instanceof \Closure && ($cellValue === null || $cellValue === '');
@endphp
<flux:table.cell :align="$column->align" :class="match ($column->hideBelow) { 'md' => 'max-md:hidden', 'lg' => 'max-lg:hidden', default => '' }">
    @if ($cellUrl !== null)<a href="{{ $cellUrl }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">@endif
    @if ($cellEmpty && $cellPlaceholder !== null)
        <span class="text-zinc-400 dark:text-zinc-500">{{ $cellPlaceholder }}</span>
    @elseif ($column->value instanceof \Closure)
        {{ $cellValue }}
    @else
        @include($column->value, ['record' => $record, 'context' => $context])
    @endif
    @if ($cellUrl !== null)</a>@endif
</flux:table.cell>
