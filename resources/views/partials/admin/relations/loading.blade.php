{{--
    A relation manager's shape while it loads (its lazy placeholder, RelationManager::placeholder()): the table's card
    with three pale rows. Receives `relationship`.
--}}
<div class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40" aria-busy="true" data-test="relation-manager-loading-{{ $relationship }}">
    <div class="border-b border-zinc-200 bg-zinc-50/60 px-4 py-3 dark:border-zinc-700 dark:bg-zinc-800/40">
        <div class="h-3 w-1/4 animate-pulse rounded bg-zinc-200 dark:bg-zinc-700/70"></div>
    </div>
    <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
        @foreach (['w-2/3', 'w-1/2', 'w-3/5'] as $width)
            <div class="flex items-center gap-4 px-4 py-3.5">
                <div class="h-4 {{ $width }} animate-pulse rounded bg-zinc-100 dark:bg-zinc-700/60"></div>
                <div class="ms-auto h-4 w-16 animate-pulse rounded bg-zinc-100 dark:bg-zinc-700/60"></div>
            </div>
        @endforeach
    </div>
</div>
