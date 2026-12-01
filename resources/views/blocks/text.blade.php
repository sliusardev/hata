{{--
    Hata's view of a Text block, used when the theme in use has no blocks/text view. Plain HTML; a theme styles the
    stable classes. Variables: $block (the record), $fields, $body (the cleaned HTML), $position.
--}}
<div class="hata-block hata-block-text">
    <div class="hata-block-body">{{ $body }}</div>
</div>
