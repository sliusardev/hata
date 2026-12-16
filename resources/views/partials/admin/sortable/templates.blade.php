{{--
    What a drag of a reorderable list shows (`sortable.js`): the dashed place the row will take, and the copy of its bar
    that follows the pointer, naming the row by its heading. Receives $leads (a second line under the name, the menu
    editor's "where it leads"), $count (a badge with how many rows go along, a tree's children) and $tag (the
    placeholder's element: `li` in a list), every one given (an include sees its parent's variables). Inside the
    list's Alpine component, beside its `x-ref="list"`.

    Also the list's keyboard instructions (the handles' `aria-describedby`, a tree's mentioning the levels) and its
    live region (`x-ref="sortLive"`), which says each step of a keyboard move; its lines are its `data-*`, filled in by
    `sortable.js`.
--}}
<span class="sr-only" x-bind:id="sortHelpId" x-text="sortOptions.levels ? @js(__('hata::common.sortable.help_tree')) : @js(__('hata::common.sortable.help'))"></span>
<span
    class="sr-only"
    role="status"
    aria-live="polite"
    aria-atomic="true"
    x-ref="sortLive"
    x-text="sortSaid"
    data-grabbed="{{ __('hata::common.sortable.grabbed') }}"
    data-position="{{ __('hata::common.sortable.position') }}"
    data-position-top="{{ __('hata::common.sortable.position_top') }}"
    data-position-under="{{ __('hata::common.sortable.position_under') }}"
    data-moved="{{ __('hata::common.sortable.moved') }}"
    data-moved-top="{{ __('hata::common.sortable.moved_top') }}"
    data-moved-under="{{ __('hata::common.sortable.moved_under') }}"
    data-cancelled="{{ __('hata::common.sortable.cancelled') }}"
></span>
<template x-ref="placeholder">
    <{{ $tag }} class="rounded-lg border-2 border-dashed border-accent/50 bg-accent/5" aria-hidden="true"></{{ $tag }}>
</template>
<template x-ref="ghost">
    <div class="pointer-events-none fixed z-50 flex rotate-1 items-center gap-2 rounded-lg border border-accent bg-white py-2 ps-2 pe-3 shadow-xl ring-4 ring-accent/15 dark:bg-zinc-800" aria-hidden="true">
        <svg class="size-4 shrink-0 text-accent" viewBox="0 0 16 16" fill="currentColor">
            <circle cx="5.5" cy="3.5" r="1.25" /><circle cx="10.5" cy="3.5" r="1.25" />
            <circle cx="5.5" cy="8" r="1.25" /><circle cx="10.5" cy="8" r="1.25" />
            <circle cx="5.5" cy="12.5" r="1.25" /><circle cx="10.5" cy="12.5" r="1.25" />
        </svg>
        <div class="min-w-0 flex-1">
            <div class="truncate text-sm font-medium text-zinc-900 dark:text-white" data-ghost-title></div>
            @if ($leads)
                <div class="truncate text-xs text-zinc-500 dark:text-zinc-400" data-ghost-leads></div>
            @endif
        </div>
        @if ($count)
            <span class="shrink-0 rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-accent-foreground" data-ghost-count></span>
        @endif
    </div>
</template>
