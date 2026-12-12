<?php

namespace Hata\Livewire\Admin;

use Flux\Flux;
use Hata\Actions\Maintenance\DeleteLogFile;
use Hata\Enums\MaintenanceAction;
use Hata\Exceptions\MaintenanceException;
use Hata\Http\Controllers\Admin\MaintenanceRunController;
use Hata\Models\MaintenanceRun;
use Hata\Pages\Page;
use Hata\Resources\Resources;
use Hata\Support\Maintenance\LogFiles;
use Hata\Support\Maintenance\PendingMigrations;
use Hata\Support\Maintenance\SeederCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * The Maintenance page (`/admin/maintenance`, `admin.pages.maintenance`): Hata's own page, built as a site's page is
 * (`Hata\Pages\Page`), with a view of its own and no table: the Actions tab (migrations, a seeder, the caches, the
 * search indexes), the Journal of runs and the Logs viewer. Its permission is the reserved `maintenance.run`. The
 * actions run in `MaintenanceRunController` (`admin.pages.maintenance.run`), never in a Livewire request, and the
 * viewer reads a log in chunks from `MaintenanceLogChunkController` (`admin.pages.maintenance.logs.chunk`); both
 * routes stay when a site removes the page.
 *
 * @property-read list<array{key: string, name: string, size: int, modified: int}> $logFiles
 * @property-read array{key: string, name: string, size: int, modified: int}|null $openedLog
 * @property-read list<string> $pendingMigrations
 * @property-read list<string> $seeders
 * @property-read bool $hasSearchableResources
 * @property-read LengthAwarePaginator<int, MaintenanceRun> $runs
 * @property-read MaintenanceRun|null $lastRun
 * @property-read MaintenanceRun|null $viewingRun
 * @property-read string $confirmText
 */
final class MaintenancePage extends Page
{
    /**
     * Runs per page of the journal.
     */
    public const int PER_PAGE = 15;

    /**
     * The tabs and their icons. A new area of the page (e.g. database tools) is a new entry here and a block
     * in the template; each tab loads only its own data.
     *
     * @var array<string, string>
     */
    public const array TABS = ['actions' => 'wrench-screwdriver', 'journal' => 'clipboard-document-list', 'logs' => 'document-text'];

    #[Url(except: 'actions')]
    public string $tab = 'actions';

    /**
     * The seeder picked in the select, a name from SeederCatalog::names().
     */
    public string $seeder = '';

    /**
     * The action the open confirmation is about, a MaintenanceAction value.
     */
    #[Locked]
    public ?string $confirming = null;

    public bool $showConfirmModal = false;

    /**
     * The seeder the open confirmation named; the dialog posts this, not whatever the select holds by then.
     */
    #[Locked]
    public ?string $confirmedSeeder = null;

    /**
     * The run made just before this page load (from the session), shown under the actions.
     */
    #[Locked]
    public ?int $lastRunId = null;

    /**
     * The journal entry whose output is open.
     */
    #[Locked]
    public ?int $viewingRunId = null;

    public bool $showOutputModal = false;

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

    public function key(): string
    {
        return 'maintenance';
    }

    public function title(): string
    {
        return (string) __('hata::maintenance.title');
    }

    public function navigationIcon(): string
    {
        return 'wrench-screwdriver';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function navigationSort(): int
    {
        return 40;
    }

    public function permission(): string
    {
        return 'maintenance.run';
    }

    public function mount(): void
    {
        $this->authorize('maintenance.run');

        $this->keepKnownTab();
        $this->keepKnownFile();
        $this->pickDefaultSeeder();

        $lastRun = session(MaintenanceRunController::LAST_RUN_KEY);
        $this->lastRunId = is_int($lastRun) ? $lastRun : null;
    }

    public function render(): View
    {
        return view('hata::admin.maintenance.index');
    }

    public function updatedTab(): void
    {
        $this->keepKnownTab();
        $this->pickDefaultSeeder();
        $this->resetPage();
        $this->file = '';
    }

    public function updatedFile(): void
    {
        $this->keepKnownFile();
    }

    /**
     * A file is open only on the logs tab, and only one the logs folder lists.
     */
    private function keepKnownFile(): void
    {
        if ($this->file === '') {
            return;
        }

        if ($this->tab !== 'logs') {
            $this->file = '';

            return;
        }

        if ($this->openedLog === null) {
            $this->file = '';
            Flux::toast(variant: 'danger', text: __('hata::maintenance.logs.errors.missing'));
        }
    }

    /**
     * The select starts on the first seeder; looked up only on the tab that shows it.
     */
    private function pickDefaultSeeder(): void
    {
        if ($this->tab === 'actions' && $this->seeder === '') {
            $this->seeder = $this->seeders[0] ?? '';
        }
    }

    private function keepKnownTab(): void
    {
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'actions';
        }
    }

