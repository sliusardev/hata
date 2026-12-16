{{--
    The drag handle of a reorderable row (`sortable.js`): only a press here starts a drag, so a row full of inputs and
    editors stays usable. Receives $test (its data-test) and optionally $handleLabel (its accessible name).
--}}
<button
    type="button"
    class="flex size-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-zinc-400 hover:bg-zinc-100 hover:text-zinc-600 active:cursor-grabbing dark:hover:bg-white/10 dark:hover:text-zinc-200"
    x-on:pointerdown="dragStart($event)"
    aria-label="{{ $handleLabel ?? __('hata::content.form.menu.drag') }}"
    title="{{ $handleLabel ?? __('hata::content.form.menu.drag') }}"
    data-test="{{ $test }}"
>
    <svg class="size-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
        <circle cx="5.5" cy="3.5" r="1.25" /><circle cx="10.5" cy="3.5" r="1.25" />
        <circle cx="5.5" cy="8" r="1.25" /><circle cx="10.5" cy="8" r="1.25" />
        <circle cx="5.5" cy="12.5" r="1.25" /><circle cx="10.5" cy="12.5" r="1.25" />
    </svg>
</button>
