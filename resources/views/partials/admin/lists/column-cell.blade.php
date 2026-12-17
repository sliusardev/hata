@props(['column', 'record', 'context', 'cellFirst' => false, 'cellUrl' => null, 'cellPlaceholder' => null, 'cellBelow' => null, 'cellDepth' => null, 'cellFlow' => false, 'cellGiven' => false, 'cellGivenValue' => null])

{{--
    One cell of a list or a table. A table's cells stay on one line (Flux's `whitespace-nowrap`); a column with `wrap`
    wraps (an inline `white-space`, at least 12rem wide), and one with `lineClamp` shows at most that many lines (an
    inline `-webkit-line-clamp`, so any number works without a class in the built CSS). The tooltip is the native
    `title`, escaped, with no script per row. `cellBelow` (a view name) is drawn under the value with `record` and
    `context`, wrapping on its own line (a translatable resource's chips under the title). `cellDepth` (a tree's depth,
    in tree order) indents the cell, up to six levels, with an arrow below the top. A text column's `weight()`,
    `size()` and `color()` are the value's classes (`$column->class`). A column's `description` (a text column's
    `description()`, a public resource's address under its first column) is a small muted line under the value, or
    above it, outside the row's link and cut to the cell's width; nothing is drawn when it gives null or ''.

    Widths. A table whose first column is plain text flows (`cellFlow`, decided by `records`): each long text value (the
    first column's past 20 characters, another's past 16) is one line that may wrap anywhere, clamped to that line
    with an ellipsis, at least 8rem (the first column) or 6rem wide; a shorter one keeps its width, and so does a
    description, one clamped line too. So every column takes its whole text while the table
    fits its card, and only when it would not do the long ones give way, in proportion to their length, before the
    table scrolls. Otherwise (a first column drawn by a view: an avatar and a name) the first cell takes the width the
    others leave and cuts its text to it, never below 8rem, and the other plain-text columns stop at 14rem (20rem from
    2xl). A cut-able value (past 28 characters) is whole in the native tooltip; badges and markup are never cut.
--}}
@php
    // `cellGiven`: the list read the value already (`records`, the first column), so it is not read twice
    $cellValue = ($cellGiven ?? false) ? $cellGivenValue : ($column->value instanceof \Closure ? ($column->value)($record, $context) : null);
    // a Stringable that is not markup is text, as the list casts the first column's (`records`)
    $cellValue = $cellValue instanceof \Stringable && ! $cellValue instanceof \Illuminate\Contracts\Support\Htmlable ? (string) $cellValue : $cellValue;
    $cellEmpty = $column->value instanceof \Closure && ($cellValue === null || $cellValue === '');
    $cellTooltip = $column->tooltip !== null && $column->value instanceof \Closure && ! $cellEmpty ? ($column->tooltip)($record, $context) : null;
    $cellTooltip = $cellTooltip === '' ? null : $cellTooltip;
    $cellDescription = $column->description !== null ? ($column->description)($record, $context) : null;
    $cellDescription = $cellDescription === '' ? null : $cellDescription;
    $cellText = $column->value instanceof \Closure && is_string($cellValue) && ! $column->wrap && $column->lineClamp === null;
    $cellClamped = $cellFlow && $cellText && mb_strlen($cellValue) > (($cellFirst ?? false) ? 20 : 16);
    $cellCapped = ! $cellFlow && ! ($cellFirst ?? false) && $cellText;
    $cellClass = match ($column->visibleFrom) { 'md' => 'max-md:hidden', 'lg' => 'max-lg:hidden', 'xl' => 'max-xl:hidden', '2xl' => 'max-2xl:hidden', default => '' }.($column->wrap ? ' min-w-48 break-words' : '').(! $cellFlow && ($cellFirst ?? false) && ! $column->wrap ? ' w-full max-w-0 min-w-32 truncate' : '').($cellCapped ? ' max-w-56 truncate 2xl:max-w-xs' : '');
    // a value long enough to be cut is whole in the tooltip, unless the column has its own
    $cellTooltip ??= ($cellCapped || $cellClamped) && mb_strlen($cellValue) > 28 ? $cellValue : null;
    // a flowing description is one clamped line as a long value is: it keeps its whole width while the table fits
    $cellDescriptionClass = $cellFlow
        ? 'block overflow-hidden text-xs text-zinc-500 dark:text-zinc-400 '.(($cellFirst ?? false) ? 'min-w-32' : 'min-w-24')
        : \Illuminate\Support\Arr::toCssClasses(['block truncate text-xs text-zinc-500 dark:text-zinc-400', 'max-w-[14rem] sm:max-w-sm xl:max-w-md' => ! ($cellFirst ?? false)]);
    $cellDescriptionStyle = $cellFlow ? 'display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;line-clamp:1;white-space:normal;overflow-wrap:anywhere' : null;
