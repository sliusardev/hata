<?php

namespace Hata\Livewire\Admin\Maintenance;

use Hata\Actions\Maintenance\DeleteLogFile;
use Hata\Exceptions\MaintenanceException;
use Hata\Livewire\Admin\Maintenance\Concerns\MaintenancePageBasics;
use Hata\Notifications\Notification;
use Hata\Pages\Page;
use Hata\Support\Maintenance\LogFiles;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * The Logs tab of the Maintenance cluster (`/admin/maintenance/logs`, `admin.pages.maintenance-logs`): the files of
 * the logs folder and the viewer, which reads a log in chunks from `MaintenanceLogChunkController`
 * (`admin.pages.maintenance-logs.chunk`); that route stays when a site removes the page.
 *
 * @property-read list<array{key: string, name: string, size: int, modified: int}> $logFiles
 * @property-read array{key: string, name: string, size: int, modified: int}|null $openedLog
 */
final class MaintenanceLogsPage extends Page
{
    use MaintenancePageBasics;

    /**
     * The log file open in the viewer, a name LogFiles lists; empty shows the list of files.
     */
    #[Url(except: '')]
    public string $file = '';

    /**
     * The log file the open delete confirmation is about.
     */
    #[Locked]
    public ?string $deletingLog = null;

    public bool $showDeleteLogModal = false;

    public function title(): string
    {
        return (string) __('hata::maintenance.tabs.logs');
    }

    public function slug(): string
    {
        return 'logs';
    }

    public function navigationIcon(): string
    {
        return 'document-text';
    }

    public function navigationSort(): int
    {
        return 30;
    }

    public function mount(): void
    {
        $this->authorizeMaintenance();

        $this->keepKnownFile();
    }

    public function render(): View
    {
        return view('hata::admin.maintenance.logs');
    }

    /**
     * One width (7xl) for the list and the viewer alike: opening and closing a log are Livewire actions that redraw the
     * page but not the layout's cluster bar, which keeps the width of the first render.
     */
    protected function naturalContentWidth(): string
    {
        return '7xl';
    }

    public function updatedFile(): void
    {
        $this->keepKnownFile();
    }

    /**
     * A file is open only when the logs folder lists it.
     */
    private function keepKnownFile(): void
    {
        if ($this->file === '') {
            return;
        }

        if ($this->openedLog === null) {
            $this->file = '';
            Notification::make()->title(__('hata::maintenance.logs.errors.missing'))->danger()->send();
        }
    }

    /**
     * Open a log file in the viewer. The key comes from LogFiles, so a file name never travels in a script.
     */
    public function openLog(string $key): void
    {
        $this->authorize('maintenance.run');

        $file = app(LogFiles::class)->findByKey($key);

        if ($file === null) {
            $this->logFileGone();

            return;
        }

        $this->file = $file['name'];
        unset($this->openedLog);
    }

    public function closeLog(): void
    {
        $this->file = '';
        unset($this->openedLog, $this->logFiles);
    }

    public function confirmDeleteLog(string $key): void
    {
        $this->authorize('maintenance.run');

        $file = app(LogFiles::class)->findByKey($key);

        if ($file === null) {
            $this->logFileGone();

            return;
        }

        $this->deletingLog = $file['name'];
        $this->showDeleteLogModal = true;
    }

    public function deleteLog(): void
    {
        $this->authorize('maintenance.run');

        $name = $this->deletingLog;
        $this->deletingLog = null;
        $this->showDeleteLogModal = false;

        if ($name === null) {
            return;
        }

        try {
            app(DeleteLogFile::class)->handle(auth()->user(), $name);
            Notification::make()->title(__('hata::maintenance.logs.messages.deleted', ['name' => $name]))->success()->send();
        } catch (MaintenanceException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }

        $this->closeMissingLog();
    }

    private function logFileGone(): void
    {
        Notification::make()->title(__('hata::maintenance.logs.errors.missing'))->danger()->send();

        $this->closeMissingLog();
    }

    /**
     * Back to the list when the open file is no longer in the folder (deleted here or elsewhere). A file that
     * could not be deleted stays open.
     */
    private function closeMissingLog(): void
    {
        unset($this->openedLog, $this->logFiles);

        if ($this->file !== '' && $this->openedLog === null) {
            $this->file = '';
        }
    }

    /**
     * The files of the logs folder, newest first.
     *
     * @return list<array{key: string, name: string, size: int, modified: int}>
     */
    #[Computed]
    public function logFiles(): array
    {
        return app(LogFiles::class)->all();
    }

    /**
     * The file open in the viewer. Its content is not loaded here: the viewer fetches it in chunks.
     *
     * @return array{key: string, name: string, size: int, modified: int}|null
     */
    #[Computed]
    public function openedLog(): ?array
    {
        return $this->file === '' ? null : app(LogFiles::class)->find($this->file);
    }
}
