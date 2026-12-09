{{--
    The page header's button that cycles the central area left → center → full. The browser does it alone (the click
    is resources/js/content-width.js, the icon and the tooltip shown are the current state's, by resources/css/app.css);
    it works inside an <x-hata::admin.content>.

    Its accessible name is the hidden text of the current state ("Page width: Centered. Click for full width"): every
    state's text is in the button and the same CSS hides all but the current one (display: none leaves the name), so
    the name follows the state the click and the area's inline script set on <html>. Not an aria-label set from JS: a
    Livewire update would morph it back to the server's, which never knows the state stored in the browser.
--}}
<flux:tooltip position="bottom" {{ $attributes }}>
    <flux:button
        variant="ghost"
        size="sm"
        square
        data-content-width-toggle
        data-test="content-width-toggle"
    >
        @foreach (\Hata\Support\Admin\ContentWidth::STATES as $state)
            <span class="sr-only" data-content-width-state="{{ $state }}">{{ __('hata::common.content_width.label', ['state' => __('hata::common.content_width.'.$state)]) }}</span>
        @endforeach
        <flux:icon.bars-3-bottom-left variant="mini" data-content-width-state="left" />
        <flux:icon.bars-3 variant="mini" data-content-width-state="center" />
        <flux:icon.arrows-pointing-out variant="mini" data-content-width-state="full" />
    </flux:button>

    <flux:tooltip.content>
        @foreach (\Hata\Support\Admin\ContentWidth::STATES as $state)
            <span data-content-width-state="{{ $state }}">{{ __('hata::common.content_width.'.$state) }}</span>
        @endforeach
    </flux:tooltip.content>
</flux:tooltip>
