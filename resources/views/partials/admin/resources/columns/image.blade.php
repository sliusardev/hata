{{--
    An image column's value (`ImageColumn`): `url` (the image's address, or null), `style` (the inline width and
    height, null for the 40px square), `shape` (its rounding), `sized`, `cover` (the image fills its box), `wide` (100% wide: the placeholder shows its
    text), `placeholder` ([icon, text] or null) and `attributes` (extraImgAttributes(), a class added to Hata's own).
--}}
@php
    $imageAttributes = new \Illuminate\View\ComponentAttributeBag($attributes);
    $imageBox = trim(($sized ? '' : 'size-10 ').$shape.' shrink-0 bg-zinc-100 '.($wide ? 'dark:bg-white/5' : 'dark:bg-zinc-700'));
@endphp
@if ($url !== null)
    <img {{ $imageAttributes->merge(['src' => $url, 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async', 'style' => $style])->class([$imageBox, 'object-cover' => $cover, 'block' => $wide]) }} />
@elseif ($placeholder !== null)
    @php([$placeholderIcon, $placeholderText] = $placeholder)
    <div {{ $imageAttributes->only(['class'])->merge(['style' => $style])->class([$imageBox, 'flex flex-col items-center justify-center gap-2 text-zinc-400 dark:text-zinc-500']) }} @if (! $wide && $placeholderText !== null) title="{{ \Hata\Support\Translation\VendorTranslations::label($placeholderText) }}" @endif data-test="image-placeholder">
        <flux:icon :name="$placeholderIcon" variant="outline" @class(['size-10' => $wide, 'size-5' => ! $wide]) />
        @if ($wide && $placeholderText !== null)
            <span class="text-xs">{{ \Hata\Support\Translation\VendorTranslations::label($placeholderText) }}</span>
        @elseif ($placeholderText !== null)
            <span class="sr-only">{{ \Hata\Support\Translation\VendorTranslations::label($placeholderText) }}</span>
        @endif
    </div>
@else
    <div style="{{ $style }}" class="{{ $imageBox }} flex items-center justify-center" aria-hidden="true">
        <flux:icon.photo variant="micro" class="text-zinc-400" />
    </div>
@endif
