{{-- The two tabs of the Blocks page, each a page of its own: All blocks (`admin.blocks`) and Positions (`admin.blocks.positions`). Needs $current: `all` or `positions`. --}}
<flux:navbar scrollable class="-mx-3 border-b border-zinc-200 px-0 dark:border-zinc-700" aria-label="{{ __('hata::navigation.blocks') }}" data-test="blocks-tabs">
    <flux:navbar.item icon="rectangle-stack" :href="route('admin.blocks')" :current="$current === 'all'" wire:navigate wire:key="blocks-tab-all" data-test="blocks-tab-all">
        {{ __('hata::blocks.tabs.all') }}
    </flux:navbar.item>
    <flux:navbar.item icon="squares-2x2" :href="route('admin.blocks.positions')" :current="$current === 'positions'" wire:navigate wire:key="blocks-tab-positions" data-test="blocks-tab-positions">
        {{ __('hata::blocks.tabs.positions') }}
    </flux:navbar.item>
</flux:navbar>
