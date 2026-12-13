{{--
    The items of a panel's top bar, at its start and end.

    @var array{start: list<\Hata\Support\Admin\TopbarItem>, end: list<\Hata\Support\Admin\TopbarItem>} $topbar
--}}

@foreach (['start', 'end'] as $side)
    @if ($side === 'end')
        <flux:spacer />
    @endif

    @foreach ($topbar[$side] as $item)
        @if ($item->component !== null)
            <x-dynamic-component :component="$item->component" wire:key="topbar-{{ $item->key }}" />
        @else
            <flux:button variant="ghost" size="sm" :icon="$item->icon" :href="$item->href()"
                :target="$item->newTab ? '_blank' : null" :rel="$item->newTab ? 'noopener' : null"
                wire:key="topbar-{{ $item->key }}">
                {{ \Hata\Support\Translation\VendorTranslations::label($item->label) }}
            </flux:button>
        @endif
    @endforeach
@endforeach
