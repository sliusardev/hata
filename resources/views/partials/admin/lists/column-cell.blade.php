@props(['column', 'record', 'context', 'cellUrl' => null, 'cellPlaceholder' => null, 'cellBelow' => null])

{{--
    One cell of a list or a table. A table's cells stay on one line (Flux's `whitespace-nowrap`); a column with `wrap`
    wraps (an inline `white-space`, at least 12rem wide), and one with `lineClamp` shows at most that many lines (an
    inline `-webkit-line-clamp`, so any number works without a class in the built CSS). The tooltip is the native
    `title`, escaped, with no script per row. `cellBelow` (a view name) is drawn under the value with `record` and
    `context`, wrapping on its own line (a translatable resource's chips under the title). A text column's `weight()`,
    `size()` and `color()` are the value's classes (`$column->class`).
--}}
@php
    $cellValue = $column->value instanceof \Closure ? ($column->value)($record, $context) : null;
    $cellEmpty = $column->value instanceof \Closure && ($cellValue === null || $cellValue === '');
    $cellTooltip = $column->tooltip !== null && $column->value instanceof \Closure && ! $cellEmpty ? ($column->tooltip)($record, $context) : null;
    $cellTooltip = $cellTooltip === '' ? null : $cellTooltip;
    $cellClass = match ($column->visibleFrom) { 'md' => 'max-md:hidden', 'lg' => 'max-lg:hidden', default => '' }.($column->wrap ? ' min-w-48 break-words' : '');
@endphp
<flux:table.cell :align="$column->align" :class="$cellClass" :style="$column->wrap ? 'white-space:normal' : null">
    @if ($cellUrl !== null)<a href="{{ $cellUrl }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">@endif
    @if ($cellEmpty && $cellPlaceholder !== null)
        <span class="text-zinc-400 dark:text-zinc-500">{{ $cellPlaceholder }}</span>
    @elseif ($column->value instanceof \Closure)
        @if ($cellTooltip !== null || $column->lineClamp !== null || $column->class !== null)
            <span @if ($column->class !== null) class="{{ $column->class }}" @endif @if ($cellTooltip !== null) title="{{ $cellTooltip }}" @endif @if ($column->lineClamp !== null) style="display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:{{ $column->lineClamp }};line-clamp:{{ $column->lineClamp }};overflow:hidden" @endif>{{ $cellValue }}</span>
        @else
            {{ $cellValue }}
        @endif
    @else
        @include($column->value, ['record' => $record, 'context' => $context])
    @endif
    @if ($cellUrl !== null)</a>@endif
    @if ($cellBelow !== null)
        <div class="mt-1.5 max-w-[14rem] whitespace-normal sm:max-w-sm">@include($cellBelow, ['record' => $record, 'context' => $context])</div>
    @endif
</flux:table.cell>
