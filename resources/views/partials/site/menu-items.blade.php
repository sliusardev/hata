{{--
    One level of a menu block's items (blocks/menu), then each item's children the same way while $levelsLeft (the
    levels still drawn, null for all) allows.
--}}
@php($levelsLeft ??= null)
<ul class="{{ $class }}">
    @foreach ($items as $item)
        <li @class(['hata-menu-item', 'is-current' => $item['current']])>
            <a href="{{ $item['url'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a>
            @if ($item['children'] !== [] && ($levelsLeft === null || $levelsLeft > 1))
                @include('hata::partials.site.menu-items', ['items' => $item['children'], 'class' => 'hata-menu-children', 'levelsLeft' => $levelsLeft === null ? null : $levelsLeft - 1])
            @endif
        </li>
    @endforeach
</ul>
