{{--
    The Content types tab of Site settings (Hata\Livewire\Admin\Settings\ContentTypesSettingsPage): the content types
    and the block types, each with a switch that applies at once, and the confirmation before switching one off.
--}}
<x-hata::admin.content :width="$this->contentWidth($this->naturalContentWidth())" class="space-y-6" data-test="page-{{ $this->key() }}">
    <x-hata::admin.page-header :heading="$this->title()" />

    {{-- Two lists: the types whose records are pages of the site, then the types of blocks a theme prints in its positions. --}}
    @php
        $groups = [
            'content-types' => ['heading' => 'list_heading', 'description' => 'list_description', 'rows' => array_filter($this->contentTypeRows, fn (array $row): bool => $row['type']->routable())],
            'block-types' => ['heading' => 'blocks_heading', 'description' => 'blocks_description', 'rows' => array_filter($this->contentTypeRows, fn (array $row): bool => ! $row['type']->routable())],
        ];
    @endphp

    <div class="space-y-6">
        @foreach ($groups as $test => $group)
            @continue($group['rows'] === [])

            <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900" wire:key="{{ $test }}" data-test="{{ $test }}">
                <div class="border-b border-zinc-200 p-5 dark:border-white/10">
                    <flux:heading level="2">{{ __('hata::site_settings.content.'.$group['heading']) }}</flux:heading>
                    <flux:text size="sm" class="mt-1 max-w-prose">{{ __('hata::site_settings.content.'.$group['description']) }}</flux:text>
                </div>

                <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($group['rows'] as $row)
                        @php $type = $row['type']; @endphp
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5" wire:key="content-type-{{ $type->key() }}" data-test="content-type-{{ $type->key() }}" data-active="{{ $row['active'] ? 'true' : 'false' }}">
                            <span @class(['flex size-10 shrink-0 items-center justify-center rounded-lg', 'bg-zinc-100 text-zinc-700 dark:bg-white/10 dark:text-zinc-200' => $row['active'], 'bg-zinc-50 text-zinc-300 dark:bg-white/5 dark:text-zinc-600' => ! $row['active']])>
                                <flux:icon :name="$type->navigationIcon()" variant="outline" class="size-5" />
                            </span>

                            <div class="min-w-0 flex-1 basis-48">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span @class(['truncate font-medium', 'text-zinc-800 dark:text-white' => $row['active'], 'text-zinc-500 dark:text-zinc-400' => ! $row['active']])>{{ $type->pluralModelLabel() }}</span>
                                    @if ($type->required())
                                        <flux:badge size="sm" color="amber">{{ __('hata::site_settings.content.badges.required') }}</flux:badge>
                                    @elseif (! $row['active'])
                                        <flux:badge size="sm" color="zinc">{{ __('hata::site_settings.content.badges.off') }}</flux:badge>
                                    @endif
                                </div>
                                <flux:text size="sm">{{ $type->description() }}</flux:text>
                                @if ($row['taxonomies'] !== [])
                                    <flux:text size="sm" class="mt-0.5" data-test="content-type-taxonomies-{{ $type->key() }}">{{ __('hata::site_settings.content.with', ['names' => implode(', ', $row['taxonomies'])]) }}</flux:text>
                                @endif
                            </div>

                            <div class="w-32 text-sm text-zinc-500 tabular-nums max-sm:hidden dark:text-zinc-400">{{ trans_choice('hata::site_settings.content.records', $row['count']) }}</div>

                            <div class="shrink-0">
                                {{-- A plain button, not flux:switch: it shows the stored state and asks the server to change it
                                     (`type="button"`, so it never submits the settings form it sits in). --}}
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked="{{ $row['active'] ? 'true' : 'false' }}"
                                    aria-label="{{ __('hata::site_settings.content.switch', ['type' => $type->pluralModelLabel()]) }}"
                                    @if ($type->required())
                                        disabled
                                        title="{{ __('hata::site_settings.content.badges.required') }}"
                                    @else
                                        wire:click="toggleContentType('{{ $type->key() }}')"
                                        wire:loading.attr="disabled"
                                        wire:target="toggleContentType, turnOffContentType"
                                        data-test="content-type-switch-{{ $type->key() }}"
                                    @endif
                                    @class([
                                        'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60',
                                        'cursor-pointer' => ! $type->required(),
                                        'bg-[var(--color-accent)]' => $row['active'],
                                        'bg-zinc-300 dark:bg-zinc-600' => ! $row['active'],
                                    ])
                                >
                                    <span @class([
                                        'inline-block size-5 rounded-full bg-white shadow transition-transform',
                                        'translate-x-[1.375rem] rtl:-translate-x-[1.375rem]' => $row['active'],
                                        'translate-x-0.5 rtl:-translate-x-0.5' => ! $row['active'],
                                    ])></span>
                                </button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>

    @php $typeOff = $contentTypeOff === '' ? null : app(\Hata\Support\Content\ContentTypes::class)->find($contentTypeOff); @endphp
    <x-hata::confirm-modal
        wire:model.self="showContentTypeModal"
        :heading="__('hata::site_settings.content.off.title', ['type' => $typeOff?->pluralModelLabel() ?? ''])"
        :confirm-label="__('hata::site_settings.content.off.submit')"
        confirm-action="turnOffContentType"
        data-test="content-type-off-modal"
    >
        {{ __('hata::site_settings.content.off.body') }}
    </x-hata::confirm-modal>
</x-hata::admin.content>
