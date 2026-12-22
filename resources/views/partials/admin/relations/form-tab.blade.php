{{-- The form's tab among the relation managers' (relations/tabs). Needs `openTab` and `formLabel`. --}}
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
