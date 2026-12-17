@props(['column', 'record', 'context', 'cellFirst' => false, 'cellUrl' => null, 'cellPlaceholder' => null, 'cellBelow' => null, 'cellDepth' => null])

{{--
    One cell of a list or a table. A table's cells stay on one line (Flux's `whitespace-nowrap`); a column with `wrap`
    wraps (an inline `white-space`, at least 12rem wide), and one with `lineClamp` shows at most that many lines (an
    inline `-webkit-line-clamp`, so any number works without a class in the built CSS). The tooltip is the native
    `title`, escaped, with no script per row. `cellBelow` (a view name) is drawn under the value with `record` and
    `context`, wrapping on its own line (a translatable resource's chips under the title). `cellDepth` (a tree's depth,
    in tree order) indents the cell, up to six levels, with an arrow below the top. A text column's `weight()`,
    `size()` and `color()` are the value's classes (`$column->class`). A column's `description` (a text column's
    `description()`, a public resource's address under its first column) is a small muted line under the value, or
    above it, outside the row's link and cut to the cell's width; nothing is drawn when it gives null or ''. The first
    cell of a list's row (`cellFirst`) takes the width the other columns leave and cuts its text to it, so a long
    title never pushes the row's actions out of view, but never below 8rem; the other text columns stop at 14rem
    (20rem from 2xl) and cut their text there, a long value whole in the native tooltip, so one long column neither
    crushes the first nor pushes the last past the card.
--}}
@php
    $cellValue = $column->value instanceof \Closure ? ($column->value)($record, $context) : null;
    $cellEmpty = $column->value instanceof \Closure && ($cellValue === null || $cellValue === '');
    $cellTooltip = $column->tooltip !== null && $column->value instanceof \Closure && ! $cellEmpty ? ($column->tooltip)($record, $context) : null;
    $cellTooltip = $cellTooltip === '' ? null : $cellTooltip;
    $cellDescription = $column->description !== null ? ($column->description)($record, $context) : null;
    $cellDescription = $cellDescription === '' ? null : $cellDescription;
    $cellCapped = ! ($cellFirst ?? false) && ! $column->wrap && $column->lineClamp === null && $column->value instanceof \Closure;
    $cellClass = match ($column->visibleFrom) { 'md' => 'max-md:hidden', 'lg' => 'max-lg:hidden', 'xl' => 'max-xl:hidden', '2xl' => 'max-2xl:hidden', default => '' }.($column->wrap ? ' min-w-48 break-words' : '').(($cellFirst ?? false) && ! $column->wrap ? ' w-full max-w-0 min-w-32 truncate' : '').($cellCapped ? ' max-w-56 truncate 2xl:max-w-xs' : '');
    // a value long enough to be cut is whole in the tooltip, unless the column has its own
    $cellTooltip ??= $cellCapped && is_string($cellValue) && mb_strlen($cellValue) > 28 ? $cellValue : null;
@endphp
<flux:table.cell :align="$column->align" :class="$cellClass" :style="$column->wrap ? 'white-space:normal' : null">
    @if ($cellDepth !== null)<div class="flex min-w-0 items-start gap-1.5" data-depth="{{ $cellDepth }}" data-depth-of="{{ $record->getKey() }}" @if ($cellDepth > 0) style="padding-inline-start: {{ min($cellDepth, 6) * 1.5 - 1.5 }}rem" @endif>@if ($cellDepth > 0)<flux:icon.arrow-turn-down-right variant="micro" class="mt-0.5 shrink-0 text-zinc-300 rtl:-scale-x-100 dark:text-zinc-600" />@endif<div class="min-w-0">@endif
    @if ($cellDescription !== null && $column->descriptionPosition === 'above')<span @class(['block truncate text-xs text-zinc-500 dark:text-zinc-400', 'max-w-[14rem] sm:max-w-sm xl:max-w-md' => ! ($cellFirst ?? false)]) data-test="cell-description">{{ $cellDescription }}</span>@endif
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
    @if ($cellDescription !== null && $column->descriptionPosition !== 'above')<span @class(['block truncate text-xs text-zinc-500 dark:text-zinc-400', 'max-w-[14rem] sm:max-w-sm xl:max-w-md' => ! ($cellFirst ?? false)]) data-test="cell-description">{{ $cellDescription }}</span>@endif
    @if ($cellBelow !== null)
        <div class="mt-1.5 max-w-[14rem] whitespace-normal sm:max-w-sm">@include($cellBelow, ['record' => $record, 'context' => $context])</div>
    @endif
    @if ($cellDepth !== null)</div></div>@endif
</flux:table.cell>
