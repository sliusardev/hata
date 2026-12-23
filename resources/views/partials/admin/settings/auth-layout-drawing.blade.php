{{-- A small drawing of a sign-in layout in its card on Site settings → Appearance; `$value` is `simple`, `card` or `split`. --}}
<span class="flex h-20 w-full overflow-hidden rounded-md border border-zinc-200 bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800" aria-hidden="true">
    @if ($value === 'split')
        <span class="flex w-1/2 flex-col justify-end gap-1 bg-zinc-400 p-2 dark:bg-zinc-600">
            <span class="h-1.5 w-3/4 rounded-full bg-white/90"></span>
            <span class="h-1 w-1/2 rounded-full bg-white/60"></span>
        </span>
    @endif
    <span class="flex flex-1 items-center justify-center">
        <span @class(['flex w-14 flex-col gap-1.5', 'rounded bg-white p-2 shadow-sm dark:bg-zinc-900' => $value === 'card'])>
            <span class="h-1.5 rounded-full bg-zinc-300 dark:bg-zinc-500"></span>
            <span class="h-1.5 rounded-full bg-zinc-300 dark:bg-zinc-500"></span>
            <span class="h-2 rounded-full bg-accent"></span>
        </span>
    </span>
</span>
