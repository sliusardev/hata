{{--
    One column's value in a card (`partials/admin/lists/grid`), read as a table's cell reads it (`column-cell`) but
    without `flux:table.cell` and without a label: the value the card computed (`cardValues`), its tooltip, its
    `lineClamp`, its classes (a text column's `weight()`, `size()`, `color()`), or the column's view. Text wraps. The
    title column (`titleKey`) is drawn as a title, linked by `titleUrl`, with `titleBelow` under it. An empty value
    draws nothing.

    Variables: `column` (a TableColumn), `record`, `context`, `cardValues`, `titleKey`, `titleUrl`, `titleBelow`;
    optional `grow` (in a Split: true takes the free width, false only its own) and `bare` (a cover image: no box).
--}}
@php
    $cardValue = $cardValues[$column->key] ?? null;
    $cardIsView = ! $column->value instanceof \Closure;
    $cardEmpty = ! $cardIsView && ($cardValue === null || $cardValue === '');
    $cardTooltip = $column->tooltip !== null && ! $cardIsView && ! $cardEmpty ? ($column->tooltip)($record, $context) : null;
    $cardTooltip = $cardTooltip === '' ? null : $cardTooltip;
    $isTitle = $titleKey === $column->key;
    $grow ??= null;
@endphp
@if ($bare ?? false)
    {{ $cardValue }}
@elseif (! $cardEmpty)
    <div @class([
        'min-w-0 break-words',
        'flex-1' => $grow === true,
        'shrink-0' => $grow === false,
        'max-md:hidden' => $column->visibleFrom === 'md',
        'max-lg:hidden' => $column->visibleFrom === 'lg',
        'max-xl:hidden' => $column->visibleFrom === 'xl',
        'max-2xl:hidden' => $column->visibleFrom === '2xl',
        'text-base font-medium text-zinc-900 dark:text-white' => $isTitle,
    ]) data-column="{{ $column->key }}">
        @if ($isTitle && $titleUrl !== null)<a href="{{ $titleUrl }}" wire:navigate class="hover:underline">@endif
        @if ($cardIsView)
            @include($column->value, ['record' => $record, 'context' => $context])
        @elseif ($cardTooltip !== null || $column->lineClamp !== null || $column->class !== null)
            <span @if ($column->class !== null) class="{{ $column->class }}" @endif @if ($cardTooltip !== null) title="{{ $cardTooltip }}" @endif @if ($column->lineClamp !== null) style="display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:{{ $column->lineClamp }};line-clamp:{{ $column->lineClamp }};overflow:hidden" @endif>{{ $cardValue }}</span>
        @else
            {{ $cardValue }}
        @endif
        @if ($isTitle && $titleUrl !== null)</a>@endif
        @if ($isTitle && $titleBelow !== null)
            <div class="mt-1.5 text-sm font-normal">@include($titleBelow, ['record' => $record, 'context' => $context])</div>
        @endif
    </div>
@endif
