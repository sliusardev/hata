{{--
    The Placement card of a block's form (Hata\Content\Cards\BlockPlacementCard, a form card on `content.@blocks`):
    where the block's group is drawn, the same for every language. Drawn inside Hata's card frame with the card's
    `$key`, `$field`, `$errorName` and `$values`; the form's language and context are the form page's.

    The position select offers the positions of the theme in use (`BlockPositions`, its manifest only) and keeps a
    stored one the theme lacks; with no positions to offer it is replaced by an explanation, and the stored position is
    kept untouched. Pages are chosen in the page's one record picker (`choose-link-entry` with the target `placement`,
    answered by `link-entry-chosen`), and their titles are read once per render (LinkTitles, one query). The pages
    are changed in the browser (`extensions.placement.targets`), which draws the card again with their titles. The
    lists below the radio follow it in the browser (`x-show`), with no request. In a menu block's form a change of the
    position draws the form again (one request), so the menu editor shows the levels the theme draws there.
--}}
@php
    $context = $this->formCardContext;
    $locale = $this->formLocale();
    $editable = ! $this->readOnly() && Hata\Content\Cards\BlockPlacementCard::editable($context);
    $positions = app(Hata\Blocks\BlockPositions::class);
    // a menu block's editor follows the position (the levels its theme draws there), so a change is sent at once
    $menuForm = array_filter($this->form->fields(), fn ($field): bool => $field instanceof Hata\Forms\Components\MenuItems) !== [];
    $offered = $positions->labels();
    $stored = is_string($values['position'] ?? null) ? $values['position'] : '';
    $placementTargets = Hata\Content\Cards\BlockPlacementCard::targets($values['targets'] ?? []);
    $titles = Hata\Support\Content\LinkTitles::for(Hata\Content\Cards\BlockPlacementCard::groups($placementTargets), [], $locale, $context->actor);
    $routableTypes = app(Hata\Support\Content\ContentTypes::class)->routable();
    $hasHome = in_array(Hata\Models\BlockPlacement::HOME, $placementTargets, true);
    $visibility = is_string($values['visibility'] ?? null) ? $values['visibility'] : 'all';
    $targetsModel = 'extensions.'.$key.'.targets';
    $visibilities = [
        'all' => __('hata::blocks.placement.visibility_all'),
        'only' => __('hata::blocks.placement.visibility_only'),
        'except' => __('hata::blocks.placement.visibility_except'),
        'types' => __('hata::blocks.placement.visibility_types'),
    ];
@endphp

<div
    x-data="{
        targets() { return JSON.parse(JSON.stringify($wire.get(@js($targetsModel)) ?? [])) },
        put(targets) { $wire.set(@js($targetsModel), targets) },
        add(group) {
            const targets = this.targets();

            if (targets.length >= @js(Hata\Actions\Blocks\SaveBlockPlacement::MAX_TARGETS) || targets.some((target) => typeof target === 'object' && target.group === group)) { return }

            this.put([...targets, { group: group, children: false }]);
        },
        addHome() { const targets = this.targets(); if (! targets.includes('home')) { this.put([...targets, 'home']) } },
        remove(index) { this.put(this.targets().filter((target, at) => at !== index)) },
        toggle(index) { this.put(this.targets().map((target, at) => at === index && typeof target === 'object' ? { group: target.group, children: ! target.children } : target)) },
    }"
    @if ($editable) x-on:link-entry-chosen.window="if ($event.detail.target === 'placement') { add($event.detail.group) }" @endif
    data-test="placement-card"
