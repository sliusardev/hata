{{--
    Hata's view of a Menu block, used when the theme in use has no blocks/menu view: nested lists, the item of the page
    shown marked with is-current and aria-current. Each item: label, url, current, children. Variables: $block,
    $fields, $body, $position.
--}}
@if (($fields['items'] ?? []) !== [])
    <nav class="hata-block hata-block-menu" aria-label="{{ $block->title }}">
        @include('hata::partials.site.menu-items', ['items' => $fields['items'], 'class' => 'hata-menu'])
    </nav>
@endif
