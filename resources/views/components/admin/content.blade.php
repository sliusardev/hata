{{--
    The central area of an admin page (its header, table or form, never the sidebar or the top bar) at the width and
    alignment of Hata\Support\Admin\ContentWidth: `width` (a resolved ContentWidth: a resource's, a content type's or
    a page's), or `section` with `natural` for a page that follows the panel's settings alone. One of them is required:
    without either the area throws, as it would have no key to remember the toggle's choice under.

    The inline script applies the choice the header's toggle stored in this browser before the page is painted, on
    <html> so a Livewire update of the page never undoes it; resources/css/app.css draws the states.
--}}
@props([
    'width' => null,
    'section' => null,
    'natural' => 'full',
])

@php
    if ($width === null && ($section === null || $section === '')) {
        throw new \InvalidArgumentException('<x-hata::admin.content> needs a `width` (a resolved Hata\\Support\\Admin\\ContentWidth) or a `section` (the key the browser remembers the page width under, e.g. section="reports").');
    }

    $width ??= \Hata\Support\Admin\ContentWidth::panel($section, $natural);
@endphp

<div {{ $attributes->class($width->classes()) }} data-content-width="{{ $width->storageKey() }}" data-content-width-default="{{ $width->state }}">
    <script>(() => { const a = document.currentScript.parentElement; let s = null; try { s = localStorage.getItem(a.dataset.contentWidth); } catch (e) {} document.documentElement.setAttribute('data-hata-content', ['left', 'center', 'full'].includes(s) ? s : a.dataset.contentWidthDefault); })();</script>
    {{ $slot }}
</div>
