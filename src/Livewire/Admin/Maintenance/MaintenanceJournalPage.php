<?php

namespace Hata\Livewire\Admin\Maintenance;

use Hata\Livewire\Admin\Maintenance\Concerns\MaintenancePageBasics;
use Hata\Models\MaintenanceRun;
use Hata\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The Journal tab of the Maintenance cluster (`/admin/maintenance/journal`, `admin.pages.maintenance-journal`): the
 * runs, newest first, and the output of one in a dialog.
 *
 * @property-read LengthAwarePaginator<int, MaintenanceRun> $runs
 * @property-read MaintenanceRun|null $viewingRun
 */
final class MaintenanceJournalPage extends Page
{
    use MaintenancePageBasics;

    /**
     * Runs per page of the journal.
     */
    public const int PER_PAGE = 15;

    /**
     * The journal entry whose output is open.
     */
    #[Locked]
    public ?int $viewingRunId = null;

    public bool $showOutputModal = false;

    public function title(): string
    {
        return (string) __('hata::maintenance.tabs.journal');
    }

    public function slug(): string
    {
        return 'journal';
    }

    public function navigationIcon(): string
    {
        return 'clipboard-document-list';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    public function mount(): void
    {
        $this->authorizeMaintenance();
    }

    public function render(): View
    {
        return view('hata::admin.maintenance.journal');
    }

    public function showOutput(int $id): void
    {
        $this->authorize('maintenance.run');

        $this->viewingRunId = $id;
        unset($this->viewingRun);
        $this->showOutputModal = $this->viewingRun !== null;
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
    public function viewingRun(): ?MaintenanceRun
    {
        return $this->viewingRunId === null ? null : MaintenanceRun::query()->find($this->viewingRunId);
    }
}
