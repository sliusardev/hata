<?php

namespace Hata\Http\Controllers\Admin;

use Hata\Actions\Maintenance\RunMaintenanceAction;
use Hata\Contracts\HataUser;
use Hata\Enums\MaintenanceAction;
use Hata\Enums\MaintenanceStatus;
use Hata\Exceptions\MaintenanceException;
use Hata\Http\Controllers\Controller;
use Hata\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

class MaintenanceRunController extends Controller
{
    /**
     * The session key that carries the id of the run just made to the page that shows it.
     */
    public const string LAST_RUN_KEY = 'maintenance.last_run';

    /**
     * Run one maintenance action and go back to the page, which shows the result.
     *
     * A plain request on purpose, not a Livewire action: `optimize` boots a second application inside the
     * process, which resets Livewire's registry of the components alive in the request (their response then
     * loses its redirect and state), and the cache commands delete the compiled views a component renders
     * from. A controller that only redirects depends on neither.
     */
    public function __invoke(Request $request, RunMaintenanceAction $runMaintenanceAction): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::enum(MaintenanceAction::class)],
            'seeder' => ['nullable', 'string', 'max:255'],
        ]);

        $action = MaintenanceAction::from($data['action']);
        $actor = $request->user();

        abort_unless($actor instanceof HataUser, 403);

        try {
            $run = $runMaintenanceAction->handle($actor, $action, $action === MaintenanceAction::Seed ? ($data['seeder'] ?? '') : null);
        } catch (MaintenanceException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return $this->toPage();
        }

        $succeeded = $run->status === MaintenanceStatus::Succeeded;
        $text = __($succeeded ? 'hata::maintenance.messages.succeeded' : 'hata::maintenance.messages.failed', ['action' => $run->title()]);

        Notification::make()->title($text)->status($succeeded ? 'success' : 'danger')->send();

        return $this->toPage()->with(self::LAST_RUN_KEY, $run->id);
    }

    /**
     * Back to the Maintenance Actions page, or, when a site removed it (this route stays), to the page that posted.
     */
    private function toPage(): RedirectResponse
    {
        return Route::has('admin.pages.maintenance-actions') ? to_route('admin.pages.maintenance-actions') : back();
    }
}
