{{--
    The one tab bar of the admin, in Flux's look (Flux free has no tabs): a scrolling row with an underline on the
    current item (flux:navbar), or with `vertical` a side list from `md` up (flux:navlist) and the same scrolling row
    below `md`. The bar only: the caller draws what the tabs show (a form's panels, a page of a cluster).

    `items`: a list of ['id', 'label', 'icon'?, 'badge'?, 'badgeColor'?, 'href'?, 'current'?, 'errors'?]. An item with
    `href` is a link (`wire:navigate`), current when `current` says so (else Flux compares the address); one without is
    a button that sets the Alpine state named by `model` (`open` by default) of the caller's x-data to its id, current
    while that state holds it (`current` marks it on the server's first render). `errors` (a count) draws a red mark
    and `data-tab-errors`. `label` is the bar's aria-label; `name` prefixes the test ids: the bar `<name>s` (its row
    under a side list `<name>s-row`), each item `<name>-<id>` (the side list's only, when vertical). `sideWidth` is the
    side list's width class from `md` up (`md:w-52` by default; `md:w-full` fills the caller's column).
--}}
@props([
    'items' => [],
    'vertical' => false,
    'label' => null,
    'name' => null,
    'model' => 'open',
    'sideWidth' => 'md:w-52',
])

@php
    $itemAttributes = function (array $item, bool $tested) use ($name, $model): Illuminate\View\ComponentAttributeBag {
        $id = (string) $item['id'];
        $attributes = ['wire:key' => ($name ?? 'tab').'-'.$id.($tested ? '' : '-row')];

        if (isset($item['href'])) {
            $attributes['href'] = $item['href'];
            $attributes['wire:navigate'] = true;
        } else {
            $state = $model.' === '.Illuminate\Support\Js::from($id);
            $attributes['x-on:click'] = $model.' = '.Illuminate\Support\Js::from($id);
            $attributes['x-bind:data-current'] = $state;
            $attributes['x-bind:aria-current'] = $state.' ? \'true\' : null';
        }

        if (array_key_exists('current', $item)) {
            $attributes['current'] = (bool) $item['current'];
        }

        if ($tested && $name !== null) {
            $attributes['data-test'] = $name.'-'.$id;
        }

        if (isset($item['errors'])) {
            $attributes['data-tab-errors'] = (string) (int) $item['errors'];
        }

        return new Illuminate\View\ComponentAttributeBag($attributes);
    };
    $rowClass = 'border-b border-zinc-200 dark:border-zinc-700';
@endphp

@if ($vertical)
    <div {{ $attributes->class(['min-w-0 md:shrink-0', $sideWidth]) }} data-tabs-vertical>
        <flux:navbar scrollable :class="$rowClass.' md:hidden'" :aria-label="$label" :data-test="$name !== null ? $name.'s-row' : null">
            @foreach ($items as $item)
                <flux:navbar.item :attributes="$itemAttributes($item, false)" :icon="$item['icon'] ?? null" :badge="$item['badge'] ?? null" :badge-color="$item['badgeColor'] ?? null">
                    @include('hata::partials.admin.tabs-label', ['item' => $item])
                </flux:navbar.item>
            @endforeach
        </flux:navbar>
        <flux:navlist class="max-md:hidden md:sticky md:top-4" :aria-label="$label" :data-test="$name !== null ? $name.'s' : null">
            @foreach ($items as $item)
                <flux:navlist.item :attributes="$itemAttributes($item, true)" :icon="$item['icon'] ?? null" :badge="$item['badge'] ?? null" :badge-color="$item['badgeColor'] ?? null">
                    @include('hata::partials.admin.tabs-label', ['item' => $item])
                </flux:navlist.item>
            @endforeach
        </flux:navlist>
    </div>
@else
    <flux:navbar scrollable :attributes="$attributes->class($rowClass)" :aria-label="$label" :data-test="$name !== null ? $name.'s' : null">
        @foreach ($items as $item)
            <flux:navbar.item :attributes="$itemAttributes($item, true)" :icon="$item['icon'] ?? null" :badge="$item['badge'] ?? null" :badge-color="$item['badgeColor'] ?? null">
                @include('hata::partials.admin.tabs-label', ['item' => $item])
            </flux:navbar.item>
        @endforeach
    </flux:navbar>
@endif
