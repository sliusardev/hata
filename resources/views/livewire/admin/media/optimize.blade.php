<?php

use Hata\Actions\Media\OptimizeExistingMedia;
use Hata\Actions\Media\OptimizeImage;
use Hata\Contracts\HataUser;
use Hata\Exceptions\OptimizationDisabledException;
use Hata\Jobs\OptimizeExistingMediaBatch;
use Hata\Livewire\Admin\MediaBatchPage;
use Hata\Models\Media;
use Hata\Notifications\Notification;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('hata::layouts.app')] #[Title('hata::media.optimize.title')] class extends MediaBatchPage
{
    #[Computed]
    public function candidateCount(): int
    {
        return Media::query()->optimizationCandidates(app(OptimizeImage::class)->fingerprint())->count();
    }

    #[Computed]
    public function isStale(): bool
    {
        return $this->run?->isStale(app(OptimizeImage::class)->fingerprint()) ?? false;
    }

    public function startOver(): void
    {
        $this->start();
    }

    protected function engine(): OptimizeExistingMedia
    {
        return app(OptimizeExistingMedia::class);
    }

    protected function authorizeRun(): void
    {
        $this->authorize('optimize', Media::class);
    }

    protected function startRun(HataUser $actor): bool
    {
        try {
            $this->engine()->start($actor);
        } catch (OptimizationDisabledException) {
            Notification::make()->title(__('hata::media.optimize.disabled'))->danger()->send();

            return false;
        }

        return true;
    }

    protected function dispatchBatch(string $runId): void
    {
        OptimizeExistingMediaBatch::dispatch($runId);
    }

    /**
     * With optimization off a batch only pauses the run (the engine does that), so the page shows it as paused.
     */
    protected function mustProcessHere(): bool
    {
        return ! config('hata.media.optimize.enabled');
    }

    protected function refresh(): void
    {
        parent::refresh();
        unset($this->candidateCount, $this->isStale);
    }
}; ?>

@php
    $run = $this->run;
    $enabled = (bool) config('hata.media.optimize.enabled');
    $stale = $this->isStale;
    $browserMode = ! $this->queueAvailable || $this->browserFallback;
    // Keeps polling while optimization is off, so the next tick pauses the run. keep-alive: browsers throttle polling
    // in background tabs, and in browser mode the tab is what processes the files.
    $polling = $run?->status === 'running' && ! $stale;
    $size = fn (int $bytes) => Media::formatBytes($bytes);
    $outcomeColors = ['optimized' => 'green', 'already_optimal' => 'zinc', 'too_large' => 'amber', 'unreadable' => 'amber', 'missing' => 'red', 'changed' => 'zinc'];
@endphp

