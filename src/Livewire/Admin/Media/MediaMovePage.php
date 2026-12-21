<?php

namespace Hata\Livewire\Admin\Media;

use Hata\Actions\Media\MoveMediaToDisk;
use Hata\Contracts\HataUser;
use Hata\Jobs\MoveMediaBatch;
use Hata\Livewire\Admin\MediaBatchPage;
use Hata\Models\Media;
use Hata\Notifications\Notification;
use Hata\Support\Media\DiskMoveRun;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Computed;

/**
 * Moves the library's files between this server and the cloud disk (`/admin/media-move`), opened from Settings → Media.
 *
 * @extends MediaBatchPage<DiskMoveRun>
 *
 * @property-read string $destination
 * @property-read int $candidateCount
 */
final class MediaMovePage extends MediaBatchPage
{
    /**
     * The storage the candidates are counted against: the target of a move that is going on, else (no move, or a
     * finished one) the configured storage, which is also where a new move goes. For "this server" (`public`) a row is
     * a candidate only when it is not where an upload would put it (MoveMediaToDisk::candidates()).
     */
    #[Computed]
    public function destination(): string
    {
        $run = $this->run;

        return $run !== null && $run->status !== 'done' ? $run->target : (string) config('hata.media.disk');
    }

    /**
     * None while the target is not a storage files can be moved to (the private `local` mode set in `.env`), so the
     * page never offers a move the engine refuses.
     */
    #[Computed]
    public function candidateCount(): int
    {
        if (! in_array($this->destination, MoveMediaToDisk::TARGETS, true)) {
            return 0;
        }

        return MoveMediaToDisk::candidates($this->destination)->count();
    }

    protected function engine(): MoveMediaToDisk
    {
        return app(MoveMediaToDisk::class);
    }

    protected function authorizeRun(): void
    {
        $this->authorize('moveToDisk', Media::class);
    }

    /**
     * A new move goes to the configured storage (the target the page counts candidates against).
     */
    protected function startRun(HataUser $actor): bool
    {
        try {
            $this->engine()->start($actor, $this->destination);
        } catch (InvalidArgumentException) {
            Notification::make()->title(__('hata::media.move.not_configured'))->danger()->send();

            return false;
        }

        return true;
    }

    protected function dispatchBatch(string $runId): void
    {
        MoveMediaBatch::dispatch($runId);
    }

    protected function refresh(): void
    {
        parent::refresh();
        unset($this->destination, $this->candidateCount);
    }

    public function key(): string
    {
        return 'media-move';
    }

    public function title(): string
    {
        return (string) __('hata::media.move.title');
    }

    public function render(): View
    {
        return view('hata::admin.media.move');
    }
}
