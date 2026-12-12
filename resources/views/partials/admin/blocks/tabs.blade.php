{{-- The two tabs of the Blocks page, each a page of its own: All blocks (`admin.blocks`) and Positions (`admin.blocks.positions`). Needs $current: `all` or `positions`. --}}
<x-hata::admin.tabs
    name="blocks-tab"
    class="-mx-3 px-0"
    :label="__('hata::navigation.blocks')"
    :items="[
        ['id' => 'all', 'label' => __('hata::blocks.tabs.all'), 'icon' => 'rectangle-stack', 'href' => route('admin.blocks'), 'current' => $current === 'all'],
        ['id' => 'positions', 'label' => __('hata::blocks.tabs.positions'), 'icon' => 'squares-2x2', 'href' => route('admin.blocks.positions'), 'current' => $current === 'positions'],
    ]"
/>