    /**
     * Ask before running an action. The dialog's button then posts the action to MaintenanceRunController: the
     * commands run in a plain request, never in a Livewire one (see the controller).
     */
    public function confirm(string $action): void
    {
        $this->authorize('maintenance.run');

        $action = MaintenanceAction::tryFrom($action);

        if ($action === null) {
            return;
        }

        if ($action === MaintenanceAction::Migrate && $this->pendingMigrations === []) {
            Flux::toast(variant: 'danger', text: __('hata::maintenance.errors.nothing_pending'));

            return;
        }

        if ($action === MaintenanceAction::Seed && ! in_array($this->seeder, $this->seeders, true)) {
            Flux::toast(variant: 'danger', text: __('hata::maintenance.errors.unknown_seeder'));

            return;
        }

        $this->confirming = $action->value;
        $this->confirmedSeeder = $action === MaintenanceAction::Seed ? $this->seeder : null;
        $this->showConfirmModal = true;
    }

    /**
     * Forget what a closed confirmation was about.
     */
    public function cancelConfirm(): void
    {
        $this->showConfirmModal = false;
        $this->confirming = null;
        $this->confirmedSeeder = null;
    }

    public function showOutput(int $id): void
    {
        $this->authorize('maintenance.run');

        $this->viewingRunId = $id;
        unset($this->viewingRun);
        $this->showOutputModal = $this->viewingRun !== null;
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
            Flux::toast(variant: 'success', text: __('hata::maintenance.logs.messages.deleted', ['name' => $name]));
        } catch (MaintenanceException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());
        }

        $this->closeMissingLog();
    }

    private function logFileGone(): void
    {
        Flux::toast(variant: 'danger', text: __('hata::maintenance.logs.errors.missing'));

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

    /**
     * @return list<string>
     */
    #[Computed]
    public function pendingMigrations(): array
    {
        return app(PendingMigrations::class)->names();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function seeders(): array
    {
        return app(SeederCatalog::class)->names();
    }

    /**
     * Whether a resource's model has a search index to rebuild (registry only, no query).
     */
    #[Computed]
    public function hasSearchableResources(): bool
    {
        return app(Resources::class)->searchable() !== [];
    }

    /**
     * The journal, newest first, without the outputs. Empty while the journal table does not exist yet (this
     * feature's own migration is still pending).
     *
     * @return LengthAwarePaginator<int, MaintenanceRun>
     */
    #[Computed]
    public function runs(): LengthAwarePaginator
    {
        try {
            return MaintenanceRun::query()->select(MaintenanceRun::LIST_COLUMNS)->orderByDesc('id')->paginate(self::PER_PAGE);
        } catch (QueryException) {
            return new LengthAwarePaginator([], 0, self::PER_PAGE);
        }
    }

    #[Computed]
    public function lastRun(): ?MaintenanceRun
    {
        try {
            return $this->lastRunId === null ? null : MaintenanceRun::query()->find($this->lastRunId);
        } catch (QueryException) {
            return null;
        }
    }

    #[Computed]
    public function viewingRun(): ?MaintenanceRun
    {
        return $this->viewingRunId === null ? null : MaintenanceRun::query()->find($this->viewingRunId);
    }

    /**
     * The text of the open confirmation.
     */
    #[Computed]
    public function confirmText(): string
    {
        return match (MaintenanceAction::tryFrom((string) $this->confirming)) {
            MaintenanceAction::Migrate => trans_choice('hata::maintenance.actions.migrate.confirm', count($this->pendingMigrations), ['count' => count($this->pendingMigrations)]),
            MaintenanceAction::Seed => __('hata::maintenance.actions.seed.confirm', ['seeder' => (string) $this->confirmedSeeder]),
            MaintenanceAction::ClearCaches => __('hata::maintenance.actions.clear_caches.confirm'),
            MaintenanceAction::RebuildCaches => __('hata::maintenance.actions.rebuild_caches.confirm'),
            MaintenanceAction::ReindexSearch => __('hata::maintenance.actions.reindex_search.confirm'),
            MaintenanceAction::ReindexResourceSearch => __('hata::maintenance.actions.reindex_resource_search.confirm'),
            null => '',
        };
    }
}
