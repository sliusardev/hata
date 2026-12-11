{{--
    The editor of one link (a menu item's, a `Link` field's): the kind, then the target its kind needs. Receives $model
    (the link's form path), $readOnly, $locale (the form's language), and $optional (a "No link" choice, for a Link
    field that is not required). A content record, and a record of a resource with public pages, is chosen in the
    page's one record picker (`choose-link-entry`, with the kind), which answers with `link-entry-chosen` for this
    $model (a group, or a resource and a record); the chosen record's title comes from the page's `linkTitles`,
    loaded once for every link of the form. Both kinds draw the same box. In a narrow place the button goes under the
    title, so the title always has room. Everything printed here is escaped.
--}}
@php
    $link = (array) data_get($this, $model);
    $kind = is_string($link['kind'] ?? null) ? $link['kind'] : '';
    $listTypes = Hata\Forms\Components\Link::listTypes($locale);
    $linkableResources = Hata\Forms\Components\Link::linkableResources();
    $chosen = Hata\Blocks\MenuLink::from($link);
    $chosen = in_array($chosen?->kind, ['entry', 'record'], true) ? $chosen : null;
    $target = $chosen !== null ? ($this->linkTitles[$chosen->targetKey()] ?? null) : null;
    $resourceKey = is_string($link['resource'] ?? null) ? $link['resource'] : '';
@endphp

<div
    class="grid gap-3 sm:grid-cols-[minmax(0,11rem)_minmax(0,1fr)] sm:items-start"
    x-on:link-entry-chosen.window="if ($event.detail.target === @js($model)) { if ($event.detail.resource) { $wire.set(@js($model.'.resource'), $event.detail.resource, false); $wire.set(@js($model.'.record'), $event.detail.record) } else { $wire.set(@js($model.'.group'), $event.detail.group) } }"
    data-test="link-{{ $model }}"
>
    <flux:select wire:model.live="{{ $model }}.kind" :aria-label="__('hata::content.form.link.kind')" :disabled="$readOnly" size="sm" data-test="link-kind">
        @if ($optional ?? false)
            <flux:select.option value="">{{ __('hata::content.form.link.kinds.none') }}</flux:select.option>
        @endif
        <flux:select.option value="entry">{{ __('hata::content.form.link.kinds.entry') }}</flux:select.option>
        <flux:select.option value="home">{{ __('hata::content.form.link.kinds.home') }}</flux:select.option>
        @if ($listTypes !== [] || $kind === 'list')
            <flux:select.option value="list">{{ __('hata::content.form.link.kinds.list') }}</flux:select.option>
        @endif
        <flux:select.option value="url">{{ __('hata::content.form.link.kinds.url') }}</flux:select.option>
        @if ($linkableResources !== [] || $kind === 'record')
            <flux:select.option value="record">{{ __('hata::content.form.link.kinds.record') }}</flux:select.option>
        @endif
    </flux:select>

    <div class="min-w-0">
        @switch ($kind)
            @case ('entry')
            @case ('record')
                <div class="flex min-h-8 flex-wrap items-center gap-x-2 gap-y-1 rounded-lg border border-zinc-200 bg-zinc-50 py-1 ps-3 pe-1 dark:border-zinc-700 dark:bg-white/5">
                    <div class="min-w-40 flex-1">
                        @if ($target !== null)
                            <span class="flex min-w-0 items-center gap-2">
                                <span @class(['truncate text-sm', 'font-medium text-zinc-900 dark:text-white' => ! $target['withheld'], 'text-zinc-500 dark:text-zinc-400' => $target['withheld']]) data-test="link-title">{{ $target['title'] }}</span>
                                <flux:badge size="sm" class="shrink-0">{{ $target['type'] }}</flux:badge>
                                @if ($target['locale'] !== $locale)
                                    <flux:badge size="sm" color="amber" class="shrink-0" :title="__('hata::content.form.link.other_language')">{{ mb_strtoupper($target['locale']) }}</flux:badge>
                                @endif
                            </span>
                        @elseif ($chosen !== null)
                            <span class="block truncate text-sm text-amber-700 dark:text-amber-400" data-test="link-missing">{{ __('hata::content.form.link.missing') }}</span>
                        @else
                            <span class="block truncate text-sm text-zinc-500 dark:text-zinc-400">{{ __('hata::content.form.link.not_chosen') }}</span>
                        @endif
                    </div>
                    @unless ($readOnly)
                        <flux:button size="xs" icon="magnifying-glass" x-on:click="Livewire.dispatch('choose-link-entry', { target: @js($model), locale: @js($locale), kind: @js($kind), resource: @js($resourceKey) })" data-test="link-choose">
                            {{ $chosen !== null ? __('hata::content.form.link.change') : __('hata::content.form.link.choose') }}
                        </flux:button>
                    @endunless
                </div>
                @if ($kind === 'record')
                    <flux:error :name="$model.'.resource'" />
                    <flux:error :name="$model.'.record'" />
                @else
                    <flux:error :name="$model.'.group'" />
                @endif
                @break

            @case ('home')
                <flux:text class="py-1.5 text-sm">{{ __('hata::content.form.link.home_note') }}</flux:text>
                @break

            @case ('list')
                <x-hata::admin.searchable-select>
                    <flux:select wire:model="{{ $model }}.type" :aria-label="__('hata::content.form.link.type')" :disabled="$readOnly" size="sm" data-test="link-type">
                        <flux:select.option value="">{{ __('hata::content.form.select_none') }}</flux:select.option>
                        @foreach ($listTypes as $key => $listType)
                            <flux:select.option :value="$key" wire:key="{{ $model }}-type-{{ $key }}">{{ $listType->pluralLabel() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </x-hata::admin.searchable-select>
                <flux:error :name="$model.'.type'" />
                @break

            @case ('url')
                <flux:input wire:model="{{ $model }}.url" :aria-label="__('hata::content.form.link.url')" :placeholder="__('hata::content.form.link.url_placeholder')" :disabled="$readOnly" size="sm" maxlength="{{ Hata\Blocks\MenuLink::MAX_URL }}" autocomplete="off" spellcheck="false" data-test="link-url" />
                <flux:error :name="$model.'.url'" />
                @break
        @endswitch
    </div>
</div>
<flux:error :name="$model.'.kind'" />
