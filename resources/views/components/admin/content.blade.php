{{--
    The central area of an admin page (its header, table or form, never the sidebar or the top bar) at the width and
    alignment of Hata\Support\Admin\ContentWidth: `width` (a resolved ContentWidth: a resource's, a content type's or
    a page's), or `section` with `natural` for a page that follows the panel's settings alone. One of them is required:
    without either the area throws, as it would have no key to remember the toggle's choice under.

    The inline script applies the choice the header's toggle stored in this browser before the page is painted, on
    <html> so a Livewire update of the page never undoes it; resources/css/app.css draws the states.

    On a screen with header and footer widgets (Hata\Widgets\HasPageWidgets) the area ends with the footer widgets,
    and starts with the header widgets when no shared page header (<x-hata::admin.page-header>) in it drew them: the
    slot is drawn before this view, so the header has had its turn.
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
    $widgetScreen = app('livewire')->current();
    $widgetScreen = $widgetScreen instanceof \Hata\Widgets\HasPageWidgets ? $widgetScreen : null;
@endphp

<div {{ $attributes->class($width->classes()) }} data-content-width="{{ $width->storageKey() }}" data-content-width-default="{{ $width->state }}">
    <script>(() => { const a = document.currentScript.parentElement; let s = null; try { s = localStorage.getItem(a.dataset.contentWidth); } catch (e) {} document.documentElement.setAttribute('data-hata-content', ['left', 'center', 'full'].includes(s) ? s : a.dataset.contentWidthDefault); })();</script>
    @if ($widgetScreen !== null && ($headerWidgets = $widgetScreen->drawHeaderWidgets()) !== null)
        <div class="hata-widget-area mb-6" data-test="header-widgets">{{ $headerWidgets }}</div>
    @endif
    {{ $slot }}
    @if ($widgetScreen !== null && ($footerWidgets = $widgetScreen->drawFooterWidgets()) !== null)
        <div class="hata-widget-area mt-6" data-test="footer-widgets">{{ $footerWidgets }}</div>
    @endif
</div>
