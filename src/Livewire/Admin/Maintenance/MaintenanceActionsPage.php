<?php

namespace Hata\Livewire\Admin\Maintenance;

use Hata\Enums\MaintenanceAction;
use Hata\Http\Controllers\Admin\MaintenanceRunController;
use Hata\Livewire\Admin\Maintenance\Concerns\MaintenancePageBasics;
use Hata\Models\MaintenanceRun;
use Hata\Notifications\Notification;
use Hata\Pages\Page;
use Hata\Resources\Resources;
use Hata\Support\Maintenance\PendingMigrations;
use Hata\Support\Maintenance\SeederCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The Actions tab of the Maintenance cluster (`/admin/maintenance/actions`, `admin.pages.maintenance-actions`):
 * migrations, a seeder, the caches and the search indexes. The actions run in `MaintenanceRunController`
 * (`admin.pages.maintenance-actions.run`), never in a Livewire request; that route stays when a site removes the page.
 *
 * @property-read list<string> $pendingMigrations
 * @property-read list<string> $seeders
 * @property-read bool $hasSearchableResources
 * @property-read MaintenanceRun|null $lastRun
 * @property-read string $confirmText
 */
final class MaintenanceActionsPage extends Page
{
    use MaintenancePageBasics;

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

    public function title(): string
    {
        return (string) __('hata::maintenance.tabs.actions');
    }

    public function slug(): string
    {
        return 'actions';
    }

    public function navigationIcon(): string
    {
        return 'wrench-screwdriver';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    public function mount(): void
    {
        $this->authorizeMaintenance();

        $this->pickDefaultSeeder();

        $lastRun = session(MaintenanceRunController::LAST_RUN_KEY);
        $this->lastRunId = is_int($lastRun) ? $lastRun : null;
    }

    public function render(): View
    {
        return view('hata::admin.maintenance.actions');
    }

    /**
     * The select starts on the first seeder.
     */
    private function pickDefaultSeeder(): void
    {
        if ($this->seeder === '') {
            $this->seeder = $this->seeders[0] ?? '';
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
            Notification::make()->title(__('hata::maintenance.errors.nothing_pending'))->danger()->send();

            return;
        }

        if ($action === MaintenanceAction::Seed && ! in_array($this->seeder, $this->seeders, true)) {
            Notification::make()->title(__('hata::maintenance.errors.unknown_seeder'))->danger()->send();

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

    #[Computed]
    public function lastRun(): ?MaintenanceRun
    {
        try {
            return $this->lastRunId === null ? null : MaintenanceRun::query()->find($this->lastRunId);
        } catch (QueryException) {
            return null;
        }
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
