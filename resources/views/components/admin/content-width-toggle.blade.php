{{--
    The page header's button that cycles the central area left → center → full. The browser does it alone (the click
    is resources/js/content-width.js, the icon and the tooltip shown are the current state's, by resources/css/app.css);
    it works inside an <x-hata::admin.content>.
--}}
<flux:tooltip position="bottom" {{ $attributes }}>
    <flux:button
        variant="ghost"
        size="sm"
        square
        :aria-label="__('hata::common.content_width.toggle')"
        data-content-width-toggle
        data-test="content-width-toggle"
    >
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
