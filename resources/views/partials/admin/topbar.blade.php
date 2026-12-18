{{--
    The items of a panel's top bar, at its start and end (desktop only), and the bell between them (every size: the
    sidebar layout's header is the mobile header too).

    @var array{start: list<\Hata\Support\Admin\TopbarItem>, end: list<\Hata\Support\Admin\TopbarItem>} $topbar
    @var \Hata\Panels\Panel|null $bellPanel
--}}

@foreach (['start', 'end'] as $side)
    @if ($side === 'end')
        <flux:spacer />

        @if ($bellPanel !== null)
            <div @class(['flex items-center', 'lg:me-1' => $topbar['end'] !== []])>
                @include('hata::partials.admin.bell', ['panel' => $bellPanel])
            </div>
        @endif
    @endif

    @if ($topbar[$side] !== [])
        <div class="contents max-lg:hidden">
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
        </div>
    @endif
@endforeach
