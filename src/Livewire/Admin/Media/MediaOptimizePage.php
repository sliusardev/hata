<?php

namespace Hata\Livewire\Admin\Media;

use Hata\Actions\Media\OptimizeExistingMedia;
use Hata\Actions\Media\OptimizeImage;
use Hata\Contracts\HataUser;
use Hata\Exceptions\OptimizationDisabledException;
use Hata\Jobs\OptimizeExistingMediaBatch;
use Hata\Livewire\Admin\MediaBatchPage;
use Hata\Models\Media;
use Hata\Notifications\Notification;
use Hata\Support\Media\OptimizationRun;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;

/**
 * Re-optimizes the library's existing images with the current settings (`/admin/media-optimize`), opened from Settings → Media.
 *
 * @extends MediaBatchPage<OptimizationRun>
 *
 * @property-read int $candidateCount
 * @property-read bool $isStale
 */
final class MediaOptimizePage extends MediaBatchPage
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

    public function key(): string
    {
        return 'media-optimize';
    }

    public function title(): string
    {
        return (string) __('hata::media.optimize.title');
    }

    public function render(): View
    {
        return view('hata::admin.media.optimize');
    }
}
