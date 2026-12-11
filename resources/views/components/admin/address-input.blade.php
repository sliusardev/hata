{{--
    A record's address as an input: the part in front of the slug shown read-only (its start cut off when it is long,
    the end kept, the whole in the tooltip), then the slug's input. Shared by content's record form and a public
    resource's Address card.

    Props: $prefix (the path in front of the slug, `/ua/catalog/pumps/`), $host (the site's host, for the tooltip)
    and $live (optional: an Alpine expression that keeps the prefix up to date in the browser, as content's form
    does with `addressPrefix()`; the component's `host` is then read from the same Alpine scope). Every other
    attribute (wire:model, x-on:input, disabled, aria-label, data-test) goes to the slug's input.
--}}
@props(['prefix', 'host' => '', 'live' => null])

<flux:input.group>
    <flux:input.group.prefix class="shrink-0 max-w-[55%] sm:max-w-[65%]">
        <span class="block truncate [direction:rtl]" title="{{ $host.$prefix }}"@if ($live) x-bind:title="host + {{ $live }}"@endif><bdi dir="ltr"@if ($live) x-text="{{ $live }}"@endif>{{ $prefix }}</bdi></span>
    </flux:input.group.prefix>
    <flux:input maxlength="255" autocomplete="off" spellcheck="false" {{ $attributes }} />
</flux:input.group>
