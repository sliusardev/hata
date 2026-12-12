{{--
    The Actions tab of the Maintenance cluster (Hata\Livewire\Admin\Maintenance\MaintenanceActionsPage). The confirmation
    dialog posts to admin.pages.maintenance-actions.run (a plain request, never a Livewire one).
--}}
@php
    $pending = $this->pendingMigrations;
    $seeders = $this->seeders;
    $lastRun = $this->lastRun;
    $cardClasses = 'flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-white/10 dark:bg-zinc-900';
    $iconClasses = 'flex size-10 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-700 dark:bg-white/10 dark:text-zinc-200';
    $outputClasses = 'max-h-96 overflow-auto rounded-lg bg-zinc-900 p-4 font-mono text-xs leading-relaxed whitespace-pre-wrap text-zinc-100 dark:bg-black/40';
@endphp

<x-hata::admin.content :width="$this->contentWidth($this->naturalContentWidth())" class="space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ __('hata::maintenance.title') }}</flux:heading>
            <flux:subheading>{{ __('hata::maintenance.description') }}</flux:subheading>
        </div>

        <x-hata::admin.content-width-toggle />
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- Migrations --}}
        <div class="{{ $cardClasses }}" data-test="maintenance-migrate">
            <div class="flex items-start gap-4">
                <div class="{{ $iconClasses }}"><flux:icon name="circle-stack" variant="outline" class="size-5" /></div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading level="2">{{ __('hata::maintenance.actions.migrate.title') }}</flux:heading>
                        @if ($pending !== [])
                            <flux:badge size="sm" color="amber" data-test="maintenance-pending-count">{{ count($pending) }}</flux:badge>
                        @endif
                    </div>
                    <flux:text size="sm" class="mt-1">{{ __('hata::maintenance.actions.migrate.description') }}</flux:text>
                </div>
            </div>

            @if ($pending === [])
                <div class="flex items-center gap-2 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800 dark:bg-green-400/10 dark:text-green-300" data-test="maintenance-nothing-pending">
                    <flux:icon name="check-circle" variant="mini" class="size-5 shrink-0" />
                    {{ __('hata::maintenance.actions.migrate.none') }}
                </div>
            @else
                <div>
                    <flux:text size="sm" class="mb-2 font-medium">{{ __('hata::maintenance.actions.migrate.pending') }}</flux:text>
                    <ul class="max-h-40 space-y-1 overflow-y-auto rounded-lg bg-zinc-50 p-3 font-mono text-xs text-zinc-700 dark:bg-white/5 dark:text-zinc-300" data-test="maintenance-pending-list">
                        @foreach ($pending as $migration)
                            <li class="truncate" wire:key="pending-{{ $migration }}" title="{{ $migration }}">{{ $migration }}</li>
                        @endforeach
                    </ul>
                </div>

                <div class="mt-auto flex justify-end">
                    <flux:button variant="primary" icon="play" wire:click="confirm('migrate')" data-test="maintenance-run-migrate">
                        {{ __('hata::maintenance.actions.migrate.button') }}
                    </flux:button>
                </div>
            @endif
        </div>

        {{-- Seeder --}}
        <div class="{{ $cardClasses }}" data-test="maintenance-seed">
            <div class="flex items-start gap-4">
                <div class="{{ $iconClasses }}"><flux:icon name="table-cells" variant="outline" class="size-5" /></div>
                <div class="min-w-0 flex-1">
                    <flux:heading level="2">{{ __('hata::maintenance.actions.seed.title') }}</flux:heading>
                    <flux:text size="sm" class="mt-1">{{ __('hata::maintenance.actions.seed.description') }}</flux:text>
                </div>
            </div>

            @if ($seeders === [])
                <flux:text size="sm" variant="subtle">{{ __('hata::maintenance.actions.seed.none') }}</flux:text>
            @else
                <div class="mt-auto flex flex-wrap items-end gap-3">
                    <div class="min-w-48 flex-1">
                        <x-hata::admin.searchable-select>
                            <flux:select wire:model="seeder" :label="__('hata::maintenance.actions.seed.select')" data-test="maintenance-seeder">
                                @foreach ($seeders as $name)
                                    <flux:select.option :value="$name" wire:key="seeder-{{ $name }}">{{ $name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </x-hata::admin.searchable-select>
                    </div>
                    <flux:button variant="primary" icon="play" wire:click="confirm('seed')" data-test="maintenance-run-seed">
                        {{ __('hata::maintenance.actions.seed.button') }}
                    </flux:button>
                </div>
            @endif
        </div>

        {{-- Caches, and the search indexes of the content records and of the resources' records --}}
        @foreach ([['clear_caches', 'trash'], ['rebuild_caches', 'bolt'], ['reindex_search', 'magnifying-glass'], ...($this->hasSearchableResources ? [['reindex_resource_search', 'table-cells']] : [])] as [$key, $icon])
            <div class="{{ $cardClasses }}" wire:key="card-{{ $key }}" data-test="maintenance-{{ $key }}">
                <div class="flex items-start gap-4">
                    <div class="{{ $iconClasses }}"><flux:icon :name="$icon" variant="outline" class="size-5" /></div>
                    <div class="min-w-0 flex-1">
                        <flux:heading level="2">{{ __("hata::maintenance.actions.{$key}.title") }}</flux:heading>
                        <flux:text size="sm" class="mt-1">{{ __("hata::maintenance.actions.{$key}.description") }}</flux:text>
                    </div>
                </div>

                <div class="mt-auto flex justify-end">
                    <flux:button icon="play" wire:click="confirm('{{ $key }}')" data-test="maintenance-run-{{ $key }}">
                        {{ __("hata::maintenance.actions.{$key}.button") }}
                    </flux:button>
                </div>
            </div>
        @endforeach
    </div>

    @if ($lastRun)
        @php $status = $lastRun->shownStatus(); @endphp
        <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-white/10 dark:bg-zinc-900" data-test="maintenance-last-result">
            <div class="flex flex-wrap items-center gap-3">
                <flux:heading level="2">{{ __('hata::maintenance.result.heading') }}</flux:heading>
                <flux:badge size="sm" :color="$status->color()" data-test="maintenance-last-status">{{ $status->label() }}</flux:badge>
                <flux:text size="sm">{{ $lastRun->title() }}</flux:text>
                @if ($lastRun->seconds() !== null)
                    <flux:text size="sm" variant="subtle">· {{ __('hata::maintenance.result.duration', ['seconds' => $lastRun->seconds()]) }}</flux:text>
                @endif
            </div>

            @if ($lastRun->output_truncated)
                <flux:text size="sm" variant="subtle">{{ __('hata::maintenance.result.truncated') }}</flux:text>
            @endif

            <pre class="{{ $outputClasses }}" data-test="maintenance-last-output">{{ $lastRun->output !== null && $lastRun->output !== '' ? $lastRun->output : __('hata::maintenance.result.no_output') }}</pre>

            <flux:link href="{{ route('admin.pages.maintenance-journal') }}" wire:navigate class="text-sm">{{ __('hata::maintenance.result.all_runs') }}</flux:link>
        </div>
    @endif

    {{-- Not <x-hata::confirm-modal>: its button calls a Livewire action, and these commands must run in a plain request. --}}
    <flux:modal wire:model.self="showConfirmModal" wire:close="cancelConfirm" class="max-w-md md:min-w-md">
        <form
            method="POST"
            action="{{ route('admin.pages.maintenance-actions.run') }}"
            class="space-y-6"
            x-data="{ running: false }"
            x-on:submit="running = true"
            data-test="maintenance-confirm-form"
        >
            @csrf
            <input type="hidden" name="action" value="{{ $confirming }}" />
            <input type="hidden" name="seeder" value="{{ $confirmedSeeder }}" />

            <div class="space-y-2">
                <flux:heading size="lg">{{ __('hata::maintenance.confirm.heading') }}</flux:heading>
                <flux:text>{{ $this->confirmText }}</flux:text>
            </div>

            @if ($confirming === 'rebuild_caches' && app()->isLocal())
                <flux:callout icon="exclamation-triangle" color="amber" data-test="maintenance-local-warning">
                    <flux:callout.text>{{ __('hata::maintenance.actions.rebuild_caches.confirm_local') }}</flux:callout.text>
                </flux:callout>
            @endif

            <div class="flex items-center justify-end gap-3">
                <flux:text size="sm" x-show="running" x-cloak role="status">{{ __('hata::maintenance.confirm.running') }}</flux:text>
                <flux:modal.close>
                    <flux:button variant="outline" x-bind:disabled="running">{{ __('hata::common.actions.cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="danger" x-bind:disabled="running" data-test="confirm-modal-button">
                    {{ __('hata::maintenance.confirm.button') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</x-hata::admin.content>
