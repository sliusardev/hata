{{--
    The Maintenance page (Hata\Livewire\Admin\MaintenancePage): the Actions, Journal and Logs tabs. The confirmation
    dialog posts to admin.pages.maintenance.run (a plain request, never a Livewire one), and the log viewer fetches
    its chunks from admin.pages.maintenance.logs.chunk.
--}}
@php
    $pending = $tab === 'actions' ? $this->pendingMigrations : [];
    $seeders = $tab === 'actions' ? $this->seeders : [];
    $lastRun = $tab === 'actions' ? $this->lastRun : null;
    $openedLog = $tab === 'logs' ? $this->openedLog : null;
    $logFiles = $tab === 'logs' && $openedLog === null ? $this->logFiles : [];
    $logDate = fn (int $timestamp): string => Illuminate\Support\Facades\Date::createFromTimestamp($timestamp)->tz(config('hata.panel.timezone'))->isoFormat('LL, LT');
    $cardClasses = 'flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-white/10 dark:bg-zinc-900';
    $iconClasses = 'flex size-10 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-700 dark:bg-white/10 dark:text-zinc-200';
    $outputClasses = 'max-h-96 overflow-auto rounded-lg bg-zinc-900 p-4 font-mono text-xs leading-relaxed whitespace-pre-wrap text-zinc-100 dark:bg-black/40';
@endphp

