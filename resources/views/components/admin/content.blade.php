{{--
    The central area of an admin page (its header, table or form, never the sidebar or the top bar) at the width and
    alignment of Hata\Support\Admin\ContentWidth: `width` (a resolved ContentWidth: a resource's, a content type's or
    a page's), or `section` with `natural` for a page that follows the panel's settings alone.

    The inline script applies the choice the header's toggle stored in this browser before the page is painted, on
    <html> so a Livewire update of the page never undoes it; resources/css/app.css draws the states.
--}}
@props([
    'width' => null,
    'section' => null,
    'natural' => 'full',
])

@php($width ??= \Hata\Support\Admin\ContentWidth::panel($section, $natural))

<div {{ $attributes->class($width->classes()) }} data-content-width="{{ $width->storageKey() }}" data-content-width-default="{{ $width->state }}">
    <script>(() => { const a = document.currentScript.parentElement; let s = null; try { s = localStorage.getItem(a.dataset.contentWidth); } catch (e) {} document.documentElement.setAttribute('data-hata-content', ['left', 'center', 'full'].includes(s) ? s : a.dataset.contentWidthDefault); })();</script>
    {{ $slot }}
</div>
