{{-- One level of a menu block's items (blocks/menu), then each item's children the same way. --}}
<ul class="{{ $class }}">
    @foreach ($items as $item)
        <li @class(['hata-menu-item', 'is-current' => $item['current']])>
            <a href="{{ $item['url'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a>
            @if ($item['children'] !== [])
                @include('hata::partials.site.menu-items', ['items' => $item['children'], 'class' => 'hata-menu-children'])
            @endif
        </li>
    @endforeach
</ul>
