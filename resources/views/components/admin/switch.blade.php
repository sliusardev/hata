{{--
    A switch that shows a stored state and asks the server to change it (`wire:click` in its attributes); a form's own
    switch is the field `Toggle`. `type="button"`, so it never submits a form it sits in.

    `on`: the state; `label`: what it switches, for screen readers. `disabled` as on a button.
--}}
@props([
    'on',
    'label',
    'disabled' => false,
])

<button
    type="button"
    role="switch"
    aria-checked="{{ $on ? 'true' : 'false' }}"
    aria-label="{{ $label }}"
    @disabled($disabled)
    {{ $attributes->class([
        'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60',
        'cursor-pointer' => ! $disabled,
        'bg-[var(--color-accent)]' => $on,
        'bg-zinc-300 dark:bg-zinc-600' => ! $on,
    ]) }}
>
    <span @class([
        'inline-block size-5 rounded-full bg-white shadow transition-transform',
        'translate-x-[1.375rem] rtl:-translate-x-[1.375rem]' => $on,
        'translate-x-0.5 rtl:-translate-x-0.5' => ! $on,
    ])></span>
</button>
