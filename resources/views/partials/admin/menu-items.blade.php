{{--
    The rows of one menu group: an item, or an item with its children drawn as a collapsible submenu. A submenu is open
    on the server when the parent or a child is the current page; the sidebar script opens the ones the browser kept
    open (`hata.menu.open-items`) before paint.

    @var list<array{item: \Hata\Support\Admin\AdminMenuItem, children: list<\Hata\Support\Admin\AdminMenuItem>}> $rows
--}}
@foreach ($rows as $row)
    @php
        $item = $row['item'];
        $isCurrent = $item->isCurrent();
    @endphp

    @if ($row['children'] === [])
        <flux:sidebar.item :icon="$item->icon" :icon:variant="$isCurrent ? 'solid' : 'outline'" :href="$item->url()" :current="$isCurrent" :badge="$item->badgeText()" wire:navigate wire:key="nav-{{ $item->key }}">
            {{ \Hata\Support\Translation\VendorTranslations::label($item->label) }}
        </flux:sidebar.item>
    @else
        @php
            $holdsCurrent = $isCurrent || collect($row['children'])->contains(fn ($child) => $child->isCurrent());
            $submenuId = 'menu-sub-'.$item->key;
        @endphp

        <div data-menu-parent="{{ $item->key }}" @if ($holdsCurrent) data-menu-current @endif class="grid">
            <div class="relative">
                <flux:sidebar.item :icon="$item->icon" :icon:variant="$holdsCurrent ? 'solid' : 'outline'" :href="$item->url()" :current="$isCurrent" :badge="$item->badgeText()" wire:navigate wire:key="nav-{{ $item->key }}" class="pe-9 not-in-data-flux-sidebar-collapsed-desktop:pe-9!">
                    {{ \Hata\Support\Translation\VendorTranslations::label($item->label) }}
                </flux:sidebar.item>

                <button
                    type="button"
                    data-menu-submenu-toggle
                    aria-expanded="{{ $holdsCurrent ? 'true' : 'false' }}"
                    aria-controls="{{ $submenuId }}"
                    aria-label="{{ __('hata::common.menu.toggle_submenu', ['label' => \Hata\Support\Translation\VendorTranslations::label($item->label)]) }}"
                    class="group/sub absolute end-1 top-1/2 flex size-7 -translate-y-1/2 cursor-pointer items-center justify-center rounded-md text-zinc-400 hover:bg-zinc-800/5 hover:text-zinc-700 focus-visible:outline-2 focus-visible:outline-accent dark:text-zinc-500 dark:hover:bg-white/10 dark:hover:text-zinc-200"
                >
                    <flux:icon.chevron-down class="size-3.5 transition-transform group-aria-[expanded=false]/sub:-rotate-90" />
                </button>
            </div>

            <div id="{{ $submenuId }}" data-menu-submenu @unless ($holdsCurrent) hidden @endunless class="ms-5 mt-0.5 mb-1 flex min-w-0 flex-col border-s border-zinc-200 ps-2 dark:border-white/10">
                @foreach ($row['children'] as $child)
                    @php $childCurrent = $child->isCurrent(); @endphp
                    <flux:sidebar.item :icon="$child->icon" :icon:variant="$childCurrent ? 'solid' : 'outline'" :href="$child->url()" :current="$childCurrent" :badge="$child->badgeText()" wire:navigate wire:key="nav-{{ $child->key }}">
                        {{ \Hata\Support\Translation\VendorTranslations::label($child->label) }}
                    </flux:sidebar.item>
                @endforeach
            </div>
        </div>
    @endif
@endforeach
