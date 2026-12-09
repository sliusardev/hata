{{--
    Hata's view of a Text block, used when the theme in use has no blocks/text view. Plain HTML; a theme styles the
    stable classes (the starter's theme.css styles .hata-block-body like a record's text; rich-text-content gives it
    Hata's own rules wherever site.css is loaded). Variables: $block (the record), $fields, $body (the cleaned HTML), $position.
--}}
<div class="hata-block hata-block-text">
    <div class="hata-block-body rich-text-content">{{ $body }}</div>
</div>
