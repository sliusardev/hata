{{--
    The tabs over a list's table (`HasListTabs`), each with its icon and its badge, the open one underlined; a click
    sets the component's `activeTab`. Drawn by a resource's list and a Hata page's table with two tabs or more.

    Needs `tabs` (key => `Hata\Tables\Tab`, in order; a trash tab is set apart at the end), `counts` (key => count, for
    the tabs whose badge is their count), `active` (the open tab's key) and `label` (the nav's accessible name).
--}}
{{-- The border is on a wrapper: a negative margin on the nav itself would replace the section's `space-y` gap
     (Tailwind 4 sets it as the bottom margin), and one on the buttons overflows the scrolling nav by a pixel,
     which shows a vertical scrollbar. --}}
<div class="border-b border-zinc-200 dark:border-zinc-700">
<nav class="-mb-px flex gap-6 overflow-x-auto text-sm" aria-label="{{ $label }}">
    @foreach ($tabs as $tabKey => $listTab)
        @php
            $tabKey = (string) $tabKey;
            $badge = $listTab->countsAsBadge() ? ($counts[$tabKey] ?? 0) : $listTab->getBadge();
            $icon = $listTab->getIcon();
        @endphp
        <button
            type="button"
            wire:key="tab-{{ $tabKey }}"
            wire:click="$set('activeTab', {{ \Illuminate\Support\Js::from($tabKey) }})"
            @class([
                'flex shrink-0 items-center gap-1.5 border-b-2 pb-3 whitespace-nowrap transition-colors',
                'ms-auto' => $listTab->isTrash(),
                'border-zinc-800 font-medium text-zinc-900 dark:border-white dark:text-white' => $active === $tabKey,
                'border-transparent text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white' => $active !== $tabKey,
            ])
            @if ($active === $tabKey) aria-current="page" @endif
            data-test="tab-{{ $tabKey }}"
        >
            @if ($icon !== null)
                <flux:icon :name="$icon" variant="micro" class="text-zinc-400" />
            @endif
            {{ $listTab->getLabel() }}
            @if ($badge !== null)
                @if ($listTab->getBadgeColor() === 'zinc')
                    <span class="text-zinc-400 tabular-nums dark:text-zinc-500" data-test="tab-badge-{{ $tabKey }}">{{ $badge }}</span>
                @else
                    <flux:badge size="sm" :color="$listTab->getBadgeColor()" data-test="tab-badge-{{ $tabKey }}">{{ $badge }}</flux:badge>
                @endif
            @endif
        </button>
    @endforeach
</nav>
</div>
