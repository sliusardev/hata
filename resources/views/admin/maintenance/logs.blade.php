{{--
    The Logs tab of the Maintenance cluster (Hata\Livewire\Admin\Maintenance\MaintenanceLogsPage): the files and the viewer,
    which fetches its chunks from admin.pages.maintenance-logs.chunk.
--}}
@php
    $openedLog = $this->openedLog;
    $logFiles = $openedLog === null ? $this->logFiles : [];
    $logDate = fn (int $timestamp): string => Illuminate\Support\Facades\Date::createFromTimestamp($timestamp)->tz(config('hata.panel.timezone'))->isoFormat('LL, LT');
@endphp

<x-hata::admin.content section="maintenance" :natural="$openedLog ? '7xl' : '5xl'" class="space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ __('hata::maintenance.title') }}</flux:heading>
            <flux:subheading>{{ __('hata::maintenance.description') }}</flux:subheading>
        </div>

        <x-hata::admin.content-width-toggle />
    </div>

    @if ($openedLog === null)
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
            data-url="{{ route('admin.pages.maintenance-logs.chunk', $openedLog['key']) }}"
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
</x-hata::admin.content>
