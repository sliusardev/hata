{{-- The status tabs of a list of records (ListsEntries), each with its count. Needs $counts, $tab, $publishes and $label. --}}
{{-- The border is on a wrapper: a negative margin on the nav itself would replace the section's `space-y` gap
     (Tailwind 4 sets it as the bottom margin), and one on the buttons overflows the scrolling nav by a pixel,
     which shows a vertical scrollbar. --}}
<div class="border-b border-zinc-200 dark:border-zinc-700">
<nav class="-mb-px flex gap-6 overflow-x-auto text-sm" aria-label="{{ $label }}">
    @foreach (Hata\Support\Content\EntryListQuery::TABS as $tabKey)
        @continue(! $publishes && ! in_array($tabKey, ['all', 'trash'], true))
        <button
            type="button"
            wire:key="tab-{{ $tabKey }}"
            wire:click="$set('tab', '{{ $tabKey }}')"
            @class([
                'flex shrink-0 items-center gap-1.5 border-b-2 pb-3 whitespace-nowrap transition-colors',
                'ms-auto' => $tabKey === 'trash',
                'border-zinc-800 font-medium text-zinc-900 dark:border-white dark:text-white' => $tab === $tabKey,
                'border-transparent text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white' => $tab !== $tabKey,
            ])
            @if ($tab === $tabKey) aria-current="page" @endif
            data-test="tab-{{ $tabKey }}"
        >
            @if ($tabKey === 'trash')
                <flux:icon.trash variant="micro" class="text-zinc-400" />
            @endif
            {{ __('hata::content.list.tabs.'.$tabKey) }}
            <span class="text-zinc-400 tabular-nums dark:text-zinc-500">{{ $counts[$tabKey] }}</span>
        </button>
    @endforeach
</nav>
</div>