<x-hata::admin.content section="maintenance" :natural="$openedLog ? '7xl' : '5xl'" class="space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ __('hata::maintenance.title') }}</flux:heading>
            <flux:subheading>{{ __('hata::maintenance.description') }}</flux:subheading>
        </div>

        <x-hata::admin.content-width-toggle />
    </div>

    <flux:navbar scrollable class="-mx-3 border-b border-zinc-200 px-0 dark:border-zinc-700" data-test="maintenance-tabs">
        @foreach ($this::TABS as $name => $icon)
            <flux:navbar.item
                :icon="$icon"
                :current="$tab === $name"
                wire:click="$set('tab', '{{ $name }}')"
                wire:key="tab-{{ $name }}"
                class="cursor-pointer"
                data-test="maintenance-tab-{{ $name }}"
            >
                {{ __("hata::maintenance.tabs.{$name}") }}
            </flux:navbar.item>
        @endforeach
    </flux:navbar>

    @if ($tab === 'actions')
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

            <flux:link href="#" wire:click.prevent="$set('tab', 'journal')" class="text-sm">{{ __('hata::maintenance.result.all_runs') }}</flux:link>
        </div>
    @endif

    @endif

    @if ($tab === 'journal')
    <div class="space-y-4" data-test="maintenance-journal-tab">
        <flux:text>{{ __('hata::maintenance.journal.description', ['count' => \Hata\Actions\Maintenance\RunMaintenanceAction::KEEP]) }}</flux:text>

        @if ($this->runs->isEmpty())
            <x-hata::admin.empty-state
                icon="clipboard-document-list"
                :heading="__('hata::maintenance.journal.empty_title')"
                :description="__('hata::maintenance.journal.empty_description')"
            />
        @else
            <flux:table :paginate="$this->runs" data-test="maintenance-journal">
                <flux:table.columns>
                    <flux:table.column>{{ __('hata::maintenance.journal.when') }}</flux:table.column>
                    <flux:table.column class="max-md:hidden">{{ __('hata::maintenance.journal.who') }}</flux:table.column>
                    <flux:table.column>{{ __('hata::maintenance.journal.action') }}</flux:table.column>
                    <flux:table.column>{{ __('hata::maintenance.journal.status') }}</flux:table.column>
                    <flux:table.column align="end" class="max-sm:hidden">{{ __('hata::maintenance.journal.duration') }}</flux:table.column>
                    <flux:table.column align="end"><span class="sr-only">{{ __('hata::maintenance.journal.actions') }}</span></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->runs as $run)
                        @php $runStatus = $run->shownStatus(); @endphp
                        <flux:table.row :key="$run->id">
                            <flux:table.cell class="whitespace-nowrap">{{ $run->started_at->tz(config('hata.panel.timezone'))->isoFormat('LL, LT') }}</flux:table.cell>
                            <flux:table.cell class="max-md:hidden">{{ $run->user_name }}</flux:table.cell>
                            <flux:table.cell>
                                <button type="button" wire:click="showOutput({{ $run->id }})" class="max-w-64 truncate text-start font-medium text-zinc-800 hover:underline dark:text-white">{{ $run->title() }}</button>
                            </flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$runStatus->color()">{{ $runStatus->label() }}</flux:badge></flux:table.cell>
                            <flux:table.cell align="end" class="max-sm:hidden">
                                {{ $run->seconds() === null ? '—' : __('hata::maintenance.result.duration', ['seconds' => $run->seconds()]) }}
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <x-hata::admin.row-actions data-test="maintenance-run-actions-{{ $run->id }}">
                                    <flux:menu.item icon="command-line" wire:click="showOutput({{ $run->id }})">{{ __('hata::maintenance.journal.view_output') }}</flux:menu.item>
                                </x-hata::admin.row-actions>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>
    @endif

    @if ($tab === 'logs' && $openedLog === null)
    <div class="space-y-4" data-test="maintenance-logs-tab">
        <flux:text>{{ __('hata::maintenance.logs.description') }}</flux:text>

        @if ($logFiles === [])
            <x-hata::admin.empty-state
                icon="document-text"
                :heading="__('hata::maintenance.logs.empty_title')"
                :description="__('hata::maintenance.logs.empty_description')"
            />
        @else
            <flux:table data-test="maintenance-logs">
                <flux:table.columns>
                    <flux:table.column>{{ __('hata::maintenance.logs.file') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('hata::maintenance.logs.size') }}</flux:table.column>
                    <flux:table.column class="max-sm:hidden">{{ __('hata::maintenance.logs.changed') }}</flux:table.column>
                    <flux:table.column align="end"><span class="sr-only">{{ __('hata::maintenance.journal.actions') }}</span></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($logFiles as $logFile)
                        <flux:table.row :key="$logFile['key']">
                            <flux:table.cell>
                                <button type="button" wire:click="openLog('{{ $logFile['key'] }}')" class="flex max-w-80 items-center gap-2 text-start font-medium text-zinc-800 hover:underline dark:text-white">
                                    <flux:icon name="document-text" variant="mini" class="size-4 shrink-0 text-zinc-400" />
                                    <span class="truncate">{{ $logFile['name'] }}</span>
                                </button>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">{{ Hata\Models\Media::formatBytes($logFile['size']) }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap max-sm:hidden">{{ $logDate($logFile['modified']) }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <x-hata::admin.row-actions data-test="maintenance-log-actions-{{ $logFile['key'] }}">
                                    <flux:menu.item icon="eye" wire:click="openLog('{{ $logFile['key'] }}')">{{ __('hata::maintenance.logs.open') }}</flux:menu.item>
                                    <flux:menu.item icon="trash" variant="danger" wire:click="confirmDeleteLog('{{ $logFile['key'] }}')">{{ __('hata::common.actions.delete') }}</flux:menu.item>
                                </x-hata::admin.row-actions>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>
    @endif

    @if ($openedLog)
    <div class="space-y-4" data-test="maintenance-log-viewer">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <flux:button size="sm" variant="ghost" icon="arrow-left" wire:click="closeLog" data-test="maintenance-log-back">
                {{ __('hata::maintenance.logs.back') }}
            </flux:button>

            <div class="min-w-0 flex-1">
                <flux:heading level="2" class="truncate">{{ $openedLog['name'] }}</flux:heading>
                <flux:text size="sm">{{ Hata\Models\Media::formatBytes($openedLog['size']) }} · {{ $logDate($openedLog['modified']) }}</flux:text>
            </div>

            <flux:button size="sm" variant="danger" icon="trash" wire:click="confirmDeleteLog('{{ $openedLog['key'] }}')" data-test="maintenance-log-delete">
                {{ __('hata::common.actions.delete') }}
            </flux:button>
        </div>

        {{-- The content is fetched in chunks from the chunk route and kept out of Livewire's renders. --}}
        <div
            wire:ignore
            wire:key="log-viewer-{{ $openedLog['key'] }}"
            data-url="{{ route('admin.pages.maintenance.logs.chunk', $openedLog['key']) }}"
            class="overflow-hidden rounded-xl border border-zinc-200 bg-zinc-900 dark:border-white/10 dark:bg-black/40"
            x-data="{
                before: null,
                start: 0,
                remaining: '',
                loading: false,
                failed: false,
                empty: false,
                async load() {
                    if (this.loading) {
                        return;
                    }

                    this.loading = true;
                    this.failed = false;

                    try {
                        const url = new URL(this.$root.dataset.url, window.location.origin);

                        if (this.before !== null) {
                            url.searchParams.set('before', this.before);
                        }

                        const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

                        if (! response.ok) {
                            throw new Error(response.status);
                        }

                        const chunk = await response.json();
                        const box = this.$refs.box;
                        const first = this.before === null;
                        const fromBottom = box.scrollHeight - box.scrollTop;

                        this.$refs.text.insertAdjacentHTML('afterbegin', chunk.html);
                        this.before = chunk.start;
                        this.start = chunk.start;
                        this.remaining = chunk.remaining ?? '';
                        this.empty = first && chunk.size === 0;

                        this.$nextTick(() => {
                            box.scrollTop = first ? box.scrollHeight : box.scrollHeight - fromBottom;
                        });
                    } catch (error) {
                        this.failed = true;
                    } finally {
                        this.loading = false;
                    }
                },
            }"
            x-init="load()"
        >
            <div x-ref="box" class="h-[70vh] overflow-auto p-4 font-mono text-xs leading-relaxed text-zinc-100">
                <div class="mb-3 flex justify-center" x-show="start > 0" x-cloak>
                    <button
                        type="button"
                        class="rounded-md bg-white/10 px-3 py-1.5 font-sans text-xs font-medium text-zinc-100 hover:bg-white/20 disabled:opacity-50"
                        x-on:click="load()"
                        x-bind:disabled="loading"
                        data-test="maintenance-log-earlier"
                    >
                        {{ __('hata::maintenance.logs.load_earlier') }} · <span x-text="remaining"></span>
                    </button>
                </div>

                <p class="font-sans text-sm text-zinc-400" x-show="loading && before === null" role="status">{{ __('hata::maintenance.logs.loading') }}</p>
                <p class="font-sans text-sm text-zinc-400" x-show="empty" x-cloak>{{ __('hata::maintenance.logs.empty_file') }}</p>
                <div class="flex flex-wrap items-center gap-3 font-sans text-sm text-red-300" x-show="failed" x-cloak role="alert">
                    <span>{{ __('hata::maintenance.logs.failed') }}</span>
                    <button type="button" class="rounded-md bg-white/10 px-3 py-1.5 text-xs font-medium text-zinc-100 hover:bg-white/20" x-on:click="load()" data-test="maintenance-log-retry">
                        {{ __('hata::maintenance.logs.retry') }}
                    </button>
                </div>

                <div x-ref="text" class="log-text"></div>
            </div>
        </div>
    </div>
    @endif

    <x-hata::confirm-modal
        wire:model.self="showDeleteLogModal"
        :heading="__('hata::maintenance.logs.delete.title')"
        :confirm-label="__('hata::maintenance.logs.delete.submit')"
        confirm-action="deleteLog"
    >
        {{ __('hata::maintenance.logs.delete.confirm', ['name' => (string) $deletingLog]) }}
    </x-hata::confirm-modal>

    {{-- Not <x-hata::confirm-modal>: its button calls a Livewire action, and these commands must run in a plain request. --}}
    <flux:modal wire:model.self="showConfirmModal" wire:close="cancelConfirm" class="max-w-md md:min-w-md">
        <form
            method="POST"
            action="{{ route('admin.pages.maintenance.run') }}"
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

    <flux:modal wire:model.self="showOutputModal" class="w-full max-w-3xl">
        @if ($viewing = $this->viewingRun)
            @php $viewingStatus = $viewing->shownStatus(); @endphp
            <div class="space-y-4" data-test="maintenance-output-modal">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ $viewing->title() }}</flux:heading>
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:badge size="sm" :color="$viewingStatus->color()">{{ $viewingStatus->label() }}</flux:badge>
                        <flux:text size="sm">{{ $viewing->user_name }} · {{ $viewing->started_at->tz(config('hata.panel.timezone'))->isoFormat('LL, LT') }}</flux:text>
                    </div>
                </div>

                @if ($viewing->output_truncated)
                    <flux:text size="sm" variant="subtle">{{ __('hata::maintenance.result.truncated') }}</flux:text>
                @endif

                <pre class="{{ $outputClasses }}">{{ $viewing->output !== null && $viewing->output !== '' ? $viewing->output : __('hata::maintenance.result.no_output') }}</pre>
            </div>
        @endif
    </flux:modal>
</x-hata::admin.content>