<x-hata::admin.content section="media" natural="3xl" class="space-y-6" data-test="media-optimize" :wire:poll.2s.keep-alive="$polling ? 'tick' : null">
    <div class="flex items-center gap-3">
        <flux:button variant="ghost" icon="arrow-left" :href="route('admin.media.index')" wire:navigate :aria-label="__('hata::media.batch.back')" :tooltip="__('hata::media.batch.back')" />
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ __('hata::media.optimize.title') }}</flux:heading>
            <flux:text>{{ __('hata::media.optimize.description') }}</flux:text>
        </div>

        <x-hata::admin.content-width-toggle class="ms-auto" />
    </div>

    @unless ($enabled)
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('hata::media.optimize.disabled')" data-test="optimize-disabled">
            <flux:callout.text>{{ __('hata::media.optimize.disabled_body') }}</flux:callout.text>
            @if (Route::has('admin.pages.media-settings'))
                <x-slot name="actions">
                    <flux:button :href="route('admin.pages.media-settings')" wire:navigate>{{ __('hata::media.optimize.open_settings') }}</flux:button>
                </x-slot>
            @endif
        </flux:callout>
    @endunless

    @if ($run === null)
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('hata::media.optimize.idle_heading') }}</flux:heading>
            @if ($enabled)
                <flux:text>
                    @if ($this->candidateCount > 0)
                        {{ trans_choice('hata::media.optimize.candidates', $this->candidateCount, ['count' => $this->candidateCount]) }}
                    @else
                        {{ __('hata::media.optimize.none') }}
                    @endif
                </flux:text>
            @endif
            <flux:button variant="primary" wire:click="start" :disabled="! $enabled || $this->candidateCount === 0" data-test="optimize-start">
                {{ __('hata::media.optimize.start') }}
            </flux:button>
        </flux:card>
    @else
        @php
            $processed = $run->processed();
            $percent = $run->total > 0 ? min(100, (int) floor($processed / $run->total * 100)) : 100;
            $saved = $run->bytesSaved();
            $averageSaving = $run->bytesBefore > 0 ? (int) round($saved / $run->bytesBefore * 100) : 0;
            $secondsLeft = $run->status === 'running' ? $run->secondsLeft(max(0, $run->total - $processed)) : null;
        @endphp

        @if ($stale)
            <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('hata::media.optimize.stale_heading')" data-test="optimize-stale">
                <flux:callout.text>{{ __('hata::media.optimize.stale_body') }}</flux:callout.text>
                <x-slot name="actions">
                    <flux:button wire:click="startOver" :disabled="! $enabled">{{ __('hata::media.optimize.start_over') }}</flux:button>
                </x-slot>
            </flux:callout>
        @elseif ($run->status === 'running' && $this->queueAvailable && $this->browserFallback)
            <flux:callout variant="warning" icon="exclamation-triangle" data-test="optimize-fallback">
                <flux:callout.text>{{ __('hata::media.batch.fallback') }}</flux:callout.text>
            </flux:callout>
        @endif

        <flux:card class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <flux:heading size="lg">
                        {{ $run->status === 'done' ? __('hata::media.optimize.done_heading') : trans_choice('hata::media.batch.progress', $run->total, ['processed' => $processed, 'total' => $run->total]) }}
                    </flux:heading>
                    <flux:badge :color="match ($run->status) { 'running' => 'blue', 'paused' => 'amber', default => 'green' }" size="sm">
                        {{ __("hata::media.optimize.status.{$run->status}") }}
                    </flux:badge>
                </div>
                @if ($secondsLeft !== null && ! $stale)
                    <flux:text>{{ __('hata::media.batch.time_left', ['time' => \Carbon\CarbonInterval::seconds($secondsLeft)->cascade()->forHumans(['parts' => 2, 'short' => true])]) }}</flux:text>
                @endif
            </div>

            <flux:progress :value="$percent" data-test="optimize-progress" />

            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div>
                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('hata::media.optimize.stats.processed') }}</dt>
                    <dd class="font-medium">{{ $processed }} / {{ $run->total }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('hata::media.optimize.stats.saved') }}</dt>
                    <dd class="font-medium" data-test="optimize-saved">{{ $saved >= 0 ? $size($saved) : '+'.$size(-$saved) }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('hata::media.optimize.stats.average') }}</dt>
                    <dd class="font-medium">{{ $averageSaving }}%</dd>
                </div>
                <div>
                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('hata::media.optimize.stats.skipped') }}</dt>
                    <dd class="font-medium">{{ $run->skipped() }}</dd>
                </div>
            </dl>

            @if ($run->skipped() > 0)
                <ul class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-500 dark:text-zinc-400" data-test="optimize-skipped">
                    @foreach (['already_optimal', 'too_large', 'unreadable', 'missing', 'changed'] as $reason)
                        @if (($run->counts[$reason] ?? 0) > 0)
                            <li>{{ trans_choice("hata::media.optimize.skipped_reasons.{$reason}", $run->counts[$reason], ['count' => $run->counts[$reason]]) }}</li>
                        @endif
                    @endforeach
                </ul>
            @endif

            @if ($run->status === 'done')
                @if ($this->candidateCount > 0)
                    <flux:text>{{ trans_choice('hata::media.optimize.done_left', $this->candidateCount, ['count' => $this->candidateCount]) }}</flux:text>
                @endif
                <div class="flex flex-wrap gap-2">
                    @if ($this->candidateCount > 0)
                        <flux:button variant="primary" wire:click="start" :disabled="! $enabled" data-test="optimize-start-new">{{ __('hata::media.optimize.start_new') }}</flux:button>
                    @endif
                    <flux:button wire:click="stop">{{ __('hata::common.actions.close') }}</flux:button>
                </div>
            @elseif (! $stale)
                <div class="flex flex-wrap gap-2">
                    @if ($run->status === 'running')
                        <flux:button icon="pause" wire:click="pause" data-test="optimize-pause">{{ __('hata::media.batch.pause') }}</flux:button>
                    @else
                        <flux:button variant="primary" icon="play" wire:click="resume" :disabled="! $enabled" data-test="optimize-resume">{{ __('hata::media.batch.resume') }}</flux:button>
                    @endif
                    <flux:button variant="danger" icon="stop" wire:click="$set('showStopModal', true)" data-test="optimize-stop">{{ __('hata::media.batch.stop') }}</flux:button>
                </div>
                <flux:text size="sm">{{ $browserMode ? __('hata::media.batch.tab_open_browser') : __('hata::media.batch.tab_open_queue') }}</flux:text>
            @else
                <div>
                    <flux:button wire:click="stop">{{ __('hata::media.batch.stop') }}</flux:button>
                </div>
            @endif
        </flux:card>

        @if ($run->recent !== [])
            <flux:card class="space-y-3">
                <flux:heading size="lg">{{ __('hata::media.batch.recent') }}</flux:heading>
                <ul class="divide-y divide-zinc-200 dark:divide-white/10" data-test="optimize-recent">
                    @foreach ($run->recent as $item)
                        <li wire:key="recent-{{ $loop->index }}-{{ $item['name'] }}" class="flex items-center justify-between gap-3 py-2">
                            <span class="min-w-0 truncate text-sm">{{ $item['name'] }}</span>
                            <span class="flex shrink-0 items-center gap-3 text-sm text-zinc-500 dark:text-zinc-400">
                                @if ($item['outcome'] === 'optimized')
                                    <span>{{ $size($item['before']) }} → {{ $size($item['after']) }}</span>
                                @endif
                                <flux:badge :color="$outcomeColors[$item['outcome']] ?? 'zinc'" size="sm">{{ __("hata::media.optimize.outcomes.{$item['outcome']}") }}</flux:badge>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </flux:card>
        @endif
    @endif

    <x-hata::confirm-modal wire:model.self="showStopModal" :heading="__('hata::media.optimize.stop_heading')" :confirm-label="__('hata::media.batch.stop')" confirm-action="stop">
        {{ __('hata::media.optimize.stop_body') }}
    </x-hata::confirm-modal>
</x-hata::admin.content>