@endphp
<flux:table.cell :align="$column->align" :class="$cellClass" :style="$column->wrap ? 'white-space:normal' : null">
    @if ($cellDepth !== null)<div class="flex min-w-0 items-start gap-1.5" data-depth="{{ $cellDepth }}" data-depth-of="{{ $record->getKey() }}" @if ($cellDepth > 0) style="padding-inline-start: {{ min($cellDepth, 6) * 1.5 - 1.5 }}rem" @endif>@if ($cellDepth > 0)<flux:icon.arrow-turn-down-right variant="micro" class="mt-0.5 shrink-0 text-zinc-300 rtl:-scale-x-100 dark:text-zinc-600" />@endif<div class="min-w-0">@endif
    @if ($cellDescription !== null && $column->descriptionPosition === 'above')<span class="{{ $cellDescriptionClass }}" @if ($cellDescriptionStyle !== null) style="{{ $cellDescriptionStyle }}" @endif data-test="cell-description">{{ $cellDescription }}</span>@endif
    @if ($cellUrl !== null)<a href="{{ $cellUrl }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">@endif
    @if ($cellEmpty && $cellPlaceholder !== null)
        <span class="text-zinc-400 dark:text-zinc-500">{{ $cellPlaceholder }}</span>
    @elseif ($column->value instanceof \Closure)
        @if ($cellClamped)
            <span @class(['block overflow-hidden', ($cellFirst ?? false) ? 'min-w-32' : 'min-w-24', $column->class]) style="display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;line-clamp:1;white-space:normal;overflow-wrap:anywhere" @if ($cellTooltip !== null) title="{{ $cellTooltip }}" @endif data-cell-clamp>{{ $cellValue }}</span>
        @elseif ($cellTooltip !== null || $column->lineClamp !== null || $column->class !== null)
            <span @if ($column->class !== null) class="{{ $column->class }}" @endif @if ($cellTooltip !== null) title="{{ $cellTooltip }}" @endif @if ($column->lineClamp !== null) style="display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:{{ $column->lineClamp }};line-clamp:{{ $column->lineClamp }};overflow:hidden" @endif>{{ $cellValue }}</span>
        @else
            {{ $cellValue }}
        @endif
    @else
        @include($column->value, ['record' => $record, 'context' => $context])
    @endif
    @if ($cellUrl !== null)</a>@endif
    @if ($cellDescription !== null && $column->descriptionPosition !== 'above')<span class="{{ $cellDescriptionClass }}" @if ($cellDescriptionStyle !== null) style="{{ $cellDescriptionStyle }}" @endif data-test="cell-description">{{ $cellDescription }}</span>@endif
    @if ($cellBelow !== null)
        <div class="mt-1.5 max-w-[14rem] whitespace-normal sm:max-w-sm">@include($cellBelow, ['record' => $record, 'context' => $context])</div>
    @endif
    @if ($cellDepth !== null)</div></div>@endif
</flux:table.cell>
