{{--
    The tabs under a record on its edit page (Hata\Livewire\Admin\Concerns\ShowsRelationManagers): a tab per relation
    manager or group, each with its icon and badge, the open one underlined; a click sets the page's `relation`. With
    one tab and no combined form, a heading (the icon, the title, the count) instead of a tab bar. A group's members
    follow as a segmented control, the open one raised. Flux's tabs are Pro: Hata's own markup, in the look of a list's
    tabs (partials/admin/lists/tabs).

    Needs `tabs` (ShowsRelationManagers::relationTabs()), `openTab` (the open tab's key, empty for the form's), `open`
    (the open manager's relationship), `combined` (the form is the first tab) and `formLabel` (its label).
--}}
@php
    $openTabEntry = $tabs[$openTab] ?? null;
    $showsBar = $combined || count($tabs) > 1;
@endphp

@if ($showsBar)
    <div class="border-b border-zinc-200 dark:border-zinc-700">
        <nav class="-mb-px flex gap-6 overflow-x-auto text-sm" aria-label="{{ __('hata::resources.relations.label') }}" data-test="relation-tabs">
            @if ($combined)
                <button
                    type="button"
                    wire:key="relation-tab-form"
                    wire:click="$set('relation', '')"
                    @class([
                        'flex shrink-0 items-center gap-1.5 border-b-2 pb-3 whitespace-nowrap transition-colors',
                        'border-zinc-800 font-medium text-zinc-900 dark:border-white dark:text-white' => $openTab === '',
                        'border-transparent text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white' => $openTab !== '',
                    ])
                    @if ($openTab === '') aria-current="page" @endif
                    data-test="relation-tab-form"
                >
                    <flux:icon.pencil-square variant="micro" class="text-zinc-400" />
                    {{ $formLabel }}
                </button>
            @endif
            @foreach ($tabs as $tabKey => $tab)
                @php($tabKey = (string) $tabKey)
                <button
                    type="button"
                    wire:key="relation-tab-{{ $tabKey }}"
                    wire:click="$set('relation', {{ \Illuminate\Support\Js::from($tabKey) }})"
                    @class([
                        'flex shrink-0 items-center gap-1.5 border-b-2 pb-3 whitespace-nowrap transition-colors',
                        'border-zinc-800 font-medium text-zinc-900 dark:border-white dark:text-white' => $openTab === $tabKey,
                        'border-transparent text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white' => $openTab !== $tabKey,
                    ])
                    @if ($openTab === $tabKey) aria-current="page" @endif
                    data-test="relation-tab-{{ $tabKey }}"
                >
                    @if ($tab['icon'] !== null)
                        <flux:icon :name="$tab['icon']" variant="micro" class="text-zinc-400" />
                    @endif
                    {{ $tab['label'] }}
                    @if ($tab['badge'] !== null)
                        <span class="text-zinc-400 tabular-nums dark:text-zinc-500" data-test="relation-badge-{{ $tabKey }}">{{ $tab['badge'] }}</span>
                    @endif
                </button>
            @endforeach
        </nav>
    </div>
@elseif ($openTabEntry !== null)
    <div class="flex items-center gap-3" data-test="relation-heading">
        @if ($openTabEntry['icon'] !== null)
            <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-accent/10 text-accent-content dark:bg-accent/15">
                <flux:icon :icon="$openTabEntry['icon']" variant="outline" class="size-5" />
            </div>
        @endif
        <flux:heading level="2" size="lg" class="truncate">{{ $openTabEntry['label'] }}</flux:heading>
        @if ($openTabEntry['badge'] !== null)
            <span class="rounded-md bg-zinc-100 px-1.5 py-0.5 text-xs font-medium text-zinc-600 tabular-nums dark:bg-zinc-800 dark:text-zinc-300" data-test="relation-badge-{{ $openTab }}">{{ $openTabEntry['badge'] }}</span>
        @endif
    </div>
@endif

@if ($openTabEntry !== null && $openTabEntry['group'] && count($openTabEntry['members']) > 1)
    <div class="inline-flex max-w-full gap-1 overflow-x-auto rounded-lg bg-zinc-100 p-1 text-sm dark:bg-zinc-800" role="group" aria-label="{{ $openTabEntry['label'] }}" data-test="relation-members">
        @foreach ($openTabEntry['members'] as $relationship => $member)
            @php($relationship = (string) $relationship)
            <button
                type="button"
                wire:key="relation-member-{{ $relationship }}"
                wire:click="$set('relation', {{ \Illuminate\Support\Js::from($relationship) }})"
                @class([
                    'flex shrink-0 items-center gap-1.5 rounded-md px-3 py-1.5 whitespace-nowrap transition-colors',
                    'bg-white font-medium text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-white' => $open === $relationship,
                    'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white' => $open !== $relationship,
                ])
                @if ($open === $relationship) aria-pressed="true" @else aria-pressed="false" @endif
                data-test="relation-member-{{ $relationship }}"
            >
                {{ $member['label'] }}
                @if ($member['badge'] !== null)
                    <span class="text-zinc-400 tabular-nums dark:text-zinc-500">{{ $member['badge'] }}</span>
                @endif
            </button>
        @endforeach
    </div>
@endif
