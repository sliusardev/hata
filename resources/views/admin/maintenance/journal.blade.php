{{--
    The Journal tab of the Maintenance cluster (Hata\Livewire\Admin\Maintenance\MaintenanceJournalPage).
--}}
@php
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