>
    <div class="mb-5">
        <flux:heading level="2" class="flex items-center gap-2">
            <flux:icon.rectangle-group variant="micro" class="text-zinc-400" />
            {{ __('hata::blocks.placement.card') }}
        </flux:heading>
        <flux:text class="mt-1 text-xs">{{ __('hata::blocks.placement.shared_hint') }}</flux:text>
    </div>

    <div class="space-y-6">
        {{-- Position and order --}}
        <div class="space-y-4">
            @if ($offered !== [])
                <div>
                    <x-hata::admin.searchable-select>
                        <flux:select wire:model="extensions.{{ $key }}.position" x-on:change="{{ $menuForm ? '$wire.$refresh()' : '' }}" :label="__('hata::blocks.placement.position')" :disabled="! $editable" data-test="placement-position">
                            <flux:select.option value="">{{ __('hata::blocks.placement.not_placed') }}</flux:select.option>
                            @foreach ($offered as $positionKey => $label)
                                <flux:select.option :value="$positionKey" wire:key="placement-position-{{ $positionKey }}">{{ $label }}</flux:select.option>
                            @endforeach
                            @if ($stored !== '' && ! array_key_exists($stored, $offered))
                                <flux:select.option :value="$stored" wire:key="placement-position-kept">{{ $positions->missing($stored) }}</flux:select.option>
                            @endif
                        </flux:select>
                    </x-hata::admin.searchable-select>
                    <flux:text class="mt-2 text-xs">{{ __('hata::blocks.placement.position_hint') }}</flux:text>
                </div>
            @else
                <div class="space-y-2" data-test="placement-no-positions">
                    <flux:label>{{ __('hata::blocks.placement.position') }}</flux:label>
                    <div class="flex gap-2 rounded-lg bg-zinc-50 px-3 py-2.5 text-xs text-zinc-600 dark:bg-white/5 dark:text-zinc-300">
                        <flux:icon.information-circle variant="micro" class="mt-px shrink-0 text-zinc-400" />
                        <span>{{ __('hata::blocks.placement.no_positions') }}</span>
                    </div>
                    @if ($stored !== '')
                        <flux:text class="text-xs" data-test="placement-stored-position">{{ __('hata::blocks.placement.stored_position', ['position' => $stored]) }}</flux:text>
                    @endif
                    <flux:error :name="$errorName('position')" />
                </div>
            @endif

            <div>
                <flux:input type="number" wire:model="extensions.{{ $key }}.order" :label="__('hata::blocks.placement.order')" :disabled="! $editable" min="0" max="1000000" step="1" class:input="tabular-nums" class="max-w-32" data-test="placement-order" />
                <flux:text class="mt-2 text-xs">{{ __('hata::blocks.placement.order_hint') }}</flux:text>
            </div>
        </div>

        {{-- Where it shows --}}
        <div class="space-y-4 border-t border-zinc-200 pt-5 dark:border-zinc-700">
            <flux:radio.group wire:model="extensions.{{ $key }}.visibility" :label="__('hata::blocks.placement.visibility')" :disabled="! $editable" data-test="placement-visibility">
                @foreach ($visibilities as $visibility => $visibilityLabel)
                    <flux:radio :value="$visibility" :label="$visibilityLabel" data-test="placement-visibility-{{ $visibility }}" />
                @endforeach
            </flux:radio.group>

            {{-- The pages of "only" and "all except" --}}
            <div x-show="['only', 'except'].includes($wire.extensions.{{ $key }}.visibility)" @unless (in_array($visibility, ['only', 'except'], true)) x-cloak @endunless class="space-y-2" data-test="placement-targets">
                <flux:label>{{ __('hata::blocks.placement.pages') }}</flux:label>

                @if ($placementTargets === [])
                    <flux:text class="rounded-lg border border-dashed border-zinc-200 px-3 py-3 text-center text-xs dark:border-zinc-700">{{ __('hata::blocks.placement.pages_empty') }}</flux:text>
                @else
                    <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                        @foreach ($placementTargets as $index => $target)
                            @php
                                $isHome = $target === Hata\Models\BlockPlacement::HOME;
                                $title = $isHome ? null : ($titles[$target['group']] ?? null);
                            @endphp
                            <li class="space-y-1.5 px-3 py-2" wire:key="placement-target-{{ $isHome ? 'home' : $target['group'] }}" data-test="placement-target-{{ $index }}">
                                <div class="flex min-w-0 items-center gap-2">
                                    <div class="min-w-0 flex-1">
                                        @if ($isHome)
                                            <span class="flex min-w-0 items-center gap-1.5 text-sm font-medium text-zinc-900 dark:text-white">
                                                <flux:icon.home variant="micro" class="shrink-0 text-zinc-400" />
                                                <span class="truncate">{{ __('hata::blocks.placement.home') }}</span>
                                            </span>
                                        @elseif ($title !== null)
                                            <span @class(['block truncate text-sm', 'font-medium text-zinc-900 dark:text-white' => ! $title['withheld'], 'text-zinc-500 dark:text-zinc-400' => $title['withheld']]) title="{{ $title['title'] }}">{{ $title['title'] }}</span>
                                            <span class="flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                                                {{ $title['type'] }}
                                                @if ($title['locale'] !== $locale)
                                                    <flux:badge size="sm" color="amber" :title="__('hata::content.form.link.other_language')">{{ mb_strtoupper($title['locale']) }}</flux:badge>
                                                @endif
                                            </span>
                                        @else
                                            <span class="block text-sm text-amber-700 dark:text-amber-400" data-test="placement-target-missing-{{ $index }}">{{ __('hata::blocks.placement.target_gone') }}</span>
                                        @endif
                                    </div>
                                    @if ($editable)
                                        <flux:button size="xs" variant="subtle" icon="x-mark" x-on:click="remove({{ $index }})" :aria-label="__('hata::blocks.placement.remove', ['title' => $isHome ? __('hata::blocks.placement.home') : ($title['title'] ?? '')])" data-test="placement-remove-{{ $index }}" />
                                    @endif
                                </div>
                                @if (! $isHome && ($title['hierarchical'] ?? false))
                                    <label class="flex cursor-pointer items-center gap-2 text-xs text-zinc-600 dark:text-zinc-300">
                                        <input type="checkbox" class="hata-checkbox" @checked($target['children']) @disabled(! $editable) x-on:click="toggle({{ $index }})" data-test="placement-children-{{ $index }}" />
                                        {{ __('hata::blocks.placement.children') }}
                                    </label>
                                @endif
                                <flux:error :name="$errorName('targets.'.$index)" />
                                <flux:error :name="$errorName('targets.'.$index.'.group')" />
                            </li>
                        @endforeach
                    </ul>
                @endif

                <flux:error :name="$errorName('targets')" />

                @if ($editable)
                    <div class="flex flex-wrap gap-2 pt-1">
                        <flux:button size="sm" icon="magnifying-glass" x-on:click="Livewire.dispatch('choose-link-entry', { target: 'placement', locale: @js($locale) })" data-test="placement-add-page">{{ __('hata::blocks.placement.add_page') }}</flux:button>
                        @unless ($hasHome)
                            <flux:button size="sm" variant="subtle" icon="home" x-on:click="addHome()" data-test="placement-add-home">{{ __('hata::blocks.placement.add_home') }}</flux:button>
                        @endunless
                    </div>
                @endif
            </div>

            {{-- The content types of "these content types" --}}
            <div x-show="$wire.extensions.{{ $key }}.visibility === 'types'" @unless ($visibility === 'types') x-cloak @endunless data-test="placement-types">
                <flux:checkbox.group wire:model="extensions.{{ $key }}.types" :label="__('hata::blocks.placement.types')" :description="__('hata::blocks.placement.types_hint')" :disabled="! $editable">
                    @foreach ($routableTypes as $routableType)
                        <flux:checkbox :value="$routableType->key()" :label="$routableType->pluralModelLabel()" wire:key="placement-type-{{ $routableType->key() }}" data-test="placement-type-{{ $routableType->key() }}" />
                    @endforeach
                </flux:checkbox.group>
            </div>
        </div>

        {{-- Fallback --}}
        <div class="border-t border-zinc-200 pt-5 dark:border-zinc-700">
            <flux:field variant="inline" class="items-start!">
                <flux:switch wire:model="extensions.{{ $key }}.fallback" :disabled="! $editable" data-test="placement-fallback" />
                <flux:label>{{ __('hata::blocks.placement.fallback') }}</flux:label>
                <flux:description>{{ __('hata::blocks.placement.fallback_hint') }}</flux:description>
                <flux:error :name="$errorName('fallback')" />
            </flux:field>
        </div>
    </div>
</div>
