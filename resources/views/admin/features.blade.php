{{--
    The Features page (Hata\Livewire\Admin\FeaturesPage): a card per category with its features, each with a switch that
    applies at once, and the confirmation before switching one off. The tabs and the search filter in the browser.
--}}
<x-hata::admin.content :width="$this->contentWidth($this->naturalContentWidth())" class="space-y-6" data-test="page-{{ $this->key() }}">
    <x-hata::admin.page-header :heading="$this->title()" :description="__('hata::features.description')" />

    @if ($categories === [])
        <flux:text data-test="features-none">{{ __('hata::features.none') }}</flux:text>
    @else
        <div
            @class(['space-y-6' => ! $vertical, 'flex gap-6 max-md:flex-col md:items-start' => $vertical])
            x-data="{
                open: $wire.entangle('category'),
                search: '',
                shows(row) {
                    return row.dataset.search.includes(this.search.trim().toLowerCase());
                },
                showsGroup(group) {
                    return (this.open === '' || this.open === group.dataset.category) && Array.from(group.querySelectorAll('[data-search]')).some((row) => this.shows(row));
                },
                get nothing() {
                    return ! Array.from(this.$refs.groups.children).some((group) => this.showsGroup(group));
                },
            }"
        >
            @if (count($categories) > 1)
                <x-hata::admin.tabs
                    name="feature-category"
                    :vertical="$vertical"
                    :label="__('hata::features.categories_label')"
                    :items="[
                        ['id' => '', 'label' => __('hata::features.all'), 'current' => $open === ''],
                        ...array_map(fn (string $key, array $category): array => ['id' => $key, 'label' => __($category['label']), 'current' => $open === $key], array_keys($categories), $categories),
                    ]"
                />
            @endif

            <div class="min-w-0 flex-1 space-y-6">
                @if ($searchable)
                    <flux:input x-model="search" icon="magnifying-glass" :placeholder="__('hata::features.search')" :aria-label="__('hata::features.search')" data-test="feature-search" />
                @endif

                <div class="space-y-6" x-ref="groups">
                    @foreach ($categories as $categoryKey => $category)
                        <div
                            class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900"
                            wire:key="feature-group-{{ $categoryKey }}"
                            data-category="{{ $categoryKey }}"
                            data-test="feature-group-{{ $categoryKey }}"
                            x-show="showsGroup($el)"
                            @if ($open !== '' && $open !== $categoryKey) style="display: none" @endif
                        >
                            <div class="border-b border-zinc-200 p-5 dark:border-white/10">
                                <flux:heading level="2">{{ __($category['label']) }}</flux:heading>
                            </div>

                            <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                                @foreach ($category['features'] as $feature)
                                    @php
                                        $active = \Hata\Hata::features()->active($feature->key);
                                        $label = __($feature->label);
                                        $description = $feature->description === null ? '' : __($feature->description);
                                    @endphp
                                    <li class="flex items-center gap-4 px-5 py-3.5" wire:key="feature-{{ $feature->key }}" data-test="feature-{{ $feature->key }}" data-active="{{ $active ? 'true' : 'false' }}" data-search="{{ mb_strtolower($label.' '.$description) }}" x-show="shows($el)">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span @class(['font-medium', 'text-zinc-800 dark:text-white' => $active, 'text-zinc-500 dark:text-zinc-400' => ! $active])>{{ $label }}</span>
                                                @if (! $active)
                                                    <flux:badge size="sm" color="zinc">{{ __('hata::features.off_badge') }}</flux:badge>
                                                @endif
                                            </div>
                                            @if ($description !== '')
                                                <flux:text size="sm">{{ $description }}</flux:text>
                                            @endif
                                        </div>

                                        @if ($editable)
                                            <x-hata::admin.switch
                                                :on="$active"
                                                :label="__('hata::features.switch', ['feature' => $label])"
                                                wire:click="toggle('{{ $feature->key }}', {{ $active ? 'false' : 'true' }})"
                                                wire:loading.attr="disabled"
                                                wire:target="toggle, turnOff"
                                                data-test="feature-switch-{{ $feature->key }}"
                                            />
                                        @else
                                            <x-hata::admin.switch :on="$active" :label="$label" disabled :title="__('hata::features.view_only')" />
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>

                <flux:text x-show="nothing" x-cloak data-test="features-not-found">{{ __('hata::features.not_found') }}</flux:text>
            </div>
        </div>
    @endif

    <x-hata::confirm-modal
        wire:model.self="showOffModal"
        :heading="__('hata::features.turn_off.title', ['feature' => $off === null ? '' : __($off->label)])"
        :confirm-label="__('hata::features.turn_off.submit')"
        confirm-action="turnOff"
        data-test="feature-off-modal"
    >
        {{ __('hata::features.turn_off.body') }}
    </x-hata::confirm-modal>
</x-hata::admin.content>
