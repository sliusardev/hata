{{--
    One component of a card's layout (`partials/admin/lists/grid`): a `Stack` or a `Split` with its components inside
    (drawn by this partial again), or a column (a `Column` of the layout, drawn by the registry's `TableColumn` of its
    name; one a module removed is skipped). In a `Split` a column takes the free width unless `grow(false)`.

    Variables: `node`, `inSplit`, and the card's `record`, `context`, `cardColumns`, `cardValues`, `titleKey`,
    `titleUrl`, `titleBelow`.
--}}
@php
    $nodeCard = ['record' => $record, 'context' => $context, 'cardColumns' => $cardColumns, 'cardValues' => $cardValues, 'titleKey' => $titleKey, 'titleUrl' => $titleUrl, 'titleBelow' => $titleBelow];
@endphp
@if ($node instanceof \Hata\Tables\Columns\Layout\Component)
    <div @class([$node->classes(), 'flex-1' => $inSplit]) data-test="layout-{{ $node instanceof \Hata\Tables\Columns\Layout\Split ? 'split' : 'stack' }}">
        @foreach ($node->components as $child)
            @include('hata::partials.admin.lists.card-layout', [...$nodeCard, 'node' => $child, 'inSplit' => $node instanceof \Hata\Tables\Columns\Layout\Split])
        @endforeach
    </div>
@else
    @php($nodeColumn = $cardColumns[$node instanceof \Hata\Tables\Columns\Column ? $node->name : $node->key] ?? null)
    @if ($nodeColumn !== null)
        @include('hata::partials.admin.lists.card-column', [...$nodeCard, 'column' => $nodeColumn, 'grow' => $inSplit ? ! ($node instanceof \Hata\Tables\Columns\Column) || $node->grows() : null])
    @endif
@endif
